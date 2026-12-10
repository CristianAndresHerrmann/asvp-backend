<?php

namespace App\Console\Commands;

use App\Jobs\ExecuteTechnicalSmokeJob;
use App\Models\TechnicalSmokeRun;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class RunTechnicalSmokeCommand extends Command
{
    protected $signature = 'asvp:smoke:run
        {--repo=asvp-fixture-temp : Repository identifier}
        {--sha= : 40-char lowercase hex commit SHA}
        {--criterion=TECH-SMOKE-01 : Technical criterion code}
        {--revision=1 : Technical criterion revision}
        {--variant=ok : Fixture variant (ok or mismatch)}
        {--timeout=30 : Max seconds to wait for worker}
        {--json : Output JSON summary}';

    protected $description = 'Create and enqueue a technical smoke run, wait for the worker, and verify the deterministic assertion.';

    public function handle(): int
    {
        $sha = (string) $this->option('sha');
        if (preg_match('/^[0-9a-f]{40}$/', $sha) !== 1) {
            $this->error('Option --sha must be a valid 40-character lowercase hex Git SHA.');

            return self::FAILURE;
        }

        $variant = (string) $this->option('variant');
        if (! in_array($variant, ['ok', 'mismatch'], true)) {
            $this->error('Option --variant must be "ok" or "mismatch".');

            return self::FAILURE;
        }

        $repo = (string) $this->option('repo');
        $criterion = (string) $this->option('criterion');
        $revision = max(1, (int) $this->option('revision'));
        $timeout = max(1, (int) $this->option('timeout'));

        $run = DB::transaction(function () use ($repo, $sha, $criterion, $revision, $variant): TechnicalSmokeRun {
            $run = TechnicalSmokeRun::query()->create([
                'criterion_code' => $criterion,
                'criterion_revision' => $revision,
                'criterion_expectation' => [
                    'expected_probe_status' => 'ok',
                    'expected_observed_value' => 'asvp-probe-ok-v1',
                ],
                'repository_id' => $repo,
                'commit_sha' => $sha,
                'fixture_version' => (string) config('asvp.fixture_version', '1.0.0'),
                'fixture_data_version' => (string) config('asvp.fixture_data_version', '2026.12.10-smoke'),
                'fixture_variant' => $variant,
                'execution_status' => 'queued',
                'criterion_verdict' => 'pending',
                'evidence_disk' => (string) config('asvp.evidence_disk', 'evidence'),
                'queued_at' => now(),
            ]);

            ExecuteTechnicalSmokeJob::dispatch($run->id)->afterCommit();

            return $run;
        });

        $deadline = microtime(true) + $timeout;
        do {
            $run->refresh();
            if (in_array($run->execution_status, ['completed', 'failed'], true)) {
                break;
            }
            usleep(250_000);
        } while (microtime(true) < $deadline);

        $run->refresh();
        if (! in_array($run->execution_status, ['completed', 'failed'], true)) {
            $pendingJobs = DB::table('jobs')->count();
            $failedJobs = DB::table('failed_jobs')->count();
            $this->error(sprintf(
                'Worker timeout after %ds waiting for run %s (status=%s, pending_jobs=%d, failed_jobs=%d).',
                $timeout,
                $run->id,
                $run->execution_status,
                $pendingJobs,
                $failedJobs
            ));

            return self::FAILURE;
        }

        $expectedVerdict = $variant === 'ok' ? 'passed' : 'failed';
        $assertionPassed = $run->execution_status === 'completed'
            && $run->criterion_verdict === $expectedVerdict
            && $run->evidence_path !== null
            && $run->evidence_sha256 !== null;

        if ((bool) $this->option('json')) {
            $this->line((string) json_encode([
                'id' => $run->id,
                'repository_id' => $run->repository_id,
                'commit_sha' => $run->commit_sha,
                'criterion_code' => $run->criterion_code,
                'criterion_revision' => $run->criterion_revision,
                'fixture_variant' => $run->fixture_variant,
                'execution_status' => $run->execution_status,
                'criterion_verdict' => $run->criterion_verdict,
                'verdict_reason' => $run->verdict_reason,
                'evidence_disk' => $run->evidence_disk,
                'evidence_path' => $run->evidence_path,
                'evidence_sha256' => $run->evidence_sha256,
                'evidence_size_bytes' => $run->evidence_size_bytes,
                'assertion_passed' => $assertionPassed,
            ], JSON_THROW_ON_ERROR));
        } else {
            $this->info(sprintf(
                'Run %s | exec=%s | verdict=%s | evidence=%s (%s)',
                $run->id,
                $run->execution_status,
                $run->criterion_verdict,
                $run->evidence_path ?? 'none',
                $run->evidence_sha256 ?? 'none'
            ));
        }

        return $assertionPassed ? self::SUCCESS : self::FAILURE;
    }
}
