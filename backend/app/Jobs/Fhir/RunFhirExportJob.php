<?php

declare(strict_types=1);

namespace App\Jobs\Fhir;

use App\Context\SourceContext;
use App\Models\App\FhirExportJob;
use App\Models\App\Source;
use App\Services\Fhir\Export\FhirExportLifecycle;
use App\Services\Fhir\Export\OmopToFhirService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class RunFhirExportJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 3600;

    public int $tries = 1;

    public function __construct(
        private readonly string $exportJobId,
    ) {}

    public function handle(OmopToFhirService $service, FhirExportLifecycle $lifecycle): void
    {
        $job = FhirExportJob::findOrFail($this->exportJobId);

        // Cancelled while still queued: never touch the CDM.
        if ($job->status !== FhirExportJob::STATUS_PENDING) {
            return;
        }

        $source = Source::with('daimons')->findOrFail($job->source_id);

        SourceContext::forSource($source);

        $job->update(['status' => FhirExportJob::STATUS_PROCESSING, 'started_at' => now()]);

        try {
            $files = [];
            $resourceTypes = $job->resource_types ?? [];

            foreach ($resourceTypes as $type) {
                if ($this->wasCancelled()) {
                    $this->abandon($job, $lifecycle);

                    return;
                }

                if ($job->patient_ids) {
                    // Process per patient
                    $resources = [];
                    foreach ($job->patient_ids as $patientId) {
                        $forPatient = $this->collectResources($service, $type, ['patient' => $patientId]);
                        if ($forPatient === null) {
                            $resources = null;
                            break;
                        }
                        $resources = [...$resources, ...$forPatient];
                    }
                } else {
                    $resources = $this->collectResources($service, $type);
                }

                // collectResources returns null when a cancel arrived mid-type.
                if ($resources === null) {
                    $this->abandon($job, $lifecycle);

                    return;
                }

                if (empty($resources)) {
                    continue;
                }

                // Write NDJSON file
                $filename = "fhir-exports/{$job->id}/{$type}.ndjson";
                $ndjson = '';
                foreach ($resources as $resource) {
                    $ndjson .= json_encode($resource, JSON_UNESCAPED_SLASHES)."\n";
                }

                Storage::disk('local')->put($filename, $ndjson);

                $files[] = [
                    'resource_type' => $type,
                    'url' => $filename,
                    'count' => count($resources),
                ];
            }

            // A cancel that lands after the last batch still wins: the caller
            // asked for no export, so nothing is left on disk.
            if ($this->wasCancelled()) {
                $this->abandon($job, $lifecycle);

                return;
            }

            $finishedAt = now();
            $job->update([
                'status' => FhirExportJob::STATUS_COMPLETED,
                'files' => $files,
                'finished_at' => $finishedAt,
                'expires_at' => $lifecycle->expiryFrom($finishedAt),
            ]);

            $lifecycle->record('fhir.export.complete', $job, null, [
                'file_count' => count($files),
                'resource_count' => array_sum(array_column($files, 'count')),
                'expires_at' => $job->expires_at?->toIso8601String(),
            ]);

            Log::info('FHIR export completed', [
                'job_id' => $job->id,
                'files' => count($files),
            ]);
        } catch (\Throwable $e) {
            // A failed run must not leave partial PHI files behind.
            $lifecycle->purgeFiles($job);

            $job->update([
                'status' => FhirExportJob::STATUS_FAILED,
                'error_message' => $e->getMessage(),
                'finished_at' => now(),
            ]);

            Log::error('FHIR export failed', [
                'job_id' => $job->id,
                'error' => $e->getMessage(),
            ]);

            throw $e;
        }
    }

    private function wasCancelled(): bool
    {
        return FhirExportJob::query()
            ->whereKey($this->exportJobId)
            ->value('status') === FhirExportJob::STATUS_CANCELLED;
    }

    private function abandon(FhirExportJob $job, FhirExportLifecycle $lifecycle): void
    {
        $lifecycle->purgeFiles($job);
        $job->refresh();

        if ($job->finished_at === null) {
            $job->update(['finished_at' => now()]);
        }

        Log::info('FHIR export stopped after cancellation', ['job_id' => $job->id]);
    }

    /**
     * Page through one resource type. Returns null if the export was
     * cancelled between pages, so the caller can stop without writing.
     *
     * @param  array<string, mixed>  $params
     * @return list<array<string, mixed>>|null
     */
    private function collectResources(OmopToFhirService $service, string $type, array $params = []): ?array
    {
        $resources = [];
        $offset = 0;
        $pageSize = 100;

        do {
            $result = $service->search($type, [
                ...$params,
                '_count' => $pageSize,
                '_offset' => $offset,
            ]);

            $page = $result['resources'];
            $resources = [...$resources, ...$page];
            $offset += count($page);
            $total = (int) $result['total'];
            $more = $page !== [] && $offset < $total;

            if ($more && $this->wasCancelled()) {
                return null;
            }
        } while ($more);

        return $resources;
    }
}
