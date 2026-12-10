<?php

namespace App\Jobs;

use App\Models\TechnicalSmokeRun;
use App\Services\TechnicalSmokeEvaluator;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Throwable;

class ExecuteTechnicalSmokeJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 25;

    public function __construct(public readonly string $runId) {}

    public function handle(TechnicalSmokeEvaluator $evaluator): void
    {
        $run = TechnicalSmokeRun::query()->findOrFail($this->runId);

        $run->forceFill([
            'execution_status' => 'running',
            'started_at' => now(),
        ])->save();

        try {
            $baseUrl = rtrim((string) config('asvp.fixture_base_url'), '/');
            $response = Http::timeout(10)
                ->acceptJson()
                ->get("{$baseUrl}/api/technical-probe", [
                    'variant' => $run->fixture_variant,
                ]);

            if (! $response->successful()) {
                throw new \RuntimeException(
                    sprintf('Fixture responded with HTTP %d.', $response->status())
                );
            }

            /** @var mixed $decoded */
            $decoded = $response->json();
            if (! is_array($decoded)) {
                throw new \RuntimeException('Fixture response is not a JSON object.');
            }

            $observationPayload = [
                'run_id' => $run->id,
                'criterion_code' => $run->criterion_code,
                'criterion_revision' => $run->criterion_revision,
                'repository_id' => $run->repository_id,
                'commit_sha' => $run->commit_sha,
                'fixture' => $decoded,
                'captured_at' => now()->toIso8601String(),
            ];

            $canonicalJson = json_encode(
                $observationPayload,
                JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
            )."\n";

            $relativePath = "smoke-runs/{$run->id}/observation.json";
            $disk = Storage::disk($run->evidence_disk);
            $disk->put($relativePath, $canonicalJson);

            $sha256 = hash('sha256', $canonicalJson);
            $sizeBytes = strlen($canonicalJson);

            /** @var array<string, mixed> $decoded */
            $evaluation = $evaluator->evaluate($run->criterion_expectation, $decoded);

            $run->forceFill([
                'execution_status' => 'completed',
                'criterion_verdict' => $evaluation['verdict'],
                'verdict_reason' => $evaluation['reason'],
                'evidence_path' => $relativePath,
                'evidence_sha256' => $sha256,
                'evidence_size_bytes' => $sizeBytes,
                'finished_at' => now(),
            ])->save();
        } catch (Throwable $e) {
            $run->forceFill([
                'execution_status' => 'failed',
                'criterion_verdict' => 'inconclusive',
                'verdict_reason' => 'Technical execution failure: '.$e->getMessage(),
                'finished_at' => now(),
            ])->save();

            throw $e;
        }
    }
}
