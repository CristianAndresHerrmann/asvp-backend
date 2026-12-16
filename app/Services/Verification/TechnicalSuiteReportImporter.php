<?php

namespace App\Services\Verification;

use App\Models\RunControl;
use App\Models\RunEvidence;
use App\Models\VerificationRun;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

final class TechnicalSuiteReportImporter
{
    public function __construct(
        private readonly EvidenceArtifactStore $artifactStore,
    ) {}

    /**
     * Validate and import a technical suite JSON report for a verification run.
     */
    public function import(VerificationRun $run, string $rawJson): RunEvidence
    {
        try {
            /** @var mixed $decoded */
            $decoded = json_decode($rawJson, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new InvalidArgumentException('El reporte importado no es un JSON válido: '.$e->getMessage());
        }

        if (! is_array($decoded)) {
            throw new InvalidArgumentException('El reporte debe ser un objeto JSON.');
        }

        $tool = $decoded['tool'] ?? null;
        $scope = $decoded['scope'] ?? null;
        $commitSha = $decoded['commit_sha'] ?? null;
        $status = $decoded['status'] ?? null;
        $summary = $decoded['summary'] ?? null;

        if (! is_string($tool) || trim($tool) === '') {
            throw new InvalidArgumentException('El reporte requiere el campo "tool".');
        }

        if (! is_string($scope) || trim($scope) === '') {
            throw new InvalidArgumentException('El reporte requiere el campo "scope".');
        }

        if (! is_string($commitSha) || preg_match('/^[0-9a-f]{40}$/', $commitSha) !== 1) {
            throw new InvalidArgumentException('El campo "commit_sha" del reporte debe ser un SHA hexadecimal de 40 caracteres en minúscula.');
        }

        if (! is_string($status) || ! in_array($status, ['passed', 'failed'], true)) {
            throw new InvalidArgumentException('El campo "status" del reporte debe ser "passed" o "failed".');
        }

        if (! is_array($summary)) {
            throw new InvalidArgumentException('El reporte requiere un objeto "summary".');
        }

        $capturedAt = now();
        if (is_string($decoded['captured_at'] ?? null)) {
            try {
                $capturedAt = CarbonImmutable::parse($decoded['captured_at']);
            } catch (\Throwable) {
                $capturedAt = now();
            }
        }

        $control = RunControl::query()
            ->where('verification_run_id', $run->id)
            ->where('control_key', 'technical_suite')
            ->first();

        $isCompatible = hash_equals($run->commit_sha, $commitSha);
        $compatibility = $isCompatible ? 'compatible' : 'incompatible';
        $incompatibilityReason = $isCompatible
            ? null
            : sprintf(
                'Discrepancia de revisión: el reporte corresponde al commit %s y la corrida evalúa %s.',
                $commitSha,
                $run->commit_sha
            );

        $existingCount = RunEvidence::query()
            ->where('verification_run_id', $run->id)
            ->where('origin', 'imported_report')
            ->count();
        $code = 'SUITE-'.($existingCount + 1);

        $summaryText = sprintf(
            'Suite %s (%s): %s — total: %d, aprobados: %d, fallidos: %d.',
            $tool,
            $scope,
            $status,
            is_numeric($summary['total'] ?? null) ? (int) $summary['total'] : 0,
            is_numeric($summary['passed'] ?? null) ? (int) $summary['passed'] : 0,
            is_numeric($summary['failed'] ?? null) ? (int) $summary['failed'] : 0,
        );

        /** @var array<string, mixed> $decoded */
        $evidence = $this->artifactStore->persist(
            run: $run,
            control: $control,
            evidenceCode: $code,
            title: sprintf('Reporte importado · %s (%s)', $tool, $compatibility),
            origin: 'imported_report',
            filename: strtolower($code).'.json',
            payload: $decoded,
            observationSummary: [
                'tool' => $tool,
                'scope' => $scope,
                'status' => $status,
                'summary' => $summary,
                'reported_commit_sha' => $commitSha,
                'revision_compatibility' => $compatibility,
                'summary_text' => $summaryText,
            ],
            reportedCommitSha: $commitSha,
            revisionCompatibility: $compatibility,
            incompatibilityReason: $incompatibilityReason,
            toolName: $tool,
            scope: $scope,
            capturedAt: $capturedAt,
        );

        $run->forceFill([
            'evidence_total_bytes' => $run->evidence_total_bytes + $evidence->size_bytes,
        ])->save();

        if ($control !== null) {
            if ($isCompatible) {
                $control->forceFill([
                    'coverage_status' => 'covered',
                    'control_verdict' => $status,
                    'summary' => sprintf(
                        'Suite técnica (%s · %s) compatible con el commit evaluado.',
                        $tool,
                        $scope
                    ),
                ])->save();
            } elseif ($control->coverage_status !== 'covered') {
                $control->forceFill([
                    'coverage_status' => 'not_covered',
                    'control_verdict' => 'pending',
                    'summary' => $incompatibilityReason.' Cobertura pendiente de evidencia válida para el commit actual.',
                ])->save();
            }
        }

        if ($isCompatible) {
            Log::info('verification.suite_report.imported', [
                'run_id' => $run->id,
                'evidence_code' => $code,
                'tool' => $tool,
                'scope' => $scope,
                'commit_sha' => $commitSha,
                'status' => $status,
            ]);
        } else {
            Log::warning('verification.suite_report.incompatible_commit', [
                'run_id' => $run->id,
                'evidence_code' => $code,
                'tool' => $tool,
                'reported_commit_sha' => $commitSha,
                'evaluated_commit_sha' => $run->commit_sha,
            ]);
        }

        return $evidence;
    }
}
