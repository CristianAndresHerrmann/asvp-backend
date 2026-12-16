<?php

namespace App\Console\Commands;

use App\Models\RunEvidence;
use App\Models\VerificationRun;
use App\Services\EvidenceIntegrityVerifier;
use Illuminate\Console\Command;

class VerifyVerificationRunIntegrityCommand extends Command
{
    protected $signature = 'asvp:verify:run-integrity
        {id : VerificationRun UUID}
        {--json : Output JSON summary}';

    protected $description = 'Verify existence and SHA-256 integrity of all persisted evidence files for a verification run without re-executing.';

    public function handle(EvidenceIntegrityVerifier $verifier): int
    {
        $id = (string) $this->argument('id');
        /** @var VerificationRun|null $run */
        $run = VerificationRun::query()->with('evidences')->find($id);

        if ($run === null) {
            $this->error("VerificationRun {$id} not found.");

            return self::FAILURE;
        }

        $items = [];
        $allValid = $run->evidences->isNotEmpty();

        /** @var RunEvidence $evidence */
        foreach ($run->evidences as $evidence) {
            $check = $verifier->verifyRunEvidence($evidence);
            $valid = $check['exists'] && $check['matches_stored_hash'];
            if (! $valid) {
                $allValid = false;
            }

            $items[] = [
                'evidence_id' => $evidence->id,
                'evidence_code' => $evidence->evidence_code,
                'origin' => $evidence->origin,
                'revision_compatibility' => $evidence->revision_compatibility,
                ...$check,
            ];
        }

        $payload = [
            'run_id' => $run->id,
            'execution_status' => $run->execution_status,
            'criterion_verdict' => $run->criterion_verdict,
            'commit_sha' => $run->commit_sha,
            'evidence_count' => count($items),
            'all_valid' => $allValid,
            'evidences' => $items,
        ];

        if ((bool) $this->option('json')) {
            $this->line((string) json_encode($payload, JSON_THROW_ON_ERROR));
        } else {
            $this->info(sprintf(
                'Run %s | evidences=%d | all_valid=%s',
                $run->id,
                count($items),
                $allValid ? 'true' : 'false'
            ));
        }

        return $allValid ? self::SUCCESS : self::FAILURE;
    }
}
