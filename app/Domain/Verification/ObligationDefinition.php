<?php

namespace App\Domain\Verification;

final readonly class ObligationDefinition
{
    public function __construct(
        public string $code,
        public string $label,
        public mixed $expectedValue,
        public string $expectedDisplay,
        public bool $authorized = true,
        public ?string $clarificationRequired = null,
        public ?string $dependsOnCode = null,
        public bool $hasTestDesign = true,
    ) {}
}
