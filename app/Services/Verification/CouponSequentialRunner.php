<?php

namespace App\Services\Verification;

use App\Domain\Verification\ClassificationOutcome;
use App\Domain\Verification\ObligationClassifier;
use App\Domain\Verification\ObligationDefinition;
use App\Domain\Verification\ObligationObservation;
use App\Models\CriterionVersion;
use App\Models\RunControl;
use App\Models\RunObligationResult;
use App\Models\VerificationRun;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

final class CouponSequentialRunner
{
    public function __construct(
        private readonly ObligationClassifier $classifier,
        private readonly EvidenceArtifactStore $artifactStore,
    ) {}

    /**
     * Execute the CUP-01 sequential scenario against the local fixture.
     *
     * @return array{
     *     blocked: bool,
     *     outcome: ClassificationOutcome,
     *     total_bytes: int
     * }
     */
    public function run(VerificationRun $run, CriterionVersion $criterion, RunControl $control): array
    {
        $definitions = CouponCriterionCatalog::toDefinitions($criterion->obligations_spec);
        $baseUrl = rtrim((string) config('asvp.fixture_base_url'), '/');
        $totalBytes = 0;

        try {
            $createResp = Http::timeout(10)
                ->acceptJson()
                ->post("{$baseUrl}/api/coupon/scenarios", [
                    'variant' => $run->fixture_variant,
                ]);
        } catch (ConnectionException $e) {
            return $this->blockedResult(
                $run,
                $control,
                $definitions,
                'Fixture indisponible: no se pudo establecer conexión ('.$e->getMessage().').',
                $totalBytes
            );
        }

        if (! $createResp->successful()) {
            /** @var mixed $errBody */
            $errBody = $createResp->json();
            $errMsg = is_array($errBody) && is_string($errBody['message'] ?? null)
                ? $errBody['message']
                : sprintf('El fixture respondió HTTP %d al preparar el escenario.', $createResp->status());

            return $this->blockedResult($run, $control, $definitions, $errMsg, $totalBytes);
        }

        /** @var mixed $scenario */
        $scenario = $createResp->json();
        if (! is_array($scenario) || ! is_string($scenario['scenario_id'] ?? null)) {
            return $this->blockedResult(
                $run,
                $control,
                $definitions,
                'Respuesta inválida del fixture al inicializar el escenario.',
                $totalBytes
            );
        }

        $scenarioId = $scenario['scenario_id'];
        $fixtureVersion = is_string($scenario['fixture_version'] ?? null)
            ? $scenario['fixture_version']
            : $run->fixture_version;
        $dataVersion = is_string($scenario['data_version'] ?? null)
            ? $scenario['data_version']
            : $run->fixture_data_version;

        $run->forceFill([
            'fixture_version' => $fixtureVersion,
            'fixture_data_version' => $dataVersion,
        ])->save();

        if (($scenario['eligible'] ?? false) !== true || ($scenario['initial_total_ars'] ?? null) !== 10000) {
            return $this->blockedResult(
                $run,
                $control,
                $definitions,
                'Precondición incumplida: el pedido inicial debe estar abierto, elegible y en ARS 10.000.',
                $totalBytes
            );
        }

        $orderId = is_string($scenario['order_id'] ?? null) ? $scenario['order_id'] : 'P-01';
        $couponCode = is_string($scenario['coupon_code'] ?? null) ? $scenario['coupon_code'] : 'CUP-1000';
        $actor = is_string($scenario['actor'] ?? null) ? $scenario['actor'] : 'revisor-demo';

        // 1. First coupon apply
        $apply1Resp = Http::timeout(10)
            ->acceptJson()
            ->post("{$baseUrl}/api/coupon/scenarios/{$scenarioId}/apply", [
                'coupon_code' => $couponCode,
                'actor' => $actor,
            ]);
        /** @var array<string, mixed> $apply1 */
        $apply1 = is_array($apply1Resp->json()) ? $apply1Resp->json() : [];
        $firstBusinessResult = is_string($apply1['business_result'] ?? null) ? $apply1['business_result'] : null;

        $e1 = $this->artifactStore->persist(
            run: $run,
            control: $control,
            evidenceCode: 'E1',
            title: 'Evidencia 1 · Primera solicitud',
            origin: 'fixture_execution',
            filename: 'e1-first-apply.json',
            payload: [
                'run_id' => $run->id,
                'evidence_code' => 'E1',
                'commit_sha' => $run->commit_sha,
                'order_id' => $orderId,
                'http_status' => $apply1Resp->status(),
                'response' => $apply1,
            ],
            observationSummary: [
                'order_id' => $orderId,
                'attempt' => 1,
                'business_result' => $firstBusinessResult,
                'reason' => $apply1['reason'] ?? null,
                'summary_text' => sprintf(
                    'Pedido %s. Operación completada (HTTP %d). Resultado de negocio: %s.',
                    $orderId,
                    $apply1Resp->status(),
                    $this->formatBusinessResult($firstBusinessResult)
                ),
            ],
            reportedCommitSha: $run->commit_sha,
            revisionCompatibility: 'compatible',
        );
        $totalBytes += $e1->size_bytes;

        // 2. First order read
        $read1Resp = Http::timeout(10)->acceptJson()->get("{$baseUrl}/api/coupon/scenarios/{$scenarioId}/order");
        /** @var array<string, mixed> $read1 */
        $read1 = is_array($read1Resp->json()) ? $read1Resp->json() : [];
        $totalAfterFirst = is_int($read1['total_ars'] ?? null) ? $read1['total_ars'] : null;

        $e2 = $this->artifactStore->persist(
            run: $run,
            control: $control,
            evidenceCode: 'E2',
            title: 'Evidencia 2 · Primera lectura',
            origin: 'fixture_execution',
            filename: 'e2-first-read.json',
            payload: [
                'run_id' => $run->id,
                'evidence_code' => 'E2',
                'commit_sha' => $run->commit_sha,
                'order_id' => $orderId,
                'http_status' => $read1Resp->status(),
                'response' => $read1,
            ],
            observationSummary: [
                'order_id' => $orderId,
                'total_ars' => $totalAfterFirst,
                'summary_text' => sprintf(
                    'Pedido %s después de la primera operación. Total: %s.',
                    $orderId,
                    $this->formatArs($totalAfterFirst)
                ),
            ],
            reportedCommitSha: $run->commit_sha,
            revisionCompatibility: 'compatible',
        );
        $totalBytes += $e2->size_bytes;

        /** @var array<string, ObligationObservation> $observations */
        $observations = [
            'CUP-01.1' => new ObligationObservation(
                obligationCode: 'CUP-01.1',
                hasValue: $firstBusinessResult !== null,
                observedValue: $firstBusinessResult,
                observedDisplay: $this->formatBusinessResult($firstBusinessResult),
                evidenceIds: [$e1->id],
                missingReason: 'No se obtuvo resultado de negocio en la primera aplicación.',
            ),
            'CUP-01.2' => new ObligationObservation(
                obligationCode: 'CUP-01.2',
                hasValue: $totalAfterFirst !== null,
                observedValue: $totalAfterFirst,
                observedDisplay: $this->formatArs($totalAfterFirst),
                evidenceIds: [$e2->id],
                missingReason: 'Falta lectura del total tras la primera aplicación.',
            ),
        ];

        // 3 & 4. Second attempt and final read only when first apply was accepted
        if ($firstBusinessResult === 'accepted') {
            $apply2Resp = Http::timeout(10)
                ->acceptJson()
                ->post("{$baseUrl}/api/coupon/scenarios/{$scenarioId}/apply", [
                    'coupon_code' => $couponCode,
                    'actor' => $actor,
                ]);
            /** @var array<string, mixed> $apply2 */
            $apply2 = is_array($apply2Resp->json()) ? $apply2Resp->json() : [];
            $secondBusinessResult = is_string($apply2['business_result'] ?? null) ? $apply2['business_result'] : null;

            $e3 = $this->artifactStore->persist(
                run: $run,
                control: $control,
                evidenceCode: 'E3',
                title: 'Evidencia 3 · Segunda solicitud',
                origin: 'fixture_execution',
                filename: 'e3-second-apply.json',
                payload: [
                    'run_id' => $run->id,
                    'evidence_code' => 'E3',
                    'commit_sha' => $run->commit_sha,
                    'order_id' => $orderId,
                    'http_status' => $apply2Resp->status(),
                    'response' => $apply2,
                ],
                observationSummary: [
                    'order_id' => $orderId,
                    'attempt' => 2,
                    'business_result' => $secondBusinessResult,
                    'reason' => $apply2['reason'] ?? null,
                    'summary_text' => sprintf(
                        'Mismo pedido %s y cupón %s. Operación completada (HTTP %d). Resultado de negocio: %s.',
                        $orderId,
                        $couponCode,
                        $apply2Resp->status(),
                        $this->formatBusinessResult($secondBusinessResult)
                    ),
                ],
                reportedCommitSha: $run->commit_sha,
                revisionCompatibility: 'compatible',
            );
            $totalBytes += $e3->size_bytes;

            $read2Resp = Http::timeout(10)->acceptJson()->get("{$baseUrl}/api/coupon/scenarios/{$scenarioId}/order");
            /** @var array<string, mixed> $read2 */
            $read2 = is_array($read2Resp->json()) ? $read2Resp->json() : [];
            $totalAfterSecond = is_int($read2['total_ars'] ?? null) ? $read2['total_ars'] : null;

            $e4 = $this->artifactStore->persist(
                run: $run,
                control: $control,
                evidenceCode: 'E4',
                title: 'Evidencia 4 · Lectura final',
                origin: 'fixture_execution',
                filename: 'e4-final-read.json',
                payload: [
                    'run_id' => $run->id,
                    'evidence_code' => 'E4',
                    'commit_sha' => $run->commit_sha,
                    'order_id' => $orderId,
                    'http_status' => $read2Resp->status(),
                    'response' => $read2,
                ],
                observationSummary: [
                    'order_id' => $orderId,
                    'total_ars' => $totalAfterSecond,
                    'read_incomplete' => (bool) ($read2['read_incomplete'] ?? false),
                    'summary_text' => sprintf(
                        'Pedido %s después del segundo intento. Total: %s.',
                        $orderId,
                        $this->formatArs($totalAfterSecond)
                    ),
                ],
                reportedCommitSha: $run->commit_sha,
                revisionCompatibility: 'compatible',
            );
            $totalBytes += $e4->size_bytes;

            $observations['CUP-01.3'] = new ObligationObservation(
                obligationCode: 'CUP-01.3',
                hasValue: $secondBusinessResult !== null,
                observedValue: $secondBusinessResult,
                observedDisplay: $this->formatBusinessResult($secondBusinessResult),
                evidenceIds: [$e3->id],
                missingReason: 'No se obtuvo resultado de negocio en el segundo intento.',
            );
            $observations['CUP-01.4'] = new ObligationObservation(
                obligationCode: 'CUP-01.4',
                hasValue: $totalAfterSecond !== null,
                observedValue: $totalAfterSecond,
                observedDisplay: $this->formatArs($totalAfterSecond),
                evidenceIds: [$e2->id, $e4->id],
                missingReason: 'Falta lectura concluyente del total final tras el segundo intento.',
            );
        }

        $outcome = $this->classifier->classify($definitions, $observations);
        $this->persistOutcome($run, $control, $outcome);

        Log::info('verification.coupon.evaluated', [
            'run_id' => $run->id,
            'fixture_variant' => $run->fixture_variant,
            'criterion_verdict' => $outcome->criterionVerdict,
            'total_bytes' => $totalBytes,
        ]);

        return [
            'blocked' => $outcome->criterionVerdict === 'blocked',
            'outcome' => $outcome,
            'total_bytes' => $totalBytes,
        ];
    }

    /**
     * @param  list<ObligationDefinition>  $definitions
     * @return array{blocked: bool, outcome: ClassificationOutcome, total_bytes: int}
     */
    private function blockedResult(
        VerificationRun $run,
        RunControl $control,
        array $definitions,
        string $reason,
        int $totalBytes,
    ): array {
        $outcome = $this->classifier->classify($definitions, [], $reason);
        $this->persistOutcome($run, $control, $outcome);

        Log::warning('verification.coupon.blocked', [
            'run_id' => $run->id,
            'fixture_variant' => $run->fixture_variant,
            'reason' => $reason,
        ]);

        return [
            'blocked' => true,
            'outcome' => $outcome,
            'total_bytes' => $totalBytes,
        ];
    }

    private function persistOutcome(VerificationRun $run, RunControl $control, ClassificationOutcome $outcome): void
    {
        $position = 1;
        foreach ($outcome->obligations as $verdict) {
            RunObligationResult::query()->create([
                'verification_run_id' => $run->id,
                'run_control_id' => $control->id,
                'obligation_code' => $verdict->code,
                'label' => $verdict->label,
                'position' => $position++,
                'expected_spec' => [
                    'expected_value' => $verdict->expectedValue,
                    'expected_display' => $verdict->expectedDisplay,
                ],
                'observed_value' => $verdict->observedValue !== null || $verdict->observedDisplay !== null
                    ? [
                        'value' => $verdict->observedValue,
                        'display' => $verdict->observedDisplay,
                    ]
                    : null,
                'verdict' => $verdict->verdict,
                'reason' => $verdict->reason,
                'evidence_ids' => $verdict->evidenceIds,
            ]);
        }

        $control->forceFill([
            'coverage_status' => $outcome->coverageStatus,
            'control_verdict' => $outcome->criterionVerdict,
            'summary' => $outcome->reason,
        ])->save();
    }

    private function formatBusinessResult(?string $value): string
    {
        return match ($value) {
            'accepted' => 'Aceptada',
            'rejected' => 'Rechazado',
            default => 'Sin lectura',
        };
    }

    private function formatArs(?int $amount): string
    {
        if ($amount === null) {
            return 'Sin lectura concluyente';
        }

        return 'ARS '.number_format($amount, 0, ',', '.');
    }
}
