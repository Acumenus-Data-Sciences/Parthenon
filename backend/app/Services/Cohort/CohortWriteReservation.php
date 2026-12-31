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
    private const QUEUE_MINUTES = 15;

    // GenerateCohortJob::$timeout plus a grace period for worker shutdown.
    // This is a legacy admission rule, never a study-run deadline.
    private const WRITER_SECONDS = 7200 + 900;

    /** Called under the admission lock by both the dispatcher and the worker. */
    public static function queued(int $sourceId, int $cohortId): ?CohortGeneration
    {
        return CohortGeneration::query()->where('source_id', $sourceId)
            ->where('cohort_definition_id', $cohortId)
            ->where('status', ExecutionStatus::Queued)
            ->where('created_at', '>=', now()->subMinutes(self::QUEUE_MINUTES))
            ->orderByDesc('id')->lockForUpdate()->first();
    }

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

            // A queued job always re-enters this guard before writing. Once
            // outside the adoption window its old row cannot reserve a cohort.
            $writers = CohortGeneration::query()->whereIn('source_id', $sources)
                ->when($cohorts !== [], fn ($q) => $q->whereIn('cohort_definition_id', $cohorts))
                ->where(function ($q) use ($reserve) {
                    $q->whereIn('status', [ExecutionStatus::Pending, ExecutionStatus::Running]);
                    if ($reserve) {
                        $q->orWhere(fn ($queued) => $queued->where('status', ExecutionStatus::Queued)
                            ->where('created_at', '>=', now()->subMinutes(self::QUEUE_MINUTES)));
                    }
                })->orderBy('id')->get(['id', 'status', 'started_at', 'created_at', 'updated_at']);
            foreach ($writers as $writer) {
                if (! self::expireStandalone($writer)) {
                    throw new ConflictHttpException('A cohort writer is already queued or active.');
                }
            }

            return $admit();
        });
    }

    private static function expireStandalone(CohortGeneration $writer): bool
    {
        // Untimed legacy attempts have no freshness claim. A study link or
        // a live session still takes precedence, regardless of age.
        $since = $writer->started_at ?? $writer->created_at ?? $writer->updated_at;
        if ($writer->status === ExecutionStatus::Queued || $since?->gte(now()->subSeconds(self::WRITER_SECONDS))
            || StudyRunItem::where('cohort_generation_id', $writer->id)->exists()
            || ! DB::scalar('SELECT pg_try_advisory_xact_lock(hashtextextended(?, 0))', [self::writerKey($writer)])) {
            return false;
        }

        // A racing completion must not be overwritten. The transaction-level
        // lock also stops a suspended writer resuming before admission commits.
        return CohortGeneration::query()->whereKey($writer->id)->where('status', $writer->status)->update([
            'status' => ExecutionStatus::Failed, 'completed_at' => now(),
            'fail_message' => 'Standalone generation expired without a live writer.',
        ]) === 1;
    }

    private static function writerKey(CohortGeneration $generation): string
    {
        return 'parthenon:cohort-generation:'.$generation->id;
    }

    /**
     * An active maintenance command can outlast the queue timeout. Hold a
     * session lock on just its generation, without an app transaction or a
     * source row lock. PostgreSQL releases it when a dead worker disconnects.
     *
     * @template T
     *
     * @param  Closure(): T  $write
     * @return T
     */
    public static function whileWriting(CohortGeneration $generation, Closure $write): mixed
    {
        $db = $generation->getConnection();
        $key = [self::writerKey($generation)];
        if (! $db->scalar('SELECT pg_try_advisory_lock(hashtextextended(?, 0))', $key, false)) {
            throw new ConflictHttpException('Cohort writer is already active or being reconciled.');
        }
        try {
            // A suspended process may have expired between admission and SQL.
            if (! CohortGeneration::query()->useWritePdo()->whereKey($generation->id)->where('status', ExecutionStatus::Running)->exists()) {
                throw new ConflictHttpException('Cohort writer is no longer active.');
            }

            return $write();
        } finally {
            $db->scalar('SELECT pg_advisory_unlock(hashtextextended(?, 0))', $key, false);
        }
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

        return self::whileWriting($generation, function () use ($connection, $write, $cohort, $generation) {
            try {
                $count = DB::connection($connection)->transaction(fn () => $write($cohort->id));
            } catch (Throwable $error) {
                $generation->update([
                    'status' => ExecutionStatus::Failed, 'completed_at' => now(),
                    'fail_message' => 'Cohort membership replacement failed.',
                ]);
                throw $error;
            }
            // Failure to acknowledge a committed write leaves a running
            // attempt for reconciliation. Never overwrite an older result.
            $generation->update([
                'status' => ExecutionStatus::Completed, 'completed_at' => now(), 'person_count' => $count,
            ]);

            return [$cohort, $count];
        });
    }
}
