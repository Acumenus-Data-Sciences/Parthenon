<?php

declare(strict_types=1);

namespace App\Services\Cohort;

use App\Enums\ExecutionStatus;
use App\Enums\GateStage;
use App\Models\App\CohortDefinition;
use App\Models\App\CohortGeneration;
use App\Models\App\Source;
use App\Models\App\StudyRunItem;
use Closure;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Throwable;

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
            // source aliases the schema. Lock in a consistent order. Admission
            // must exclude other guards, but allow unrelated FK key-share locks.
            $sources = Source::query()->when($sourceId !== null, fn ($q) => $q->whereKey($sourceId))
                ->orderBy('id')->lock('for no key update')->pluck('id');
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

            // A normal worker may consume its own queued row. A new run or
            // maintenance command may never preempt it.
            $busy = [ExecutionStatus::Pending, ExecutionStatus::Running];
            if ($reserve) {
                $busy[] = ExecutionStatus::Queued;
            }
            if (CohortGeneration::query()->whereIn('source_id', $sources)
                ->when($cohorts !== [], fn ($q) => $q->whereIn('cohort_definition_id', $cohorts))
                ->whereIn('status', $busy)->exists()) {
                throw new ConflictHttpException('A cohort writer is already queued or active.');
            }

            return $admit();
        });
    }

    /**
     * Commit one maintenance reservation before touching the source. The
     * running generation fences a new run without holding a source row lock
     * or an app transaction across the membership SQL or later cohorts.
     *
     * @param  Closure(): CohortDefinition  $resolve
     * @param  Closure(int): int  $write
     * @return array{CohortDefinition, int}
     */
    public static function replaceMembership(int $sourceId, string $connection, Closure $resolve, Closure $write): array
    {
        [$cohort, $generation] = DB::transaction(function () use ($sourceId, $resolve) {
            $cohort = $resolve();
            $generation = self::guard($sourceId, [$cohort->id], fn () => $cohort->generations()->create([
                'source_id' => $sourceId, 'status' => ExecutionStatus::Running, 'started_at' => now(),
            ]), reserve: true);

            return [$cohort, $generation];
        });

        try {
            $count = DB::connection($connection)->transaction(fn () => $write($cohort->id));
        } catch (Throwable $error) {
            $generation->update([
                'status' => ExecutionStatus::Failed, 'completed_at' => now(),
                'fail_message' => 'Cohort membership replacement failed.',
            ]);
            throw $error;
        }
        // Failure to acknowledge a committed write leaves the running fence
        // in place for reconciliation. Never overwrite an older generation.
        $generation->update([
            'status' => ExecutionStatus::Completed, 'completed_at' => now(), 'person_count' => $count,
        ]);

        return [$cohort, $count];
    }
}
