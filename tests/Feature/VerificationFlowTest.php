<?php

use App\Domain\Verification\ObligationClassifier;
use App\Jobs\ExecuteVerificationRunJob;
use App\Models\CriterionVersion;
use App\Models\Project;
use App\Models\RunControl;
use App\Models\RunEvidence;
use App\Models\VerificationRun;
use App\Services\EvidenceIntegrityVerifier;
use App\Services\Verification\CouponCriterionCatalog;
use App\Services\Verification\CouponSequentialRunner;
use App\Services\Verification\EvidenceArtifactStore;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->withoutVite();
    Storage::fake('evidence');
});

function fakeCouponFixtureHttp(): void
{
    $scenarios = [];

    Http::fake(function (Request $request) use (&$scenarios) {
        $url = $request->url();

        if ($request->method() === 'POST' && str_ends_with($url, '/api/coupon/scenarios')) {
            /** @var array<string, mixed> $data */
            $data = $request->data();
            $variant = is_string($data['variant'] ?? null) ? $data['variant'] : 'control_ok';

            if ($variant === 'unavailable') {
                return Http::response([
                    'error' => 'fixture_unavailable',
                    'message' => 'Preparación del fixture del cupón interrumpida (variante unavailable).',
                ], 503);
            }

            $id = 'cup-'.(count($scenarios) + 1);
            $scenarios[$id] = [
                'variant' => $variant,
                'total_ars' => 10000,
                'attempts' => 0,
                'corruptNextRead' => false,
            ];

            return Http::response([
                'scenario_id' => $id,
                'variant' => $variant,
                'order_id' => 'P-01',
                'status' => 'open',
                'eligible' => true,
                'initial_total_ars' => 10000,
                'total_ars' => 10000,
                'discount_ars' => 1000,
                'coupon_code' => 'CUP-1000',
                'actor' => 'revisor-demo',
                'fixture_version' => '1.1.0',
                'data_version' => '2026.12.14-i1-04',
            ], 201);
        }

        if (preg_match('#/api/coupon/scenarios/([^/]+)/apply$#', $url, $m) === 1) {
            $id = $m[1];
            $scenarios[$id]['attempts']++;
            $attempt = $scenarios[$id]['attempts'];
            $variant = $scenarios[$id]['variant'];

            if ($attempt === 1) {
                if ($variant === 'first_apply_rejected') {
                    return Http::response([
                        'scenario_id' => $id,
                        'order_id' => 'P-01',
                        'attempt_number' => 1,
                        'business_result' => 'rejected',
                        'reason' => 'Primer uso rechazado',
                    ], 409);
                }

                $scenarios[$id]['total_ars'] = 9000;

                return Http::response([
                    'scenario_id' => $id,
                    'order_id' => 'P-01',
                    'attempt_number' => 1,
                    'business_result' => 'accepted',
                    'reason' => 'Cupón aplicado por primera vez',
                ], 200);
            }

            if ($variant === 'defect_side_effect') {
                $scenarios[$id]['total_ars'] = 8000;
            } elseif ($variant === 'missing_final_read') {
                $scenarios[$id]['corruptNextRead'] = true;
            }

            return Http::response([
                'scenario_id' => $id,
                'order_id' => 'P-01',
                'attempt_number' => $attempt,
                'business_result' => 'rejected',
                'reason' => 'El cupón ya fue utilizado en este pedido',
            ], 409);
        }

        if (preg_match('#/api/coupon/scenarios/([^/]+)/order$#', $url, $m) === 1) {
            $state = $scenarios[$m[1]];

            return Http::response([
                'scenario_id' => $m[1],
                'order_id' => 'P-01',
                'status' => 'open',
                'total_ars' => $state['corruptNextRead'] ? null : $state['total_ars'],
                'currency' => 'ARS',
                'read_incomplete' => $state['corruptNextRead'],
            ], 200);
        }

        return Http::response([], 404);
    });
}

it('creates a project, saves an incomplete draft, blocks launching without confirmation, and versions criteria on changes', function (): void {
    Queue::fake();

    $this->post('/projects', [
        'name' => 'Comercio de prueba',
        'repository_id' => 'asvp-coupon-fixture',
        'description' => 'Proyecto I1-04',
    ])->assertRedirect();

    $project = Project::query()->firstOrFail();
    $sha = str_repeat('a', 40);

    // Reject floating ref
    $this->post("/projects/{$project->id}/runs", [
        'action' => 'launch',
        'repository_id' => 'asvp-coupon-fixture',
        'commit_sha' => 'main',
        'environment_profile' => 'local',
        'fixture_variant' => 'control_ok',
        'criterion_code' => 'CUP-01',
        'source_type' => 'manual',
        'statement_text' => CouponCriterionCatalog::DEFAULT_STATEMENT,
        'confirmed_by' => 'Revisor QA',
        'obligations_spec' => CouponCriterionCatalog::defaultObligationsSpec(),
    ])->assertSessionHasErrors('commit_sha');

    // Block launch when an obligation is unauthorized
    $incompleteObligations = CouponCriterionCatalog::defaultObligationsSpec();
    $incompleteObligations[3]['authorized'] = false;

    $this->post("/projects/{$project->id}/runs", [
        'action' => 'launch',
        'repository_id' => 'asvp-coupon-fixture',
        'commit_sha' => $sha,
        'environment_profile' => 'local',
        'fixture_variant' => 'control_ok',
        'criterion_code' => 'CUP-01',
        'source_type' => 'manual',
        'statement_text' => CouponCriterionCatalog::DEFAULT_STATEMENT,
        'confirmed_by' => 'Revisor QA',
        'obligations_spec' => $incompleteObligations,
    ])->assertSessionHasErrors('obligations_spec');

    // Save as draft instead
    $this->post("/projects/{$project->id}/runs", [
        'action' => 'draft',
        'repository_id' => 'asvp-coupon-fixture',
        'commit_sha' => $sha,
        'environment_profile' => 'local',
        'fixture_variant' => 'control_ok',
        'criterion_code' => 'CUP-01',
        'source_type' => 'manual',
        'statement_text' => CouponCriterionCatalog::DEFAULT_STATEMENT,
        'confirmed_by' => null,
        'obligations_spec' => $incompleteObligations,
    ])->assertRedirect();

    $draft = VerificationRun::query()->firstOrFail();
    expect($draft->execution_status)->toBe('draft');
    Queue::assertNothingPushed();

    // Update draft with full confirmation and launch -> creates rev 2 of CriterionVersion
    $this->put("/runs/{$draft->id}", [
        'action' => 'launch',
        'repository_id' => 'asvp-coupon-fixture',
        'commit_sha' => $sha,
        'environment_profile' => 'local',
        'fixture_variant' => 'control_ok',
        'criterion_code' => 'CUP-01',
        'source_type' => 'manual',
        'statement_text' => CouponCriterionCatalog::DEFAULT_STATEMENT,
        'confirmed_by' => 'Revisor QA',
        'obligations_spec' => CouponCriterionCatalog::defaultObligationsSpec(),
    ])->assertRedirect("/runs/{$draft->id}");

    $draft->refresh();
    expect($draft->execution_status)->toBe('queued')
        ->and($draft->criterionVersion->revision)->toBe(2)
        ->and(CriterionVersion::query()->count())->toBe(2);

    Queue::assertPushed(ExecuteVerificationRunJob::class, 1);
});

it('executes manual and document runs with equivalent outcomes while preserving distinct provenance and comparing them', function (): void {
    fakeCouponFixtureHttp();

    $project = Project::query()->create([
        'name' => 'Comercio de prueba',
        'repository_id' => 'asvp-coupon-fixture',
    ]);
    $sha = str_repeat('b', 40);

    $this->post("/projects/{$project->id}/runs", [
        'action' => 'launch',
        'repository_id' => 'asvp-coupon-fixture',
        'commit_sha' => $sha,
        'environment_profile' => 'local',
        'fixture_variant' => 'control_ok',
        'criterion_code' => 'CUP-01',
        'source_type' => 'manual',
        'statement_text' => CouponCriterionCatalog::DEFAULT_STATEMENT,
        'confirmed_by' => 'Revisor Manual',
        'obligations_spec' => CouponCriterionCatalog::defaultObligationsSpec(),
    ])->assertRedirect();

    $manualRun = VerificationRun::query()->latest('created_at')->firstOrFail();
    $runner = new CouponSequentialRunner(new ObligationClassifier, new EvidenceArtifactStore);
    (new ExecuteVerificationRunJob($manualRun->id))->handle($runner);
    $manualRun->refresh();

    $template = CouponCriterionCatalog::demoDocumentTemplate();
    $this->post("/projects/{$project->id}/runs", [
        'action' => 'launch',
        'repository_id' => 'asvp-coupon-fixture',
        'commit_sha' => $sha,
        'environment_profile' => 'local',
        'fixture_variant' => 'control_ok',
        'criterion_code' => 'CUP-01',
        'source_type' => 'document',
        'source_reference' => $template['source_reference'],
        'source_revision' => $template['source_revision'],
        'source_excerpt' => $template['source_excerpt'],
        'statement_text' => $template['statement_text'],
        'confirmed_by' => 'Revisor Documental',
        'obligations_spec' => $template['obligations_spec'],
    ])->assertRedirect();

    $docRun = VerificationRun::query()->where('id', '!=', $manualRun->id)->firstOrFail();
    (new ExecuteVerificationRunJob($docRun->id))->handle($runner);
    $docRun->refresh();

    expect($manualRun->execution_status)->toBe('completed')
        ->and($manualRun->criterion_verdict)->toBe('passed')
        ->and($docRun->execution_status)->toBe('completed')
        ->and($docRun->criterion_verdict)->toBe('passed')
        ->and($manualRun->external_cost_usd)->toBe('0.0000')
        ->and($manualRun->evidences()->count())->toBe(4);

    $this->get("/projects/{$project->id}/compare?left={$manualRun->id}&right={$docRun->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Projects/Compare', false)
            ->where('comparison.same_commit', true)
            ->where('comparison.different_sources', true)
            ->where('comparison.equivalent_outcomes', true)
        );
});

it('detects side-effect defect (ARS 8000), missing final read, unavailable fixture, and commit mismatch on imported suite report', function (): void {
    fakeCouponFixtureHttp();

    $project = Project::query()->create([
        'name' => 'Comercio defecto',
        'repository_id' => 'asvp-coupon-fixture',
    ]);
    $sha = str_repeat('c', 40);
    $otherSha = str_repeat('d', 40);
    $runner = new CouponSequentialRunner(new ObligationClassifier, new EvidenceArtifactStore);

    // 1. Defect side effect (ARS 8000)
    $this->post("/projects/{$project->id}/runs", [
        'action' => 'launch',
        'repository_id' => 'asvp-coupon-fixture',
        'commit_sha' => $sha,
        'environment_profile' => 'local',
        'fixture_variant' => 'defect_side_effect',
        'criterion_code' => 'CUP-01',
        'source_type' => 'manual',
        'statement_text' => CouponCriterionCatalog::DEFAULT_STATEMENT,
        'confirmed_by' => 'Revisor',
        'obligations_spec' => CouponCriterionCatalog::defaultObligationsSpec(),
    ])->assertRedirect();

    $defectRun = VerificationRun::query()->latest('created_at')->firstOrFail();
    (new ExecuteVerificationRunJob($defectRun->id))->handle($runner);
    $defectRun->refresh();

    expect($defectRun->execution_status)->toBe('completed')
        ->and($defectRun->criterion_verdict)->toBe('failed');

    $obligations = $defectRun->obligationResults()->orderBy('position')->get();
    expect($obligations[0]->verdict)->toBe('passed')
        ->and($obligations[1]->verdict)->toBe('passed')
        ->and($obligations[2]->verdict)->toBe('passed')
        ->and($obligations[3]->verdict)->toBe('failed')
        ->and($obligations[3]->observed_value['value'])->toBe(8000)
        ->and($obligations[3]->evidence_ids)->toHaveCount(2);

    // Import suite report for a DIFFERENT commit -> incompatible, suite remains not_covered
    $incompatiblePayload = json_encode([
        'schema_version' => '1.0.0',
        'tool' => 'fixture-phpunit',
        'scope' => 'coupon-suite',
        'commit_sha' => $otherSha,
        'status' => 'passed',
        'summary' => ['total' => 5, 'passed' => 5, 'failed' => 0],
    ], JSON_THROW_ON_ERROR);

    $this->post("/runs/{$defectRun->id}/evidences/import", [
        'report_json' => $incompatiblePayload,
    ])->assertRedirect("/runs/{$defectRun->id}");

    /** @var RunControl $suiteControl */
    $suiteControl = $defectRun->controls()->where('control_key', 'technical_suite')->firstOrFail();
    expect($suiteControl->coverage_status)->toBe('not_covered');

    /** @var RunEvidence $incompatEvidence */
    $incompatEvidence = $defectRun->evidences()->where('origin', 'imported_report')->firstOrFail();
    expect($incompatEvidence->revision_compatibility)->toBe('incompatible');

    // Import suite report for the EXACT commit -> compatible, suite covered, functional verdict stays failed
    $compatiblePayload = json_encode([
        'schema_version' => '1.0.0',
        'tool' => 'fixture-phpunit',
        'scope' => 'coupon-suite',
        'commit_sha' => $sha,
        'status' => 'passed',
        'summary' => ['total' => 5, 'passed' => 5, 'failed' => 0],
    ], JSON_THROW_ON_ERROR);

    $this->post("/runs/{$defectRun->id}/evidences/import", [
        'report_json' => $compatiblePayload,
    ])->assertRedirect("/runs/{$defectRun->id}");

    $suiteControl->refresh();
    $defectRun->refresh();
    expect($suiteControl->coverage_status)->toBe('covered')
        ->and($suiteControl->control_verdict)->toBe('passed')
        ->and($defectRun->criterion_verdict)->toBe('failed');

    // Authorization and dependencies remain not_covered
    $authControl = $defectRun->controls()->where('control_key', 'authorization')->firstOrFail();
    $depsControl = $defectRun->controls()->where('control_key', 'dependencies')->firstOrFail();
    expect($authControl->coverage_status)->toBe('not_covered')
        ->and($depsControl->coverage_status)->toBe('not_covered');

    // Integrity and manifest export
    $verifier = new EvidenceIntegrityVerifier;
    foreach ($defectRun->evidences as $ev) {
        $check = $verifier->verifyRunEvidence($ev);
        expect($check['exists'])->toBeTrue()
            ->and($check['matches_stored_hash'])->toBeTrue();
    }

    $this->getJson("/runs/{$defectRun->id}/manifest")
        ->assertOk()
        ->assertJsonPath('run.id', $defectRun->id)
        ->assertJsonPath('run.commit_sha', $sha);

    // 2. Missing final read -> inconclusive
    $this->post("/projects/{$project->id}/runs", [
        'action' => 'launch',
        'repository_id' => 'asvp-coupon-fixture',
        'commit_sha' => $sha,
        'environment_profile' => 'local',
        'fixture_variant' => 'missing_final_read',
        'criterion_code' => 'CUP-01',
        'source_type' => 'manual',
        'statement_text' => CouponCriterionCatalog::DEFAULT_STATEMENT,
        'confirmed_by' => 'Revisor',
        'obligations_spec' => CouponCriterionCatalog::defaultObligationsSpec(),
    ])->assertRedirect();

    $missingReadRun = VerificationRun::query()
        ->where('fixture_variant', 'missing_final_read')
        ->firstOrFail();
    (new ExecuteVerificationRunJob($missingReadRun->id))->handle($runner);
    $missingReadRun->refresh();
    expect($missingReadRun->execution_status)->toBe('completed')
        ->and($missingReadRun->criterion_verdict)->toBe('inconclusive');

    // 3. Unavailable fixture -> blocked
    $this->post("/projects/{$project->id}/runs", [
        'action' => 'launch',
        'repository_id' => 'asvp-coupon-fixture',
        'commit_sha' => $sha,
        'environment_profile' => 'local',
        'fixture_variant' => 'unavailable',
        'criterion_code' => 'CUP-01',
        'source_type' => 'manual',
        'statement_text' => CouponCriterionCatalog::DEFAULT_STATEMENT,
        'confirmed_by' => 'Revisor',
        'obligations_spec' => CouponCriterionCatalog::defaultObligationsSpec(),
    ])->assertRedirect();

    $blockedRun = VerificationRun::query()
        ->where('fixture_variant', 'unavailable')
        ->firstOrFail();
    (new ExecuteVerificationRunJob($blockedRun->id))->handle($runner);
    $blockedRun->refresh();
    expect($blockedRun->execution_status)->toBe('blocked')
        ->and($blockedRun->criterion_verdict)->toBe('blocked');
});
