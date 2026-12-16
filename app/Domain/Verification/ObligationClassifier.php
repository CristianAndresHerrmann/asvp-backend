<?php

namespace App\Domain\Verification;

final class ObligationClassifier
{
    /**
     * Classify domain-agnostic obligations against collected observations.
     *
     * @param  list<ObligationDefinition>  $definitions
     * @param  array<string, ObligationObservation>  $observationsByCode
     */
    public function classify(
        array $definitions,
        array $observationsByCode,
        ?string $preconditionBlockReason = null,
    ): ClassificationOutcome {
        if ($definitions === []) {
            return new ClassificationOutcome(
                criterionVerdict: 'inconclusive',
                reason: 'No hay obligaciones definidas para evaluar el criterio.',
                coverageStatus: 'not_covered',
                obligations: [],
            );
        }

        if ($preconditionBlockReason !== null) {
            $blocked = [];
            foreach ($definitions as $definition) {
                $obs = $observationsByCode[$definition->code] ?? null;
                $blocked[] = new ObligationVerdict(
                    code: $definition->code,
                    label: $definition->label,
                    expectedValue: $definition->expectedValue,
                    expectedDisplay: $definition->expectedDisplay,
                    observedValue: $obs?->observedValue,
                    observedDisplay: $obs?->observedDisplay,
                    verdict: 'blocked',
                    reason: $preconditionBlockReason,
                    evidenceIds: $obs !== null ? $obs->evidenceIds : [],
                );
            }

            return new ClassificationOutcome(
                criterionVerdict: 'blocked',
                reason: $preconditionBlockReason,
                coverageStatus: 'blocked',
                obligations: $blocked,
            );
        }

        /** @var array<string, 'passed'|'failed'|'inconclusive'|'blocked'|'not_covered'> $verdictByCode */
        $verdictByCode = [];
        /** @var list<ObligationVerdict> $results */
        $results = [];
        $anyObservationRecorded = false;

        foreach ($definitions as $definition) {
            $obs = $observationsByCode[$definition->code] ?? null;
            if ($obs !== null && $obs->hasValue) {
                $anyObservationRecorded = true;
            }

            $verdict = $this->classifySingle($definition, $obs, $verdictByCode);
            $verdictByCode[$definition->code] = $verdict->verdict;
            $results[] = $verdict;
        }

        return $this->aggregateOutcome($results, $anyObservationRecorded);
    }

    /**
     * @param  array<string, 'passed'|'failed'|'inconclusive'|'blocked'|'not_covered'>  $verdictByCode
     */
    private function classifySingle(
        ObligationDefinition $definition,
        ?ObligationObservation $obs,
        array $verdictByCode,
    ): ObligationVerdict {
        $evidenceIds = $obs !== null ? $obs->evidenceIds : [];

        if (! $definition->hasTestDesign) {
            return new ObligationVerdict(
                code: $definition->code,
                label: $definition->label,
                expectedValue: $definition->expectedValue,
                expectedDisplay: $definition->expectedDisplay,
                observedValue: null,
                observedDisplay: null,
                verdict: 'not_covered',
                reason: 'Falta caso diseñado para el criterio.',
                evidenceIds: $evidenceIds,
            );
        }

        if (! $definition->authorized) {
            return new ObligationVerdict(
                code: $definition->code,
                label: $definition->label,
                expectedValue: $definition->expectedValue,
                expectedDisplay: $definition->expectedDisplay,
                observedValue: $obs?->observedValue,
                observedDisplay: $obs?->observedDisplay,
                verdict: 'inconclusive',
                reason: $definition->clarificationRequired ?? 'Falta criterio autorizado.',
                evidenceIds: $evidenceIds,
            );
        }

        if ($definition->dependsOnCode !== null) {
            $parentVerdict = $verdictByCode[$definition->dependsOnCode] ?? null;
            if ($parentVerdict === 'failed' || $parentVerdict === 'blocked') {
                return new ObligationVerdict(
                    code: $definition->code,
                    label: $definition->label,
                    expectedValue: $definition->expectedValue,
                    expectedDisplay: $definition->expectedDisplay,
                    observedValue: $obs?->observedValue,
                    observedDisplay: $obs?->observedDisplay,
                    verdict: 'blocked',
                    reason: sprintf('Precondición incumplida: %s no resultó aprobada.', $definition->dependsOnCode),
                    evidenceIds: $evidenceIds,
                );
            }
        }

        if ($obs !== null && $obs->blockedReason !== null) {
            return new ObligationVerdict(
                code: $definition->code,
                label: $definition->label,
                expectedValue: $definition->expectedValue,
                expectedDisplay: $definition->expectedDisplay,
                observedValue: $obs->observedValue,
                observedDisplay: $obs->observedDisplay,
                verdict: 'blocked',
                reason: $obs->blockedReason,
                evidenceIds: $evidenceIds,
            );
        }

        if ($obs === null || ! $obs->hasValue || $obs->observedValue === null) {
            return new ObligationVerdict(
                code: $definition->code,
                label: $definition->label,
                expectedValue: $definition->expectedValue,
                expectedDisplay: $definition->expectedDisplay,
                observedValue: null,
                observedDisplay: null,
                verdict: 'inconclusive',
                reason: $obs !== null ? ($obs->missingReason ?? 'Falta observación decisiva para la obligación.') : 'Falta observación decisiva para la obligación.',
                evidenceIds: $evidenceIds,
            );
        }

        if ($obs->observedValue === $definition->expectedValue) {
            return new ObligationVerdict(
                code: $definition->code,
                label: $definition->label,
                expectedValue: $definition->expectedValue,
                expectedDisplay: $definition->expectedDisplay,
                observedValue: $obs->observedValue,
                observedDisplay: $obs->observedDisplay ?? $this->formatValue($obs->observedValue),
                verdict: 'passed',
                reason: 'La observación coincide con la expectativa fijada.',
                evidenceIds: $evidenceIds,
            );
        }

        return new ObligationVerdict(
            code: $definition->code,
            label: $definition->label,
            expectedValue: $definition->expectedValue,
            expectedDisplay: $definition->expectedDisplay,
            observedValue: $obs->observedValue,
            observedDisplay: $obs->observedDisplay ?? $this->formatValue($obs->observedValue),
            verdict: 'failed',
            reason: sprintf(
                'Se esperaba %s y se observó %s.',
                $definition->expectedDisplay,
                $obs->observedDisplay ?? $this->formatValue($obs->observedValue)
            ),
            evidenceIds: $evidenceIds,
        );
    }

    /**
     * @param  list<ObligationVerdict>  $results
     */
    private function aggregateOutcome(array $results, bool $anyObservationRecorded): ClassificationOutcome
    {
        $failedCount = 0;
        $blockedCount = 0;
        $inconclusiveCount = 0;
        $notCoveredCount = 0;
        $passedCount = 0;

        foreach ($results as $item) {
            match ($item->verdict) {
                'failed' => $failedCount++,
                'blocked' => $blockedCount++,
                'inconclusive' => $inconclusiveCount++,
                'not_covered' => $notCoveredCount++,
                'passed' => $passedCount++,
            };
        }

        $total = count($results);

        if ($failedCount > 0) {
            return new ClassificationOutcome(
                criterionVerdict: 'failed',
                reason: sprintf('%d de %d obligaciones aprobadas; %d fallida(s).', $passedCount, $total, $failedCount),
                coverageStatus: 'covered',
                obligations: $results,
            );
        }

        if ($notCoveredCount === $total) {
            return new ClassificationOutcome(
                criterionVerdict: 'not_covered',
                reason: 'Falta caso diseñado para el criterio.',
                coverageStatus: 'not_covered',
                obligations: $results,
            );
        }

        if ($blockedCount > 0) {
            return new ClassificationOutcome(
                criterionVerdict: 'blocked',
                reason: 'La verificación quedó bloqueada por una precondición incumplida.',
                coverageStatus: 'blocked',
                obligations: $results,
            );
        }

        if ($inconclusiveCount > 0) {
            return new ClassificationOutcome(
                criterionVerdict: 'inconclusive',
                reason: sprintf(
                    '%d de %d obligaciones aprobadas; %d inconclusa(s) por falta de criterio o lectura.',
                    $passedCount,
                    $total,
                    $inconclusiveCount
                ),
                coverageStatus: $anyObservationRecorded ? 'covered' : 'not_covered',
                obligations: $results,
            );
        }

        return new ClassificationOutcome(
            criterionVerdict: 'passed',
            reason: sprintf('%d de %d obligaciones aprobadas.', $passedCount, $total),
            coverageStatus: 'covered',
            obligations: $results,
        );
    }

    private function formatValue(mixed $value): string
    {
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        if (is_scalar($value)) {
            return (string) $value;
        }

        return (string) json_encode($value);
    }
}
