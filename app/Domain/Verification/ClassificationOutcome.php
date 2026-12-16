<?php

namespace App\Domain\Verification;

final readonly class ClassificationOutcome
{
    /**
     * @param  'passed'|'failed'|'inconclusive'|'blocked'|'not_covered'  $criterionVerdict
     * @param  'covered'|'not_covered'|'blocked'  $coverageStatus
     * @param  list<ObligationVerdict>  $obligations
     */
    public function __construct(
        public string $criterionVerdict,
        public string $reason,
        public string $coverageStatus,
        public array $obligations,
    ) {}
}
