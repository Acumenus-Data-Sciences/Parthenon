<?php

declare(strict_types=1);

namespace App\Services\Cohort;

use App\Enums\ExecutionStatus;
use App\Enums\GateStage;
use App\Models\App\CohortGeneration;
use App\Models\App\Source;
use App\Models\App\StudyRunItem;
use Closure;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Serialize writer admission on the source row. A committed S3 item holds the
 * reservation across checkpoints until the last S5 consumer has finished.
 * The short lock is never held while a study worker computes.
 */
final class CohortWriteReservation
{
    /**
     * @template T
     *
     * @param  list<int>  $cohorts  Empty for maintenance of a whole source.
     * @param  Closure(): T  $admit
     * @return T
     */
    public static function guard(?int $sourceId, array $cohorts, Closure $admit, bool $reserve = false): mixed
    {
        return DB::transaction(function () use ($sourceId, $cohorts, $admit, $reserve) {
            // A schema-only maintenance command cannot prove which registered
            // source aliases the schema. Lock in a consistent order.
            $sources = Source::query()->when($sourceId !== null, fn ($q) => $q->whereKey($sourceId))
                ->orderBy('id')->lockForUpdate()->pluck('id');
            if ($sourceId !== null && $sources->isEmpty()) {
                throw new ConflictHttpException('Cohort source is no longer available.');
            }

            $held = StudyRunItem::query()->whereIn('source_id', $sources)
                ->where('stage', GateStage::CohortDiagnostics->value)
                ->when($cohorts !== [], fn ($q) => $q->whereIn('expected_input_json->cohort_definition_id', $cohorts))
                ->whereHas('run', fn ($q) => $q->whereIn('stage', [
                    GateStage::CohortDiagnostics->value, GateStage::DataQuality->value, GateStage::StudyDiagnostics->value,
                ])->where(fn ($run) => $run->whereNull('finished_at')->orWhere('state', 'interrupted')
                    // A cancellation fence is not evidence that the writer stopped.
                    ->orWhereHas('items', fn ($items) => $items->where('state', 'running'))))
                ->exists();
            if ($held) {
                throw new ConflictHttpException('Cohort membership is reserved by a study run.');
            }

            if ($reserve && CohortGeneration::query()->whereIn('source_id', $sources)
                ->whereIn('cohort_definition_id', $cohorts)
                ->whereIn('status', [ExecutionStatus::Pending, ExecutionStatus::Queued, ExecutionStatus::Running])->exists()) {
                throw new ConflictHttpException('A cohort writer is already queued or active.');
            }

            return $admit();
        });
    }
}
