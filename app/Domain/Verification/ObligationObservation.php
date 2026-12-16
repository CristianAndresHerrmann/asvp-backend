<?php

namespace App\Domain\Verification;

final readonly class ObligationObservation
{
    /**
     * @param  list<string>  $evidenceIds
     */
    public function __construct(
        public string $obligationCode,
        public bool $hasValue,
        public mixed $observedValue,
        public ?string $observedDisplay = null,
        public array $evidenceIds = [],
        public ?string $missingReason = null,
        public ?string $blockedReason = null,
    ) {}
}
