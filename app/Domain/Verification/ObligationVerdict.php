<?php

namespace App\Domain\Verification;

final readonly class ObligationVerdict
{
    /**
     * @param  'passed'|'failed'|'inconclusive'|'blocked'|'not_covered'  $verdict
     * @param  list<string>  $evidenceIds
     */
    public function __construct(
        public string $code,
        public string $label,
        public mixed $expectedValue,
        public string $expectedDisplay,
        public mixed $observedValue,
        public ?string $observedDisplay,
        public string $verdict,
        public string $reason,
        public array $evidenceIds,
    ) {}
}
