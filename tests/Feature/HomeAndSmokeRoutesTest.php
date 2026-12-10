<?php

use App\Jobs\ExecuteTechnicalSmokeJob;
use App\Models\TechnicalSmokeRun;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->withoutVite();
    Storage::fake('evidence');
});

it('serves healthz endpoint backed by PostgreSQL', function (): void {
    $this->getJson('/healthz')
        ->assertOk()
        ->assertJson([
            'status' => 'ok',
            'service' => 'asvp-web',
            'database' => 'pgsql',
        ]);
});

it('renders Home Inertia component with runtime props from Laravel', function (): void {
    $this->get('/')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Home', false)
            ->has('environmentInfo', fn (Assert $info) => $info
                ->where('appName', 'ASVP')
                ->where('dbConnection', 'pgsql')
                ->where('queueConnection', 'database')
                ->where('evidenceDisk', 'evidence')
                ->etc()
            )
        );
});

it('validates 40-char commit sha and dispatches smoke job after commit', function (): void {
    Queue::fake();

    $this->post('/smoke-runs', [
        'repository_id' => 'asvp-fixture',
        'commit_sha' => 'main',
    ])->assertSessionHasErrors('commit_sha');

    $sha = str_repeat('a', 40);

    $response = $this->post('/smoke-runs', [
        'repository_id' => 'asvp-fixture',
        'commit_sha' => $sha,
        'fixture_variant' => 'ok',
    ]);

    $run = TechnicalSmokeRun::query()->firstOrFail();

    $response->assertRedirect("/smoke-runs/{$run->id}");
    expect($run->commit_sha)->toBe($sha)
        ->and($run->execution_status)->toBe('queued')
        ->and($run->criterion_verdict)->toBe('pending');

    Queue::assertPushed(ExecuteTechnicalSmokeJob::class, function (ExecuteTechnicalSmokeJob $job) use ($run): bool {
        return $job->runId === $run->id;
    });
});
