<?php

namespace App\Jobs;

use App\Models\RunControl;
use App\Models\VerificationRun;
use App\Services\Verification\CouponSequentialRunner;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

class ExecuteVerificationRunJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 30;

    public function __construct(public readonly string $runId) {}

    public function handle(CouponSequentialRunner $runner): void
    {
        /** @var VerificationRun $run */
        $run = VerificationRun::query()
            ->with(['criterionVersion', 'controls'])
            ->findOrFail($this->runId);

        $startNs = hrtime(true);

        $run->forceFill([
            'execution_status' => 'running',
            'started_at' => now(),
        ])->save();

        Log::info('verification.run.started', [
            'run_id' => $run->id,
            'commit_sha' => $run->commit_sha,
            'fixture_variant' => $run->fixture_variant,
        ]);

        try {
            /** @var RunControl|null $control */
            $control = $run->controls->firstWhere('control_key', 'coupon_sequential');
            if ($control === null) {
                $control = RunControl::query()->create([
                    'verification_run_id' => $run->id,
                    'control_key' => 'coupon_sequential',
                    'dimension' => 'functional',
                    'planned' => true,
                    'coverage_status' => 'not_covered',
                    'control_verdict' => 'pending',
                ]);
            }

            $result = $runner->run($run, $run->criterionVersion, $control);
            $durationMs = (int) round((hrtime(true) - $startNs) / 1_000_000);
            $existingBytes = (int) $run->evidences()->sum('size_bytes');

            $run->forceFill([
                'execution_status' => $result['blocked'] ? 'blocked' : 'completed',
                'criterion_verdict' => $result['outcome']->criterionVerdict,
                'verdict_reason' => $result['outcome']->reason,
                'duration_ms' => $durationMs,
                'evidence_total_bytes' => $existingBytes,
                'external_cost_usd' => '0.0000',
                'cost_metadata' => [
                    'currency' => 'USD',
                    'inference_calls' => 0,
                    'external_services' => [],
                ],
                'finished_at' => now(),
            ])->save();

            if ($result['blocked']) {
                Log::warning('verification.run.blocked', [
                    'run_id' => $run->id,
                    'commit_sha' => $run->commit_sha,
                    'fixture_variant' => $run->fixture_variant,
                    'reason' => $result['outcome']->reason,
                    'duration_ms' => $durationMs,
                ]);
            } else {
                Log::info('verification.run.completed', [
                    'run_id' => $run->id,
                    'commit_sha' => $run->commit_sha,
                    'execution_status' => $run->execution_status,
                    'criterion_verdict' => $run->criterion_verdict,
                    'duration_ms' => $durationMs,
                    'evidence_total_bytes' => $existingBytes,
                    'external_cost_usd' => '0.0000',
                ]);
            }
        } catch (Throwable $e) {
            $durationMs = (int) round((hrtime(true) - $startNs) / 1_000_000);
            $run->forceFill([
                'execution_status' => 'failed',
                'criterion_verdict' => 'inconclusive',
                'verdict_reason' => 'Error técnico en la ejecución: '.$e->getMessage(),
                'duration_ms' => $durationMs,
                'external_cost_usd' => '0.0000',
                'finished_at' => now(),
            ])->save();

            Log::error('verification.run.failed', [
                'run_id' => $run->id,
                'commit_sha' => $run->commit_sha,
                'error' => $e->getMessage(),
                'duration_ms' => $durationMs,
            ]);

            throw $e;
        }
    }
}
