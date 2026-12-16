<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\VerificationRun;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ProjectController extends Controller
{
    public function index(): Response
    {
        $projects = Project::query()
            ->withCount('verificationRuns')
            ->orderByDesc('created_at')
            ->get();

        return Inertia::render('Projects/Index', [
            'projects' => $projects,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var array{name: string, repository_id: string, description?: string|null} $validated */
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'repository_id' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:1000'],
        ]);

        $project = Project::query()->create([
            'name' => $validated['name'],
            'repository_id' => $validated['repository_id'],
            'description' => $validated['description'] ?? null,
        ]);

        return redirect()
            ->route('projects.show', ['project' => $project->id])
            ->with('status', 'Proyecto creado correctamente.');
    }

    public function show(Project $project): Response
    {
        $runs = $project->verificationRuns()
            ->with(['criterionVersion'])
            ->orderByDesc('created_at')
            ->limit(50)
            ->get();

        return Inertia::render('Projects/Show', [
            'project' => $project,
            'runs' => $runs,
        ]);
    }

    public function compare(Request $request, Project $project): Response
    {
        $leftId = $request->query('left');
        $rightId = $request->query('right');

        $runsQuery = $project->verificationRuns()
            ->with(['criterionVersion', 'controls', 'obligationResults'])
            ->orderByDesc('created_at');

        $availableRuns = $runsQuery->get();

        /** @var VerificationRun|null $leftRun */
        $leftRun = is_string($leftId)
            ? $availableRuns->firstWhere('id', $leftId)
            : $availableRuns->get(0);

        /** @var VerificationRun|null $rightRun */
        $rightRun = is_string($rightId)
            ? $availableRuns->firstWhere('id', $rightId)
            : $availableRuns->get(1);

        $comparison = null;
        if ($leftRun !== null && $rightRun !== null) {
            $comparison = $this->buildComparison($leftRun, $rightRun);
        }

        return Inertia::render('Projects/Compare', [
            'project' => $project,
            'availableRuns' => $availableRuns,
            'leftRun' => $leftRun,
            'rightRun' => $rightRun,
            'comparison' => $comparison,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function buildComparison(VerificationRun $left, VerificationRun $right): array
    {
        $leftObligations = $left->obligationResults->keyBy('obligation_code');
        $rightObligations = $right->obligationResults->keyBy('obligation_code');

        $codes = $leftObligations->keys()
            ->merge($rightObligations->keys())
            ->unique()
            ->values();

        $rows = [];
        $allVerdictsAndObservationsMatch = $left->criterion_verdict === $right->criterion_verdict;

        foreach ($codes as $code) {
            $l = $leftObligations->get($code);
            $r = $rightObligations->get($code);

            $sameExpected = ($l !== null ? ($l->expected_spec['expected_value'] ?? null) : null)
                === ($r !== null ? ($r->expected_spec['expected_value'] ?? null) : null);
            $sameObserved = ($l !== null ? ($l->observed_value['value'] ?? null) : null)
                === ($r !== null ? ($r->observed_value['value'] ?? null) : null);
            $sameVerdict = $l?->verdict === $r?->verdict;

            if (! $sameExpected || ! $sameObserved || ! $sameVerdict) {
                $allVerdictsAndObservationsMatch = false;
            }

            $rows[] = [
                'obligation_code' => $code,
                'label' => $l !== null ? $l->label : ($r !== null ? $r->label : $code),
                'left_expected' => $l !== null ? ($l->expected_spec['expected_display'] ?? null) : null,
                'right_expected' => $r !== null ? ($r->expected_spec['expected_display'] ?? null) : null,
                'left_observed' => $l !== null ? ($l->observed_value['display'] ?? null) : null,
                'right_observed' => $r !== null ? ($r->observed_value['display'] ?? null) : null,
                'left_verdict' => $l?->verdict,
                'right_verdict' => $r?->verdict,
                'matches' => $sameExpected && $sameObserved && $sameVerdict,
            ];
        }

        return [
            'same_commit' => $left->commit_sha === $right->commit_sha,
            'same_fixture' => $left->fixture_version === $right->fixture_version
                && $left->fixture_data_version === $right->fixture_data_version,
            'different_sources' => $left->criterionVersion->source_type !== $right->criterionVersion->source_type,
            'equivalent_outcomes' => $allVerdictsAndObservationsMatch && $codes->isNotEmpty(),
            'rows' => $rows,
        ];
    }
}
