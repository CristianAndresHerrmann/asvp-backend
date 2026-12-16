<?php

namespace App\Http\Controllers;

use App\Jobs\ExecuteVerificationRunJob;
use App\Models\CriterionVersion;
use App\Models\Project;
use App\Models\RunControl;
use App\Models\RunEvidence;
use App\Models\VerificationRun;
use App\Services\EvidenceIntegrityVerifier;
use App\Services\Verification\CouponCriterionCatalog;
use App\Services\Verification\RunManifestExporter;
use App\Services\Verification\TechnicalSuiteReportImporter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

class VerificationRunController extends Controller
{
    public function create(Request $request, Project $project): Response
    {
        $cloneFromId = $request->query('clone_from');
        $clonedRun = is_string($cloneFromId)
            ? VerificationRun::query()
                ->where('project_id', $project->id)
                ->with(['criterionVersion', 'controls'])
                ->find($cloneFromId)
            : null;

        return Inertia::render('Runs/Create', [
            'project' => $project,
            'run' => null,
            'clonedFrom' => $clonedRun,
            'defaults' => [
                'criterion_code' => CouponCriterionCatalog::DEFAULT_CODE,
                'statement_text' => CouponCriterionCatalog::DEFAULT_STATEMENT,
                'obligations_spec' => CouponCriterionCatalog::defaultObligationsSpec(),
                'document_template' => CouponCriterionCatalog::demoDocumentTemplate(),
                'environment_profile' => 'local',
                'fixture_variant' => 'control_ok',
            ],
        ]);
    }

    public function store(Request $request, Project $project): RedirectResponse
    {
        $validated = $this->validateRunInput($request);
        $action = $validated['action'];

        if ($action === 'launch') {
            $this->assertLaunchable($validated);
        }

        $run = DB::transaction(function () use ($project, $validated, $action): VerificationRun {
            $criterion = $this->resolveOrCreateCriterionVersion($project, $validated);

            $frozenConfig = [
                'repository_id' => $validated['repository_id'],
                'commit_sha' => $validated['commit_sha'],
                'environment_profile' => $validated['environment_profile'],
                'fixture_variant' => $validated['fixture_variant'],
                'criterion_code' => $criterion->code,
                'criterion_revision' => $criterion->revision,
                'source_type' => $criterion->source_type,
                'obligations_spec' => $criterion->obligations_spec,
            ];

            $run = VerificationRun::query()->create([
                'project_id' => $project->id,
                'criterion_version_id' => $criterion->id,
                'repository_id' => $validated['repository_id'],
                'commit_sha' => $validated['commit_sha'],
                'environment_profile' => $validated['environment_profile'],
                'fixture_version' => (string) config('asvp.fixture_version', '1.1.0'),
                'fixture_data_version' => (string) config('asvp.fixture_data_version', '2026.12.14-i1-04'),
                'scenario_key' => 'coupon_sequential',
                'fixture_variant' => $validated['fixture_variant'],
                'selected_controls' => ['coupon_sequential', 'technical_suite', 'authorization', 'dependencies'],
                'frozen_config' => $frozenConfig,
                'execution_status' => $action === 'launch' ? 'queued' : 'draft',
                'criterion_verdict' => 'pending',
                'external_cost_usd' => '0.0000',
                'cost_metadata' => [
                    'currency' => 'USD',
                    'inference_calls' => 0,
                    'external_services' => [],
                ],
                'queued_at' => $action === 'launch' ? now() : null,
            ]);

            $this->initializeControls($run);

            if ($action === 'launch') {
                ExecuteVerificationRunJob::dispatch($run->id)->afterCommit();
            }

            return $run;
        });

        if ($action === 'draft') {
            Log::info('verification.run.draft_saved', [
                'run_id' => $run->id,
                'project_id' => $run->project_id,
                'commit_sha' => $run->commit_sha,
                'criterion_code' => $run->criterionVersion->code,
                'criterion_revision' => $run->criterionVersion->revision,
            ]);

            return redirect()
                ->route('runs.edit', ['run' => $run->id])
                ->with('status', 'Borrador guardado. Confirmá el criterio y todas las obligaciones antes de ejecutar.');
        }

        Log::info('verification.run.queued', [
            'run_id' => $run->id,
            'project_id' => $run->project_id,
            'commit_sha' => $run->commit_sha,
            'criterion_code' => $run->criterionVersion->code,
            'criterion_revision' => $run->criterionVersion->revision,
            'source_type' => $run->criterionVersion->source_type,
            'fixture_variant' => $run->fixture_variant,
        ]);

        return redirect()
            ->route('runs.show', ['run' => $run->id])
            ->with('status', 'Verificación encolada para ejecución en worker.');
    }

    public function edit(VerificationRun $run): Response|RedirectResponse
    {
        if ($run->execution_status !== 'draft') {
            return redirect()->route('runs.show', ['run' => $run->id]);
        }

        $run->load(['project', 'criterionVersion', 'controls']);

        return Inertia::render('Runs/Create', [
            'project' => $run->project,
            'run' => $run,
            'clonedFrom' => null,
            'defaults' => [
                'criterion_code' => CouponCriterionCatalog::DEFAULT_CODE,
                'statement_text' => CouponCriterionCatalog::DEFAULT_STATEMENT,
                'obligations_spec' => CouponCriterionCatalog::defaultObligationsSpec(),
                'document_template' => CouponCriterionCatalog::demoDocumentTemplate(),
                'environment_profile' => 'local',
                'fixture_variant' => 'control_ok',
            ],
        ]);
    }

    public function update(Request $request, VerificationRun $run): RedirectResponse
    {
        if ($run->execution_status !== 'draft') {
            return redirect()
                ->route('runs.show', ['run' => $run->id])
                ->with('warning', 'Solo los borradores pueden modificarse; para cambiar criterios o commit creá una nueva corrida.');
        }

        $validated = $this->validateRunInput($request);
        $action = $validated['action'];

        if ($action === 'launch') {
            $this->assertLaunchable($validated);
        }

        $run->load('project');

        DB::transaction(function () use ($run, $validated, $action): void {
            $criterion = $this->resolveOrCreateCriterionVersion($run->project, $validated);

            $run->forceFill([
                'criterion_version_id' => $criterion->id,
                'repository_id' => $validated['repository_id'],
                'commit_sha' => $validated['commit_sha'],
                'environment_profile' => $validated['environment_profile'],
                'fixture_variant' => $validated['fixture_variant'],
                'frozen_config' => [
                    'repository_id' => $validated['repository_id'],
                    'commit_sha' => $validated['commit_sha'],
                    'environment_profile' => $validated['environment_profile'],
                    'fixture_variant' => $validated['fixture_variant'],
                    'criterion_code' => $criterion->code,
                    'criterion_revision' => $criterion->revision,
                    'source_type' => $criterion->source_type,
                    'obligations_spec' => $criterion->obligations_spec,
                ],
                'execution_status' => $action === 'launch' ? 'queued' : 'draft',
                'queued_at' => $action === 'launch' ? now() : null,
            ])->save();

            if ($action === 'launch') {
                ExecuteVerificationRunJob::dispatch($run->id)->afterCommit();
            }
        });

        if ($action === 'draft') {
            Log::info('verification.run.draft_saved', [
                'run_id' => $run->id,
                'project_id' => $run->project_id,
                'commit_sha' => $run->commit_sha,
                'criterion_code' => $run->criterionVersion->code,
                'criterion_revision' => $run->criterionVersion->revision,
            ]);

            return redirect()
                ->route('runs.edit', ['run' => $run->id])
                ->with('status', 'Borrador actualizado.');
        }

        Log::info('verification.run.queued', [
            'run_id' => $run->id,
            'project_id' => $run->project_id,
            'commit_sha' => $run->commit_sha,
            'criterion_code' => $run->criterionVersion->code,
            'criterion_revision' => $run->criterionVersion->revision,
            'source_type' => $run->criterionVersion->source_type,
            'fixture_variant' => $run->fixture_variant,
        ]);

        return redirect()
            ->route('runs.show', ['run' => $run->id])
            ->with('status', 'Verificación encolada para ejecución en worker.');
    }

    public function show(VerificationRun $run, EvidenceIntegrityVerifier $verifier): Response
    {
        $run->load([
            'project',
            'criterionVersion',
            'controls',
            'obligationResults',
            'evidences',
        ]);

        /** @var array<string, array<string, mixed>> $integrityById */
        $integrityById = [];
        /** @var RunEvidence $evidence */
        foreach ($run->evidences as $evidence) {
            $integrityById[$evidence->id] = $verifier->verifyRunEvidence($evidence);
        }

        return Inertia::render('Runs/Show', [
            'run' => $run,
            'evidenceIntegrityById' => $integrityById,
        ]);
    }

    public function importEvidence(
        Request $request,
        VerificationRun $run,
        TechnicalSuiteReportImporter $importer,
    ): RedirectResponse {
        $rawJson = $request->input('report_json');
        if ($request->hasFile('report_file')) {
            $file = $request->file('report_file');
            if ($file !== null && $file->isValid()) {
                $rawJson = $file->getContent();
            }
        }

        if (! is_string($rawJson) || trim($rawJson) === '') {
            throw ValidationException::withMessages([
                'report_json' => 'Pegá el contenido JSON del reporte o seleccioná un archivo .json válido.',
            ]);
        }

        try {
            $evidence = $importer->import($run, $rawJson);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages([
                'report_json' => $e->getMessage(),
            ]);
        }

        if ($evidence->revision_compatibility === 'incompatible') {
            return redirect()
                ->route('runs.show', ['run' => $run->id])
                ->with('warning', $evidence->incompatibility_reason ?? 'Evidencia importada con discrepancia de revisión.');
        }

        return redirect()
            ->route('runs.show', ['run' => $run->id])
            ->with('status', 'Reporte de suite técnica importado y vinculado al commit evaluado.');
    }

    public function manifest(VerificationRun $run, RunManifestExporter $exporter): JsonResponse
    {
        return response()->json($exporter->export($run), 200, [
            'Content-Disposition' => sprintf('attachment; filename="asvp-run-%s-manifest.json"', $run->id),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * @return array{
     *     action: 'draft'|'launch',
     *     repository_id: string,
     *     commit_sha: string,
     *     environment_profile: string,
     *     fixture_variant: string,
     *     criterion_code: string,
     *     source_type: 'manual'|'document',
     *     source_reference: string|null,
     *     source_revision: string|null,
     *     source_excerpt: string|null,
     *     statement_text: string,
     *     confirmed_by: string|null,
     *     obligations_spec: list<array<string, mixed>>
     * }
     */
    private function validateRunInput(Request $request): array
    {
        /** @var array<string, mixed> $validated */
        $validated = $request->validate([
            'action' => ['required', 'string', 'in:draft,launch'],
            'repository_id' => ['required', 'string', 'max:160'],
            'commit_sha' => ['required', 'string', 'regex:/^[0-9a-f]{40}$/'],
            'environment_profile' => ['required', 'string', 'in:local'],
            'fixture_variant' => ['required', 'string', 'in:control_ok,defect_side_effect,missing_final_read,first_apply_rejected,unavailable'],
            'criterion_code' => ['required', 'string', 'max:64'],
            'source_type' => ['required', 'string', 'in:manual,document'],
            'source_reference' => ['nullable', 'string', 'max:255'],
            'source_revision' => ['nullable', 'string', 'max:64'],
            'source_excerpt' => ['nullable', 'string', 'max:2000'],
            'statement_text' => ['required', 'string', 'max:4000'],
            'confirmed_by' => ['nullable', 'string', 'max:120'],
            'obligations_spec' => ['required', 'array', 'min:1'],
            'obligations_spec.*.code' => ['required', 'string', 'max:64'],
            'obligations_spec.*.label' => ['required', 'string', 'max:160'],
            'obligations_spec.*.expected_value' => ['nullable'],
            'obligations_spec.*.expected_display' => ['required', 'string', 'max:255'],
            'obligations_spec.*.authorized' => ['required', 'boolean'],
            'obligations_spec.*.clarification_required' => ['nullable', 'string', 'max:500'],
            'obligations_spec.*.depends_on' => ['nullable', 'string', 'max:64'],
        ], [
            'commit_sha.regex' => 'El commit debe ser un SHA Git hexadecimal exacto de 40 caracteres en minúscula (no se aceptan ramas ni refs flotantes).',
        ]);

        /** @var list<array<string, mixed>> $obligations */
        $obligations = array_values($validated['obligations_spec']);

        return [
            'action' => $validated['action'] === 'launch' ? 'launch' : 'draft',
            'repository_id' => (string) $validated['repository_id'],
            'commit_sha' => (string) $validated['commit_sha'],
            'environment_profile' => (string) $validated['environment_profile'],
            'fixture_variant' => (string) $validated['fixture_variant'],
            'criterion_code' => (string) $validated['criterion_code'],
            'source_type' => $validated['source_type'] === 'document' ? 'document' : 'manual',
            'source_reference' => is_string($validated['source_reference'] ?? null) && trim($validated['source_reference']) !== ''
                ? trim($validated['source_reference'])
                : null,
            'source_revision' => is_string($validated['source_revision'] ?? null) && trim($validated['source_revision']) !== ''
                ? trim($validated['source_revision'])
                : null,
            'source_excerpt' => is_string($validated['source_excerpt'] ?? null) && trim($validated['source_excerpt']) !== ''
                ? trim($validated['source_excerpt'])
                : null,
            'statement_text' => (string) $validated['statement_text'],
            'confirmed_by' => is_string($validated['confirmed_by'] ?? null) && trim($validated['confirmed_by']) !== ''
                ? trim($validated['confirmed_by'])
                : null,
            'obligations_spec' => $obligations,
        ];
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function assertLaunchable(array $validated): void
    {
        $errors = [];

        if ($validated['confirmed_by'] === null) {
            $errors['confirmed_by'] = 'Confirmá el criterio indicando el nombre del revisor antes de ejecutar.';
        }

        if ($validated['source_type'] === 'document') {
            if (($validated['source_reference'] ?? '') === '') {
                $errors['source_reference'] = 'Indicá la referencia del ticket o documento de origen.';
            }
            if (($validated['source_revision'] ?? '') === '') {
                $errors['source_revision'] = 'Indicá la revisión de la fuente documental.';
            }
            if (($validated['source_excerpt'] ?? '') === '') {
                $errors['source_excerpt'] = 'Incluí el fragmento del ticket o documento que autoriza el criterio.';
            }
        }

        /** @var list<array<string, mixed>> $obligations */
        $obligations = $validated['obligations_spec'];
        foreach ($obligations as $obligation) {
            if (($obligation['authorized'] ?? false) !== true || $obligation['expected_value'] === null || $obligation['expected_value'] === '') {
                $code = is_string($obligation['code'] ?? null) ? $obligation['code'] : 'obligación';
                $errors['obligations_spec'] = sprintf(
                    'La obligación %s no tiene criterio autorizado o valor esperado definido. Aclarala o guardá la verificación como borrador.',
                    $code
                );
                break;
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function resolveOrCreateCriterionVersion(Project $project, array $validated): CriterionVersion
    {
        /** @var CriterionVersion|null $latest */
        $latest = CriterionVersion::query()
            ->where('project_id', $project->id)
            ->where('code', $validated['criterion_code'])
            ->orderByDesc('revision')
            ->first();

        $nextRevision = $latest !== null ? $latest->revision + 1 : 1;

        if ($latest !== null && $this->matchesCriterionPayload($latest, $validated)) {
            return $latest;
        }

        return CriterionVersion::query()->create([
            'project_id' => $project->id,
            'code' => $validated['criterion_code'],
            'revision' => $nextRevision,
            'source_type' => $validated['source_type'],
            'source_reference' => $validated['source_reference'],
            'source_revision' => $validated['source_revision'],
            'source_excerpt' => $validated['source_excerpt'],
            'statement_text' => $validated['statement_text'],
            'obligations_spec' => $validated['obligations_spec'],
            'confirmed_by' => $validated['confirmed_by'],
            'confirmed_at' => $validated['confirmed_by'] !== null ? now() : null,
            'supersedes_version_id' => $latest?->id,
        ]);
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function matchesCriterionPayload(CriterionVersion $existing, array $validated): bool
    {
        return $existing->source_type === $validated['source_type']
            && $existing->source_reference === $validated['source_reference']
            && $existing->source_revision === $validated['source_revision']
            && $existing->source_excerpt === $validated['source_excerpt']
            && $existing->statement_text === $validated['statement_text']
            && $existing->confirmed_by === $validated['confirmed_by']
            && $existing->obligations_spec === $validated['obligations_spec'];
    }

    private function initializeControls(VerificationRun $run): void
    {
        $controls = [
            [
                'control_key' => 'coupon_sequential',
                'dimension' => 'functional',
                'planned' => true,
                'coverage_status' => 'not_covered',
                'control_verdict' => 'pending',
                'summary' => 'Control funcional y robustez ante reintento secuencial (CUP-01).',
            ],
            [
                'control_key' => 'technical_suite',
                'dimension' => 'technical',
                'planned' => true,
                'coverage_status' => 'not_covered',
                'control_verdict' => 'pending',
                'summary' => 'No cubierta: pendiente de evidencia importada para el commit.',
            ],
            [
                'control_key' => 'authorization',
                'dimension' => 'security',
                'planned' => true,
                'coverage_status' => 'not_covered',
                'control_verdict' => 'pending',
                'summary' => 'No cubierta: control de autorización planificado para I2.',
            ],
            [
                'control_key' => 'dependencies',
                'dimension' => 'security',
                'planned' => true,
                'coverage_status' => 'not_covered',
                'control_verdict' => 'pending',
                'summary' => 'No cubierta: análisis de dependencias planificado para I2.',
            ],
        ];

        foreach ($controls as $control) {
            RunControl::query()->create([
                'verification_run_id' => $run->id,
                ...$control,
            ]);
        }
    }
}
