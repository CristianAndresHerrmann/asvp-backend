<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property string $project_id
 * @property string $criterion_version_id
 * @property string $repository_id
 * @property string $commit_sha
 * @property string $environment_profile
 * @property string $fixture_version
 * @property string $fixture_data_version
 * @property string $scenario_key
 * @property string $fixture_variant
 * @property array<int, string> $selected_controls
 * @property array<string, mixed> $frozen_config
 * @property string $execution_status
 * @property string $criterion_verdict
 * @property string|null $verdict_reason
 * @property int|null $duration_ms
 * @property int $evidence_total_bytes
 * @property string $external_cost_usd
 * @property array<string, mixed>|null $cost_metadata
 * @property CarbonInterface|null $queued_at
 * @property CarbonInterface|null $started_at
 * @property CarbonInterface|null $finished_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property-read Project $project
 * @property-read CriterionVersion $criterionVersion
 * @property-read Collection<int, RunControl> $controls
 * @property-read Collection<int, RunObligationResult> $obligationResults
 * @property-read Collection<int, RunEvidence> $evidences
 */
class VerificationRun extends Model
{
    use HasUuids;

    protected $table = 'verification_runs';

    protected $keyType = 'string';

    public $incrementing = false;

    /** @var list<string> */
    protected $fillable = [
        'project_id',
        'criterion_version_id',
        'repository_id',
        'commit_sha',
        'environment_profile',
        'fixture_version',
        'fixture_data_version',
        'scenario_key',
        'fixture_variant',
        'selected_controls',
        'frozen_config',
        'execution_status',
        'criterion_verdict',
        'verdict_reason',
        'duration_ms',
        'evidence_total_bytes',
        'external_cost_usd',
        'cost_metadata',
        'queued_at',
        'started_at',
        'finished_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'selected_controls' => 'array',
            'frozen_config' => 'array',
            'duration_ms' => 'integer',
            'evidence_total_bytes' => 'integer',
            'external_cost_usd' => 'decimal:4',
            'cost_metadata' => 'array',
            'queued_at' => 'datetime',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id');
    }

    /**
     * @return BelongsTo<CriterionVersion, $this>
     */
    public function criterionVersion(): BelongsTo
    {
        return $this->belongsTo(CriterionVersion::class, 'criterion_version_id');
    }

    /**
     * @return HasMany<RunControl, $this>
     */
    public function controls(): HasMany
    {
        return $this->hasMany(RunControl::class, 'verification_run_id');
    }

    /**
     * @return HasMany<RunObligationResult, $this>
     */
    public function obligationResults(): HasMany
    {
        return $this->hasMany(RunObligationResult::class, 'verification_run_id')->orderBy('position');
    }

    /**
     * @return HasMany<RunEvidence, $this>
     */
    public function evidences(): HasMany
    {
        return $this->hasMany(RunEvidence::class, 'verification_run_id')->orderBy('captured_at');
    }
}
