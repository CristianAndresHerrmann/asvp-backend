<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $criterion_code
 * @property int $criterion_revision
 * @property array<string, mixed> $criterion_expectation
 * @property string $repository_id
 * @property string $commit_sha
 * @property string $fixture_version
 * @property string $fixture_data_version
 * @property string $fixture_variant
 * @property string $execution_status
 * @property string $criterion_verdict
 * @property string|null $verdict_reason
 * @property string $evidence_disk
 * @property string|null $evidence_path
 * @property string|null $evidence_sha256
 * @property int|null $evidence_size_bytes
 * @property CarbonInterface|null $queued_at
 * @property CarbonInterface|null $started_at
 * @property CarbonInterface|null $finished_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class TechnicalSmokeRun extends Model
{
    use HasUuids;

    protected $table = 'technical_smoke_runs';

    protected $keyType = 'string';

    public $incrementing = false;

    /** @var list<string> */
    protected $fillable = [
        'criterion_code',
        'criterion_revision',
        'criterion_expectation',
        'repository_id',
        'commit_sha',
        'fixture_version',
        'fixture_data_version',
        'fixture_variant',
        'execution_status',
        'criterion_verdict',
        'verdict_reason',
        'evidence_disk',
        'evidence_path',
        'evidence_sha256',
        'evidence_size_bytes',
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
            'criterion_revision' => 'integer',
            'criterion_expectation' => 'array',
            'evidence_size_bytes' => 'integer',
            'queued_at' => 'datetime',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }
}
