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
 * @property string $code
 * @property int $revision
 * @property string $source_type
 * @property string|null $source_reference
 * @property string|null $source_revision
 * @property string|null $source_excerpt
 * @property string $statement_text
 * @property array<int, array<string, mixed>> $obligations_spec
 * @property string|null $confirmed_by
 * @property CarbonInterface|null $confirmed_at
 * @property string|null $supersedes_version_id
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property-read Project $project
 * @property-read CriterionVersion|null $supersedesVersion
 * @property-read Collection<int, VerificationRun> $verificationRuns
 */
class CriterionVersion extends Model
{
    use HasUuids;

    protected $table = 'criterion_versions';

    protected $keyType = 'string';

    public $incrementing = false;

    /** @var list<string> */
    protected $fillable = [
        'project_id',
        'code',
        'revision',
        'source_type',
        'source_reference',
        'source_revision',
        'source_excerpt',
        'statement_text',
        'obligations_spec',
        'confirmed_by',
        'confirmed_at',
        'supersedes_version_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'revision' => 'integer',
            'obligations_spec' => 'array',
            'confirmed_at' => 'datetime',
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
    public function supersedesVersion(): BelongsTo
    {
        return $this->belongsTo(CriterionVersion::class, 'supersedes_version_id');
    }

    /**
     * @return HasMany<VerificationRun, $this>
     */
    public function verificationRuns(): HasMany
    {
        return $this->hasMany(VerificationRun::class, 'criterion_version_id');
    }
}
