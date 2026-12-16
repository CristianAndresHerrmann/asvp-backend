<?php

namespace App\Services;

use App\Models\RunEvidence;
use App\Models\TechnicalSmokeRun;
use Illuminate\Support\Facades\Storage;

final class EvidenceIntegrityVerifier
{
    /**
     * Verify persisted evidence bytes for a technical smoke run without regenerating files.
     *
     * @return array{
     *     exists: bool,
     *     matches_stored_hash: bool,
     *     stored_sha256: string|null,
     *     computed_sha256: string|null,
     *     stored_size_bytes: int|null,
     *     computed_size_bytes: int|null
     * }
     */
    public function verify(TechnicalSmokeRun $run): array
    {
        return $this->verifyArtifact(
            $run->evidence_disk,
            $run->evidence_path,
            $run->evidence_sha256,
            $run->evidence_size_bytes
        );
    }

    /**
     * Verify persisted evidence bytes for a verification run evidence record.
     *
     * @return array{
     *     exists: bool,
     *     matches_stored_hash: bool,
     *     stored_sha256: string|null,
     *     computed_sha256: string|null,
     *     stored_size_bytes: int|null,
     *     computed_size_bytes: int|null
     * }
     */
    public function verifyRunEvidence(RunEvidence $evidence): array
    {
        return $this->verifyArtifact(
            $evidence->disk,
            $evidence->storage_path,
            $evidence->sha256,
            $evidence->size_bytes
        );
    }

    /**
     * @return array{
     *     exists: bool,
     *     matches_stored_hash: bool,
     *     stored_sha256: string|null,
     *     computed_sha256: string|null,
     *     stored_size_bytes: int|null,
     *     computed_size_bytes: int|null
     * }
     */
    private function verifyArtifact(
        string $diskName,
        ?string $path,
        ?string $storedSha,
        ?int $storedSize,
    ): array {
        if ($path === null || $path === '') {
            return [
                'exists' => false,
                'matches_stored_hash' => false,
                'stored_sha256' => $storedSha,
                'computed_sha256' => null,
                'stored_size_bytes' => $storedSize,
                'computed_size_bytes' => null,
            ];
        }

        $disk = Storage::disk($diskName);
        if (! $disk->exists($path)) {
            return [
                'exists' => false,
                'matches_stored_hash' => false,
                'stored_sha256' => $storedSha,
                'computed_sha256' => null,
                'stored_size_bytes' => $storedSize,
                'computed_size_bytes' => null,
            ];
        }

        $bytes = $disk->get($path);
        if (! is_string($bytes)) {
            return [
                'exists' => false,
                'matches_stored_hash' => false,
                'stored_sha256' => $storedSha,
                'computed_sha256' => null,
                'stored_size_bytes' => $storedSize,
                'computed_size_bytes' => null,
            ];
        }

        $computedSha = hash('sha256', $bytes);
        $computedSize = strlen($bytes);
        $matches = $storedSha !== null
            && hash_equals($storedSha, $computedSha)
            && $storedSize === $computedSize;

        return [
            'exists' => true,
            'matches_stored_hash' => $matches,
            'stored_sha256' => $storedSha,
            'computed_sha256' => $computedSha,
            'stored_size_bytes' => $storedSize,
            'computed_size_bytes' => $computedSize,
        ];
    }
}
