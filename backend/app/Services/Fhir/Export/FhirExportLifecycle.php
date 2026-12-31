<?php

declare(strict_types=1);

namespace App\Services\Fhir\Export;

use App\Audit\AuditDispatcher;
use App\Models\App\FhirExportJob;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Retention, cancellation and audit for bulk FHIR $export jobs.
 *
 * A bulk export is PHI written to disk, so every start, download, cancel and
 * expiry is audited and the files are deleted when the job is cancelled or
 * its retention window ends.
 */
class FhirExportLifecycle
{
    public const RESOURCE_TYPE = 'fhir_export';

    public function __construct(
        private readonly AuditDispatcher $audit,
    ) {}

    public function retentionDays(): int
    {
        return max(1, (int) config('fhir.export.retention_days', 7));
    }

    public function expiryFrom(CarbonInterface $finishedAt): CarbonInterface
    {
        return $finishedAt->copy()->addDays($this->retentionDays());
    }

    /**
     * When the job's files stop being downloadable. Completed jobs written
     * before `expires_at` existed fall back to finished_at + retention.
     */
    public function effectiveExpiry(FhirExportJob $job): ?CarbonInterface
    {
        if ($job->expires_at !== null) {
            return $job->expires_at;
        }

        return $job->finished_at !== null ? $this->expiryFrom($job->finished_at) : null;
    }

    public function isExpired(FhirExportJob $job): bool
    {
        if ($job->status === FhirExportJob::STATUS_EXPIRED) {
            return true;
        }

        $expiry = $this->effectiveExpiry($job);

        return $job->status === FhirExportJob::STATUS_COMPLETED
            && $expiry !== null
            && $expiry->isPast();
    }

    public function purgeFiles(FhirExportJob $job): void
    {
        Storage::disk('local')->deleteDirectory("fhir-exports/{$job->id}");
    }

    /**
     * Delete an export's files and mark it expired. Idempotent.
     */
    public function expire(FhirExportJob $job, string $reason, ?Request $request = null): void
    {
        $this->purgeFiles($job);

        if ($job->status !== FhirExportJob::STATUS_EXPIRED) {
            $job->update([
                'status' => FhirExportJob::STATUS_EXPIRED,
                'expires_at' => $job->expires_at ?? now(),
            ]);
        }

        $this->record('fhir.export.expire', $job, $request, ['reason' => $reason]);
    }

    /**
     * Record an audit event for an export job.
     *
     * Audit sinks are best-effort by contract: a sink failure must not turn a
     * finished export or a cancel into a 500, so failures are logged loudly
     * instead of thrown.
     *
     * @param  array<string, mixed>  $metadata
     */
    public function record(
        string $action,
        FhirExportJob $job,
        ?Request $request = null,
        array $metadata = [],
        string $outcome = 'success',
    ): void {
        try {
            $this->audit->record(
                action: $action,
                request: $request,
                metadata: [
                    'source_id' => $job->source_id,
                    'export_owner_id' => $job->user_id,
                    'status' => $job->status,
                    ...$metadata,
                ],
                outcome: $outcome,
                resourceType: self::RESOURCE_TYPE,
                resourceId: (string) $job->id,
            );
        } catch (Throwable $e) {
            Log::error('FHIR export audit event could not be recorded', [
                'action' => $action,
                'job_id' => $job->id,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
