<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $verification_run_id
 * @property string $run_control_id
 * @property string $obligation_code
 * @property string $label
 * @property int $position
 * @property array<string, mixed> $expected_spec
 * @property array<string, mixed>|null $observed_value
 * @property string $verdict
 * @property string|null $reason
 * @property array<int, string> $evidence_ids
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property-read VerificationRun $verificationRun
 * @property-read RunControl $runControl
 */
class RunObligationResult extends Model
{
    use HasUuids;

    protected $table = 'run_obligation_results';

    protected $keyType = 'string';

    public $incrementing = false;

    /** @var list<string> */
    protected $fillable = [
        'verification_run_id',
        'run_control_id',
        'obligation_code',
        'label',
        'position',
        'expected_spec',
        'observed_value',
        'verdict',
        'reason',
        'evidence_ids',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'expected_spec' => 'array',
            'observed_value' => 'array',
            'evidence_ids' => 'array',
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
     * @return BelongsTo<RunControl, $this>
     */
    public function runControl(): BelongsTo
    {
        return $this->belongsTo(RunControl::class, 'run_control_id');
    }
}
