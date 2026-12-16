<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property string $name
 * @property string $repository_id
 * @property string|null $description
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property-read Collection<int, CriterionVersion> $criterionVersions
 * @property-read Collection<int, VerificationRun> $verificationRuns
 */
class Project extends Model
{
    use HasUuids;

    protected $table = 'projects';

    protected $keyType = 'string';

    public $incrementing = false;

    /** @var list<string> */
    protected $fillable = [
        'name',
        'repository_id',
        'description',
    ];

    /**
     * @return HasMany<CriterionVersion, $this>
     */
    public function criterionVersions(): HasMany
    {
        return $this->hasMany(CriterionVersion::class, 'project_id');
    }

    /**
     * @return HasMany<VerificationRun, $this>
     */
    public function verificationRuns(): HasMany
    {
        return $this->hasMany(VerificationRun::class, 'project_id');
    }
}
