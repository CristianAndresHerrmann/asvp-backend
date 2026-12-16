<?php

use App\Domain\Verification\ObligationClassifier;
use App\Domain\Verification\ObligationDefinition;
use App\Domain\Verification\ObligationObservation;

it('approves when all authorized obligations match their expected values', function (): void {
    $classifier = new ObligationClassifier;

    $outcome = $classifier->classify(
        definitions: [
            new ObligationDefinition('GEN-1', 'Primer paso', 'ok', 'OK'),
            new ObligationDefinition('GEN-2', 'Valor esperado', 42, '42', dependsOnCode: 'GEN-1'),
        ],
        observationsByCode: [
            'GEN-1' => new ObligationObservation('GEN-1', true, 'ok', 'OK', ['e1']),
            'GEN-2' => new ObligationObservation('GEN-2', true, 42, '42', ['e2']),
        ],
    );

    expect($outcome->criterionVerdict)->toBe('passed')
        ->and($outcome->coverageStatus)->toBe('covered')
        ->and($outcome->obligations[0]->verdict)->toBe('passed')
        ->and($outcome->obligations[1]->verdict)->toBe('passed');
});

it('blocks dependent obligations when parent obligation fails', function (): void {
    $classifier = new ObligationClassifier;

    $outcome = $classifier->classify(
        definitions: [
            new ObligationDefinition('GEN-1', 'Primer paso', 'accepted', 'Aceptada'),
            new ObligationDefinition('GEN-2', 'Paso dependiente', 9000, '9000', dependsOnCode: 'GEN-1'),
        ],
        observationsByCode: [
            'GEN-1' => new ObligationObservation('GEN-1', true, 'rejected', 'Rechazado', ['e1']),
            'GEN-2' => new ObligationObservation('GEN-2', true, 10000, '10000', ['e2']),
        ],
    );

    expect($outcome->criterionVerdict)->toBe('failed')
        ->and($outcome->obligations[0]->verdict)->toBe('failed')
        ->and($outcome->obligations[1]->verdict)->toBe('blocked');
});

it('marks criterion inconclusive when a decisive observation is missing', function (): void {
    $classifier = new ObligationClassifier;

    $outcome = $classifier->classify(
        definitions: [
            new ObligationDefinition('GEN-1', 'Primer paso', 'ok', 'OK'),
            new ObligationDefinition('GEN-2', 'Lectura final', 100, '100'),
        ],
        observationsByCode: [
            'GEN-1' => new ObligationObservation('GEN-1', true, 'ok', 'OK', ['e1']),
            'GEN-2' => new ObligationObservation('GEN-2', false, null, null, ['e2'], missingReason: 'Lectura final ausente.'),
        ],
    );

    expect($outcome->criterionVerdict)->toBe('inconclusive')
        ->and($outcome->coverageStatus)->toBe('covered')
        ->and($outcome->obligations[0]->verdict)->toBe('passed')
        ->and($outcome->obligations[1]->verdict)->toBe('inconclusive')
        ->and($outcome->obligations[1]->reason)->toBe('Lectura final ausente.');
});

it('marks unauthorized obligation as inconclusive and un-designed as not_covered', function (): void {
    $classifier = new ObligationClassifier;

    $ambiguous = $classifier->classify(
        definitions: [
            new ObligationDefinition('GEN-AMB', 'Umbral', null, 'Definido', authorized: false, clarificationRequired: 'Falta acuerdo'),
        ],
        observationsByCode: [],
    );

    $notDesigned = $classifier->classify(
        definitions: [
            new ObligationDefinition('GEN-ND', 'Sin caso', 'ok', 'ok', hasTestDesign: false),
        ],
        observationsByCode: [],
    );

    expect($ambiguous->criterionVerdict)->toBe('inconclusive')
        ->and($ambiguous->coverageStatus)->toBe('not_covered')
        ->and($ambiguous->obligations[0]->reason)->toBe('Falta acuerdo')
        ->and($notDesigned->criterionVerdict)->toBe('not_covered')
        ->and($notDesigned->coverageStatus)->toBe('not_covered');
});

it('blocks all obligations when precondition block reason is provided', function (): void {
    $classifier = new ObligationClassifier;

    $outcome = $classifier->classify(
        definitions: [
            new ObligationDefinition('GEN-1', 'Primer paso', 'ok', 'OK'),
        ],
        observationsByCode: [],
        preconditionBlockReason: 'Fixture indisponible',
    );

    expect($outcome->criterionVerdict)->toBe('blocked')
        ->and($outcome->coverageStatus)->toBe('blocked')
        ->and($outcome->obligations[0]->verdict)->toBe('blocked');
});
