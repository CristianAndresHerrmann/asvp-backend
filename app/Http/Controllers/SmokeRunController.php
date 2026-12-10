<?php

namespace App\Http\Controllers;

use App\Jobs\ExecuteTechnicalSmokeJob;
use App\Models\TechnicalSmokeRun;
use App\Services\EvidenceIntegrityVerifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class SmokeRunController extends Controller
{
    public function index(): Response
    {
        $runs = TechnicalSmokeRun::query()
            ->orderByDesc('created_at')
            ->limit(25)
            ->get();

        return Inertia::render('SmokeRuns', [
            'runs' => $runs,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var array{repository_id: string, commit_sha: string, fixture_variant?: string} $validated */
        $validated = $request->validate([
            'repository_id' => ['required', 'string', 'max:128'],
            'commit_sha' => ['required', 'string', 'regex:/^[0-9a-f]{40}$/'],
            'fixture_variant' => ['nullable', 'string', 'in:ok,mismatch'],
        ]);

        $variant = $validated['fixture_variant'] ?? 'ok';

        $run = DB::transaction(function () use ($validated, $variant): TechnicalSmokeRun {
            $run = TechnicalSmokeRun::query()->create([
                'criterion_code' => 'TECH-SMOKE-01',
                'criterion_revision' => 1,
                'criterion_expectation' => [
                    'expected_probe_status' => 'ok',
                    'expected_observed_value' => 'asvp-probe-ok-v1',
                ],
                'repository_id' => $validated['repository_id'],
                'commit_sha' => $validated['commit_sha'],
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

        return redirect()->route('smoke-runs.show', ['id' => $run->id]);
    }

    public function show(string $id, EvidenceIntegrityVerifier $verifier): Response
    {
        $run = TechnicalSmokeRun::query()->findOrFail($id);

        return Inertia::render('SmokeRunShow', [
            'run' => $run,
            'evidenceIntegrity' => $verifier->verify($run),
        ]);
    }
}
