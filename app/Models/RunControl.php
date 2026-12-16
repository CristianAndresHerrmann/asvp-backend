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
 * @property string $verification_run_id
 * @property string $control_key
 * @property string $dimension
 * @property bool $planned
 * @property string $coverage_status
 * @property string $control_verdict
 * @property string|null $summary
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property-read VerificationRun $verificationRun
 * @property-read Collection<int, RunObligationResult> $obligationResults
 * @property-read Collection<int, RunEvidence> $evidences
 */
class RunControl extends Model
{
    use HasUuids;

    protected $table = 'run_controls';

    protected $keyType = 'string';

    public $incrementing = false;

    /** @var list<string> */
    protected $fillable = [
        'verification_run_id',
        'control_key',
        'dimension',
        'planned',
        'coverage_status',
        'control_verdict',
        'summary',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'planned' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<VerificationRun, $this>
     */
    public function verificationRun(): BelongsTo
    {
        return $this->belongsTo(VerificationRun::class, 'verification_run_id');
    }

    /**
     * @return HasMany<RunObligationResult, $this>
     */
    public function obligationResults(): HasMany
    {
        return $this->hasMany(RunObligationResult::class, 'run_control_id')->orderBy('position');
    }

    /**
     * @return HasMany<RunEvidence, $this>
     */
    public function evidences(): HasMany
    {
        return $this->hasMany(RunEvidence::class, 'run_control_id');
    }
}
