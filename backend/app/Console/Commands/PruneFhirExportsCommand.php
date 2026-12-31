<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\App\FhirExportJob;
use App\Services\Fhir\Export\FhirExportLifecycle;
use Illuminate\Console\Command;

/**
 * Deletes the NDJSON files of bulk FHIR exports whose retention window has
 * ended and marks those jobs expired. The job rows are kept as the record of
 * what was exported and when.
 */
class PruneFhirExportsCommand extends Command
{
    protected $signature = 'fhir:prune-exports {--dry-run : List what would be expired without deleting anything}';

    protected $description = 'Delete files of bulk FHIR exports past their retention window and mark them expired.';

    public function handle(FhirExportLifecycle $lifecycle): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $legacyCutoff = now()->subDays($lifecycle->retentionDays());

        $query = FhirExportJob::query()
            ->where('status', FhirExportJob::STATUS_COMPLETED)
            ->where(function ($q) use ($legacyCutoff) {
                $q->where('expires_at', '<=', now())
                    // Exports completed before expires_at existed.
                    ->orWhere(function ($legacy) use ($legacyCutoff) {
                        $legacy->whereNull('expires_at')->where('finished_at', '<=', $legacyCutoff);
                    });
            });

        $expired = 0;
        $query->orderBy('id')->chunkById(100, function ($jobs) use ($lifecycle, $dryRun, &$expired) {
            foreach ($jobs as $job) {
                $expired++;
                if ($dryRun) {
                    $this->line("would expire {$job->id}");

                    continue;
                }

                $lifecycle->expire($job, 'retention');
            }
        });

        $this->info(($dryRun ? 'Would expire ' : 'Expired ')."{$expired} FHIR export(s).");

        return self::SUCCESS;
    }
}
