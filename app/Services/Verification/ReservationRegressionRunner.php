<?php

namespace App\Services\Verification;

use App\Domain\Verification\ClassificationOutcome;
use App\Domain\Verification\ObligationClassifier;
use App\Domain\Verification\ObligationDefinition;
use App\Domain\Verification\ObligationObservation;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

final class ReservationRegressionRunner
{
    public function __construct(
        private readonly ObligationClassifier $classifier,
    ) {}

    /**
     * Frozen 10-case matrix from experiments/reservas/cases.json.
     *
     * @return list<array{case_id: string, variant: string, criterion: string, expected_label: string, expected_verdict: string}>
     */
    public static function frozenCases(): array
    {
        return [
            ['case_id' => 'C01', 'variant' => 'control', 'criterion' => 'tres', 'expected_label' => 'aprobado', 'expected_verdict' => 'passed'],
            ['case_id' => 'C02', 'variant' => 'control', 'criterion' => 'cuatro', 'expected_label' => 'aprobado', 'expected_verdict' => 'passed'],
            ['case_id' => 'C03', 'variant' => 'frontera', 'criterion' => 'tres', 'expected_label' => 'fallido', 'expected_verdict' => 'failed'],
            ['case_id' => 'C04', 'variant' => 'frontera', 'criterion' => 'cuatro', 'expected_label' => 'aprobado', 'expected_verdict' => 'passed'],
            ['case_id' => 'C05', 'variant' => 'efecto', 'criterion' => 'tres', 'expected_label' => 'aprobado', 'expected_verdict' => 'passed'],
            ['case_id' => 'C06', 'variant' => 'efecto', 'criterion' => 'cuatro', 'expected_label' => 'fallido', 'expected_verdict' => 'failed'],
            ['case_id' => 'C07', 'variant' => 'control', 'criterion' => 'ambiguo', 'expected_label' => 'inconcluso', 'expected_verdict' => 'inconclusive'],
            ['case_id' => 'C08', 'variant' => 'indisponible', 'criterion' => 'cuatro', 'expected_label' => 'bloqueado', 'expected_verdict' => 'blocked'],
            ['case_id' => 'C09', 'variant' => 'lectura_parcial', 'criterion' => 'cuatro', 'expected_label' => 'inconcluso', 'expected_verdict' => 'inconclusive'],
            ['case_id' => 'C10', 'variant' => 'control', 'criterion' => 'sin_prueba', 'expected_label' => 'no cubierto', 'expected_verdict' => 'not_covered'],
        ];
    }

    /**
     * Execute all 10 reservation regression cases through the shared ObligationClassifier.
     *
     * @return array{
     *     total: int,
     *     matched: int,
     *     all_matched: bool,
     *     duration_ms: int,
     *     results: list<array{
     *         case_id: string,
     *         variant: string,
     *         criterion: string,
     *         expected_label: string,
     *         expected_verdict: string,
     *         observed_verdict: string,
     *         reason: string,
     *         matches: bool
     *     }>
     * }
     */
    public function runAll(): array
    {
        $startNs = hrtime(true);
        $baseUrl = rtrim((string) config('asvp.fixture_base_url'), '/');
        $results = [];
        $matched = 0;

        foreach (self::frozenCases() as $case) {
            $outcome = $this->runSingleCase($baseUrl, $case['variant'], $case['criterion']);
            $isMatch = $outcome->criterionVerdict === $case['expected_verdict'];
            if ($isMatch) {
                $matched++;
            }

            $results[] = [
                'case_id' => $case['case_id'],
                'variant' => $case['variant'],
                'criterion' => $case['criterion'],
                'expected_label' => $case['expected_label'],
                'expected_verdict' => $case['expected_verdict'],
                'observed_verdict' => $outcome->criterionVerdict,
                'reason' => $outcome->reason,
                'matches' => $isMatch,
            ];
        }

        $durationMs = (int) round((hrtime(true) - $startNs) / 1_000_000);

        return [
            'total' => count($results),
            'matched' => $matched,
            'all_matched' => $matched === count($results),
            'duration_ms' => $durationMs,
            'results' => $results,
        ];
    }

    private function runSingleCase(string $baseUrl, string $variant, string $criterion): ClassificationOutcome
    {
        if ($criterion === 'ambiguo') {
            return $this->classifier->classify([
                new ObligationDefinition(
                    code: 'RES-UMBRAL',
                    label: 'umbral autorizado',
                    expectedValue: null,
                    expectedDisplay: 'Umbral definido',
                    authorized: false,
                    clarificationRequired: 'El ticket carece de umbral autorizado.',
                ),
            ], []);
        }

        if ($criterion === 'sin_prueba') {
            return $this->classifier->classify([
                new ObligationDefinition(
                    code: 'RES-SIN-PRUEBA',
                    label: 'caso diseñado',
                    expectedValue: 'aceptada',
                    expectedDisplay: 'aceptada',
                    authorized: true,
                    hasTestDesign: false,
                ),
            ], []);
        }

        $isThree = $criterion === 'tres';
        $definitions = [
            new ObligationDefinition(
                code: 'RES-RESULT',
                label: 'resultado de negocio',
                expectedValue: $isThree ? 'aceptada' : 'rechazada',
                expectedDisplay: $isThree ? 'aceptada' : 'rechazada',
            ),
        ];

        if (! $isThree) {
            $definitions[] = new ObligationDefinition(
                code: 'RES-CONSERV',
                label: 'conservación',
                expectedValue: 10,
                expectedDisplay: '10 plazas',
            );
        }

        try {
            $createResp = Http::timeout(5)
                ->acceptJson()
                ->post("{$baseUrl}/api/reservations/scenarios", [
                    'variant' => $variant,
                ]);
        } catch (ConnectionException $e) {
            return $this->classifier->classify($definitions, [], 'Preparación interrumpida: '.$e->getMessage());
        }

        if (! $createResp->successful()) {
            return $this->classifier->classify($definitions, [], 'Preparación interrumpida deliberadamente.');
        }

        /** @var mixed $scenario */
        $scenario = $createResp->json();
        if (! is_array($scenario) || ! is_string($scenario['scenario_id'] ?? null)) {
            return $this->classifier->classify($definitions, [], 'Escenario de reservas inválido.');
        }

        $scenarioId = $scenario['scenario_id'];
        $beforeResp = Http::timeout(5)->acceptJson()->get("{$baseUrl}/api/reservations/scenarios/{$scenarioId}/availability");
        /** @var array<string, mixed> $beforeBody */
        $beforeBody = is_array($beforeResp->json()) ? $beforeResp->json() : [];
        if (($beforeBody['plazas'] ?? null) !== 10) {
            return $this->classifier->classify($definitions, [], 'Precondición de diez plazas sin confirmar.');
        }

        $bookingResp = Http::timeout(5)
            ->acceptJson()
            ->post("{$baseUrl}/api/reservations/scenarios/{$scenarioId}/bookings", [
                'plazas' => $isThree ? 3 : 4,
            ]);
        /** @var array<string, mixed> $bookingBody */
        $bookingBody = is_array($bookingResp->json()) ? $bookingResp->json() : [];
        $observedResult = is_string($bookingBody['resultado'] ?? null) ? $bookingBody['resultado'] : null;

        $observations = [
            'RES-RESULT' => new ObligationObservation(
                obligationCode: 'RES-RESULT',
                hasValue: $observedResult !== null,
                observedValue: $observedResult,
                observedDisplay: $observedResult,
            ),
        ];

        if (! $isThree) {
            $afterResp = Http::timeout(5)->acceptJson()->get("{$baseUrl}/api/reservations/scenarios/{$scenarioId}/availability");
            /** @var array<string, mixed> $afterBody */
            $afterBody = is_array($afterResp->json()) ? $afterResp->json() : [];
            $plazasAfter = is_int($afterBody['plazas'] ?? null) ? $afterBody['plazas'] : null;

            $observations['RES-CONSERV'] = new ObligationObservation(
                obligationCode: 'RES-CONSERV',
                hasValue: $plazasAfter !== null,
                observedValue: $plazasAfter,
                observedDisplay: $plazasAfter !== null ? "{$plazasAfter} plazas" : null,
                missingReason: 'Falta lectura final de disponibilidad.',
            );
        }

        return $this->classifier->classify($definitions, $observations);
    }
}
