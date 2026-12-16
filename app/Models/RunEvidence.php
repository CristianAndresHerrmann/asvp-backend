<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $verification_run_id
 * @property string|null $run_control_id
 * @property string $evidence_code
 * @property string $title
 * @property string $origin
 * @property string|null $tool_name
 * @property string|null $scope
 * @property string $reported_commit_sha
 * @property string $revision_compatibility
 * @property string|null $incompatibility_reason
 * @property array<string, mixed> $observation_summary
 * @property string $disk
 * @property string $storage_path
 * @property string $sha256
 * @property int $size_bytes
 * @property CarbonInterface $captured_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property-read VerificationRun $verificationRun
 * @property-read RunControl|null $runControl
 */
class RunEvidence extends Model
{
    use HasUuids;

    protected $table = 'run_evidences';

    protected $keyType = 'string';

    public $incrementing = false;

    /** @var list<string> */
    protected $fillable = [
        'verification_run_id',
        'run_control_id',
        'evidence_code',
        'title',
        'origin',
        'tool_name',
        'scope',
        'reported_commit_sha',
        'revision_compatibility',
        'incompatibility_reason',
        'observation_summary',
        'disk',
        'storage_path',
        'sha256',
        'size_bytes',
        'captured_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'observation_summary' => 'array',
            'size_bytes' => 'integer',
            'captured_at' => 'datetime',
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
