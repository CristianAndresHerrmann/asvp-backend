<?php

use App\Jobs\ExecuteTechnicalSmokeJob;
use App\Models\TechnicalSmokeRun;
use App\Services\EvidenceIntegrityVerifier;
use App\Services\TechnicalSmokeEvaluator;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->withoutVite();
    Storage::fake('evidence');
});

it('executes smoke job against fixture, persists evidence in PostgreSQL and disk, and separates job status from mismatch verdict', function (): void {
    Http::fake([
        'http://fixture:8090/api/technical-probe*' => Http::sequence()
            ->push([
                'fixture_version' => '1.0.0',
                'data_version' => '2026.12.10-smoke',
                'variant' => 'ok',
                'probe_status' => 'ok',
                'observed_value' => 'asvp-probe-ok-v1',
            ], 200)
            ->push([
                'fixture_version' => '1.0.0',
                'data_version' => '2026.12.10-smoke',
                'variant' => 'mismatch',
                'probe_status' => 'mismatch',
                'observed_value' => 'asvp-probe-mismatch-v1',
            ], 200),
    ]);

    $evaluator = new TechnicalSmokeEvaluator;
    $verifier = new EvidenceIntegrityVerifier;

    $okRun = TechnicalSmokeRun::query()->create([
        'criterion_code' => 'TECH-SMOKE-01',
        'criterion_revision' => 1,
        'criterion_expectation' => [
            'expected_probe_status' => 'ok',
            'expected_observed_value' => 'asvp-probe-ok-v1',
        ],
        'repository_id' => 'asvp-fixture',
        'commit_sha' => str_repeat('b', 40),
        'fixture_version' => '1.0.0',
        'fixture_data_version' => '2026.12.10-smoke',
        'fixture_variant' => 'ok',
        'execution_status' => 'queued',
        'criterion_verdict' => 'pending',
        'evidence_disk' => 'evidence',
        'queued_at' => now(),
    ]);

    (new ExecuteTechnicalSmokeJob($okRun->id))->handle($evaluator);
    $okRun->refresh();

    expect($okRun->execution_status)->toBe('completed')
        ->and($okRun->criterion_verdict)->toBe('passed')
        ->and($okRun->evidence_path)->not->toBeNull()
        ->and($okRun->evidence_sha256)->not->toBeNull();

    $integrity = $verifier->verify($okRun);
    expect($integrity['exists'])->toBeTrue()
        ->and($integrity['matches_stored_hash'])->toBeTrue();

    $mismatchRun = TechnicalSmokeRun::query()->create([
        'criterion_code' => 'TECH-SMOKE-01',
        'criterion_revision' => 1,
        'criterion_expectation' => [
            'expected_probe_status' => 'ok',
            'expected_observed_value' => 'asvp-probe-ok-v1',
        ],
        'repository_id' => 'asvp-fixture',
        'commit_sha' => str_repeat('c', 40),
        'fixture_version' => '1.0.0',
        'fixture_data_version' => '2026.12.10-smoke',
        'fixture_variant' => 'mismatch',
        'execution_status' => 'queued',
        'criterion_verdict' => 'pending',
        'evidence_disk' => 'evidence',
        'queued_at' => now(),
    ]);

    (new ExecuteTechnicalSmokeJob($mismatchRun->id))->handle($evaluator);
    $mismatchRun->refresh();

    expect($mismatchRun->execution_status)->toBe('completed')
        ->and($mismatchRun->criterion_verdict)->toBe('failed');

    $this->get("/smoke-runs/{$okRun->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('SmokeRunShow', false)
            ->where('run.id', $okRun->id)
            ->where('evidenceIntegrity.matches_stored_hash', true)
        );
});
