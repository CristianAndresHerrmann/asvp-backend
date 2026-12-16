<?php

namespace App\Services\Verification;

use App\Models\VerificationRun;

final class RunManifestExporter
{
    /**
     * Build a reproducible, machine-readable manifest for a verification run.
     *
     * @return array<string, mixed>
     */
    public function export(VerificationRun $run): array
    {
        $run->loadMissing([
            'project',
            'criterionVersion',
            'controls',
            'obligationResults',
            'evidences',
        ]);

        return [
            'schema_version' => '1.0.0',
            'exported_at' => now()->toIso8601String(),
            'project' => [
                'id' => $run->project->id,
                'name' => $run->project->name,
                'repository_id' => $run->project->repository_id,
            ],
            'run' => [
                'id' => $run->id,
                'repository_id' => $run->repository_id,
                'commit_sha' => $run->commit_sha,
                'environment_profile' => $run->environment_profile,
                'fixture_version' => $run->fixture_version,
                'fixture_data_version' => $run->fixture_data_version,
                'scenario_key' => $run->scenario_key,
                'fixture_variant' => $run->fixture_variant,
                'execution_status' => $run->execution_status,
                'criterion_verdict' => $run->criterion_verdict,
                'verdict_reason' => $run->verdict_reason,
                'duration_ms' => $run->duration_ms,
                'evidence_total_bytes' => $run->evidence_total_bytes,
                'external_cost_usd' => $run->external_cost_usd,
                'cost_metadata' => $run->cost_metadata,
                'queued_at' => $run->queued_at?->toIso8601String(),
                'started_at' => $run->started_at?->toIso8601String(),
                'finished_at' => $run->finished_at?->toIso8601String(),
            ],
            'criterion' => [
                'id' => $run->criterionVersion->id,
                'code' => $run->criterionVersion->code,
                'revision' => $run->criterionVersion->revision,
                'source_type' => $run->criterionVersion->source_type,
                'source_reference' => $run->criterionVersion->source_reference,
                'source_revision' => $run->criterionVersion->source_revision,
                'source_excerpt' => $run->criterionVersion->source_excerpt,
                'statement_text' => $run->criterionVersion->statement_text,
                'confirmed_by' => $run->criterionVersion->confirmed_by,
                'confirmed_at' => $run->criterionVersion->confirmed_at?->toIso8601String(),
                'obligations_spec' => $run->criterionVersion->obligations_spec,
            ],
            'controls' => $run->controls->map(static fn ($c): array => [
                'control_key' => $c->control_key,
                'dimension' => $c->dimension,
                'planned' => $c->planned,
                'coverage_status' => $c->coverage_status,
                'control_verdict' => $c->control_verdict,
                'summary' => $c->summary,
            ])->values()->all(),
            'obligations' => $run->obligationResults->map(static fn ($o): array => [
                'obligation_code' => $o->obligation_code,
                'label' => $o->label,
                'expected_spec' => $o->expected_spec,
                'observed_value' => $o->observed_value,
                'verdict' => $o->verdict,
                'reason' => $o->reason,
                'evidence_ids' => $o->evidence_ids,
            ])->values()->all(),
            'evidences' => $run->evidences->map(static fn ($e): array => [
                'id' => $e->id,
                'evidence_code' => $e->evidence_code,
                'title' => $e->title,
                'origin' => $e->origin,
                'tool_name' => $e->tool_name,
                'scope' => $e->scope,
                'reported_commit_sha' => $e->reported_commit_sha,
                'revision_compatibility' => $e->revision_compatibility,
                'incompatibility_reason' => $e->incompatibility_reason,
                'disk' => $e->disk,
                'storage_path' => $e->storage_path,
                'sha256' => $e->sha256,
                'size_bytes' => $e->size_bytes,
                'captured_at' => $e->captured_at->toIso8601String(),
            ])->values()->all(),
            'reproduction' => [
                'frozen_config' => $run->frozen_config,
                'integrity_command' => "docker compose exec -T web php artisan asvp:verify:run-integrity {$run->id} --json",
            ],
        ];
    }
}
