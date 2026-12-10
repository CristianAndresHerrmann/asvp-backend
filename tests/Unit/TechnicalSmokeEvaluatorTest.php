<?php

use App\Services\TechnicalSmokeEvaluator;

it('marks criterion passed when probe status and observed value match expectation', function (): void {
    $evaluator = new TechnicalSmokeEvaluator;

    $result = $evaluator->evaluate(
        ['expected_probe_status' => 'ok', 'expected_observed_value' => 'asvp-probe-ok-v1'],
        ['probe_status' => 'ok', 'observed_value' => 'asvp-probe-ok-v1']
    );

    expect($result['verdict'])->toBe('passed')
        ->and($result['reason'])->toContain('matches frozen expectation');
});

it('marks criterion failed when fixture returns unexpected value', function (): void {
    $evaluator = new TechnicalSmokeEvaluator;

    $result = $evaluator->evaluate(
        ['expected_probe_status' => 'ok', 'expected_observed_value' => 'asvp-probe-ok-v1'],
        ['probe_status' => 'mismatch', 'observed_value' => 'asvp-probe-mismatch-v1']
    );

    expect($result['verdict'])->toBe('failed')
        ->and($result['reason'])->toContain('Expected (ok, asvp-probe-ok-v1)');
});

it('marks criterion inconclusive when observation fields are missing', function (): void {
    $evaluator = new TechnicalSmokeEvaluator;

    $result = $evaluator->evaluate(
        ['expected_probe_status' => 'ok', 'expected_observed_value' => 'asvp-probe-ok-v1'],
        ['probe_status' => 'ok']
    );

    expect($result['verdict'])->toBe('inconclusive');
});
