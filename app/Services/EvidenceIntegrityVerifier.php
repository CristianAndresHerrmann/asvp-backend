<?php

namespace App\Services;

use App\Models\TechnicalSmokeRun;
use Illuminate\Support\Facades\Storage;

final class EvidenceIntegrityVerifier
{
    /**
     * Verify persisted evidence bytes against stored SHA-256 without regenerating files.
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
        if ($run->evidence_path === null || $run->evidence_path === '') {
            return [
                'exists' => false,
                'matches_stored_hash' => false,
                'stored_sha256' => $run->evidence_sha256,
                'computed_sha256' => null,
                'stored_size_bytes' => $run->evidence_size_bytes,
                'computed_size_bytes' => null,
            ];
        }

        $disk = Storage::disk($run->evidence_disk);
        if (! $disk->exists($run->evidence_path)) {
            return [
                'exists' => false,
                'matches_stored_hash' => false,
                'stored_sha256' => $run->evidence_sha256,
                'computed_sha256' => null,
                'stored_size_bytes' => $run->evidence_size_bytes,
                'computed_size_bytes' => null,
            ];
        }

        $bytes = $disk->get($run->evidence_path);
        if (! is_string($bytes)) {
            return [
                'exists' => false,
                'matches_stored_hash' => false,
                'stored_sha256' => $run->evidence_sha256,
                'computed_sha256' => null,
                'stored_size_bytes' => $run->evidence_size_bytes,
                'computed_size_bytes' => null,
            ];
        }

        $computedSha = hash('sha256', $bytes);
        $computedSize = strlen($bytes);
        $matches = $run->evidence_sha256 !== null
            && hash_equals($run->evidence_sha256, $computedSha)
            && $run->evidence_size_bytes === $computedSize;

        return [
            'exists' => true,
            'matches_stored_hash' => $matches,
            'stored_sha256' => $run->evidence_sha256,
            'computed_sha256' => $computedSha,
            'stored_size_bytes' => $run->evidence_size_bytes,
            'computed_size_bytes' => $computedSize,
        ];
    }
}
