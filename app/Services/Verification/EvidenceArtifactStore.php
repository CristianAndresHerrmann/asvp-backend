<?php

namespace App\Services\Verification;

use App\Models\RunControl;
use App\Models\RunEvidence;
use App\Models\VerificationRun;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Storage;

final class EvidenceArtifactStore
{
    /**
     * Persist a canonical JSON artifact on the evidence disk and record it in PostgreSQL.
     *
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $observationSummary
     */
    public function persist(
        VerificationRun $run,
        ?RunControl $control,
        string $evidenceCode,
        string $title,
        string $origin,
        string $filename,
        array $payload,
        array $observationSummary,
        string $reportedCommitSha,
        string $revisionCompatibility,
        ?string $incompatibilityReason = null,
        ?string $toolName = null,
        ?string $scope = null,
        ?CarbonInterface $capturedAt = null,
    ): RunEvidence {
        $canonicalJson = json_encode(
            $payload,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
        )."\n";

        $diskName = (string) config('asvp.evidence_disk', 'evidence');
        $relativePath = "verification-runs/{$run->id}/{$filename}";

        Storage::disk($diskName)->put($relativePath, $canonicalJson);

        return RunEvidence::query()->create([
            'verification_run_id' => $run->id,
            'run_control_id' => $control?->id,
            'evidence_code' => $evidenceCode,
            'title' => $title,
            'origin' => $origin,
            'tool_name' => $toolName,
            'scope' => $scope,
            'reported_commit_sha' => $reportedCommitSha,
            'revision_compatibility' => $revisionCompatibility,
            'incompatibility_reason' => $incompatibilityReason,
            'observation_summary' => $observationSummary,
            'disk' => $diskName,
            'storage_path' => $relativePath,
            'sha256' => hash('sha256', $canonicalJson),
            'size_bytes' => strlen($canonicalJson),
            'captured_at' => $capturedAt ?? now(),
        ]);
    }
}
