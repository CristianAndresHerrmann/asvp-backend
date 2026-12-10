<?php

namespace App\Console\Commands;

use App\Models\TechnicalSmokeRun;
use App\Services\EvidenceIntegrityVerifier;
use Illuminate\Console\Command;

class VerifyTechnicalSmokeCommand extends Command
{
    protected $signature = 'asvp:smoke:verify
        {id : TechnicalSmokeRun UUID}
        {--expected-sha256= : Optional expected SHA-256 hash}
        {--json : Output JSON report}';

    protected $description = 'Verify persisted run and evidence bytes by ID without re-executing or regenerating.';

    public function handle(EvidenceIntegrityVerifier $verifier): int
    {
        $id = (string) $this->argument('id');
        $run = TechnicalSmokeRun::query()->find($id);

        if ($run === null) {
            $this->error("TechnicalSmokeRun {$id} not found.");

            return self::FAILURE;
        }

        $integrity = $verifier->verify($run);
        $expectedSha = (string) $this->option('expected-sha256');
        $matchesExpected = $expectedSha === ''
            || ($integrity['computed_sha256'] !== null && hash_equals($expectedSha, $integrity['computed_sha256']));

        $ok = $integrity['exists'] && $integrity['matches_stored_hash'] && $matchesExpected;

        if ((bool) $this->option('json')) {
            $this->line((string) json_encode([
                'id' => $run->id,
                'commit_sha' => $run->commit_sha,
                'execution_status' => $run->execution_status,
                'criterion_verdict' => $run->criterion_verdict,
                'exists' => $integrity['exists'],
                'matches_stored_hash' => $integrity['matches_stored_hash'],
                'matches_expected_sha256' => $matchesExpected,
                'stored_sha256' => $integrity['stored_sha256'],
                'computed_sha256' => $integrity['computed_sha256'],
                'computed_size_bytes' => $integrity['computed_size_bytes'],
            ], JSON_THROW_ON_ERROR));
        } else {
            $this->info(sprintf(
                'Verify %s | exists=%s | hash_ok=%s | sha256=%s',
                $run->id,
                $integrity['exists'] ? 'true' : 'false',
                $ok ? 'true' : 'false',
                $integrity['computed_sha256'] ?? 'none'
            ));
        }

        return $ok ? self::SUCCESS : self::FAILURE;
    }
}
