<?php

namespace App\Services;

final class TechnicalSmokeEvaluator
{
    /**
     * Evaluate a fixture observation deterministically against frozen expectations.
     *
     * @param  array<string, mixed>  $expectation
     * @param  array<string, mixed>  $observation
     * @return array{verdict: 'passed'|'failed'|'inconclusive', reason: string}
     */
    public function evaluate(array $expectation, array $observation): array
    {
        $expectedStatus = $expectation['expected_probe_status'] ?? null;
        $expectedValue = $expectation['expected_observed_value'] ?? null;

        if (! is_string($expectedStatus) || ! is_string($expectedValue)) {
            return [
                'verdict' => 'inconclusive',
                'reason' => 'Frozen expectation is incomplete.',
            ];
        }

        $observedStatus = $observation['probe_status'] ?? null;
        $observedValue = $observation['observed_value'] ?? null;

        if (! is_string($observedStatus) || ! is_string($observedValue)) {
            return [
                'verdict' => 'inconclusive',
                'reason' => 'Fixture observation missing required fields (probe_status, observed_value).',
            ];
        }

        if ($observedStatus !== $expectedStatus || $observedValue !== $expectedValue) {
            return [
                'verdict' => 'failed',
                'reason' => sprintf(
                    'Expected (%s, %s) but observed (%s, %s).',
                    $expectedStatus,
                    $expectedValue,
                    $observedStatus,
                    $observedValue
                ),
            ];
        }

        return [
            'verdict' => 'passed',
            'reason' => sprintf(
                'Observed (%s, %s) matches frozen expectation.',
                $observedStatus,
                $observedValue
            ),
        ];
    }
}
