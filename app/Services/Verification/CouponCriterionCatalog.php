<?php

namespace App\Services\Verification;

use App\Domain\Verification\ObligationDefinition;

final class CouponCriterionCatalog
{
    public const DEFAULT_CODE = 'CUP-01';

    public const DEFAULT_STATEMENT = 'En un pedido abierto y elegible de ARS 10.000, aplicar por primera vez el cupón válido de ARS 1.000 debe aceptarse y dejar el total en ARS 9.000. Un segundo intento de aplicar el mismo cupón al mismo pedido debe rechazarse y conservar ese total.';

    /**
     * @return list<array<string, mixed>>
     */
    public static function defaultObligationsSpec(): array
    {
        return [
            [
                'code' => 'CUP-01.1',
                'label' => 'Primera aplicación',
                'expected_value' => 'accepted',
                'expected_display' => 'Aceptada',
                'authorized' => true,
                'clarification_required' => null,
                'depends_on' => null,
            ],
            [
                'code' => 'CUP-01.2',
                'label' => 'Total inicial con descuento',
                'expected_value' => 9000,
                'expected_display' => 'ARS 9.000',
                'authorized' => true,
                'clarification_required' => null,
                'depends_on' => 'CUP-01.1',
            ],
            [
                'code' => 'CUP-01.3',
                'label' => 'Segundo intento',
                'expected_value' => 'rejected',
                'expected_display' => 'Rechazado',
                'authorized' => true,
                'clarification_required' => null,
                'depends_on' => 'CUP-01.1',
            ],
            [
                'code' => 'CUP-01.4',
                'label' => 'Total tras el segundo intento',
                'expected_value' => 9000,
                'expected_display' => 'ARS 9.000, igual al total anterior',
                'authorized' => true,
                'clarification_required' => null,
                'depends_on' => 'CUP-01.1',
            ],
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $spec
     * @return list<ObligationDefinition>
     */
    public static function toDefinitions(array $spec): array
    {
        $definitions = [];
        foreach ($spec as $row) {
            $code = is_string($row['code'] ?? null) ? $row['code'] : '';
            $label = is_string($row['label'] ?? null) ? $row['label'] : $code;
            $expectedValue = $row['expected_value'] ?? null;
            $expectedDisplay = is_string($row['expected_display'] ?? null)
                ? $row['expected_display']
                : (is_scalar($expectedValue) ? (string) $expectedValue : '');
            $authorized = (bool) ($row['authorized'] ?? true);
            $clarification = is_string($row['clarification_required'] ?? null)
                ? $row['clarification_required']
                : null;
            $dependsOn = is_string($row['depends_on'] ?? null) && $row['depends_on'] !== ''
                ? $row['depends_on']
                : null;

            $definitions[] = new ObligationDefinition(
                code: $code,
                label: $label,
                expectedValue: $expectedValue,
                expectedDisplay: $expectedDisplay,
                authorized: $authorized,
                clarificationRequired: $clarification,
                dependsOnCode: $dependsOn,
            );
        }

        return $definitions;
    }

    /**
     * @return array<string, mixed>
     */
    public static function demoDocumentTemplate(): array
    {
        return [
            'code' => self::DEFAULT_CODE,
            'source_reference' => 'docs/iterations/I1-01_PLAN_DE_VERIFICACION.md#1-regla-de-negocio-y-precondiciones',
            'source_revision' => 'rev-1',
            'source_excerpt' => 'Criterio CUP-01, revisión 1. En un pedido abierto y elegible de ARS 10.000, aplicar por primera vez el cupón válido de ARS 1.000 debe aceptarse y dejar el total en ARS 9.000. Un segundo intento de aplicar el mismo cupón al mismo pedido debe rechazarse y conservar ese total.',
            'statement_text' => self::DEFAULT_STATEMENT,
            'obligations_spec' => self::defaultObligationsSpec(),
        ];
    }
}
