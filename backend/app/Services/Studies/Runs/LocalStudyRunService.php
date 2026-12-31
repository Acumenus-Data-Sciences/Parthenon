<?php

declare(strict_types=1);

namespace App\Services\Studies\Runs;

use App\Audit\AuditDispatcher;
use App\Context\SourceContext;
use App\Enums\ExecutionStatus;
use App\Enums\GateStage;
use App\Enums\GateStatus;
use App\Models\App\AnalysisExecution;
use App\Models\App\CohortGeneration;
use App\Models\App\Source;
use App\Models\App\Study;
use App\Models\App\StudyDesignVersion;
use App\Models\App\StudyRun;
use App\Models\User;
use App\Services\Studies\Gates\RunGateEvidence;
use App\Services\Studies\Gates\RunGateKey;
use App\Services\Studies\Gates\StudyRunGateService;
use App\Support\Hashing\DefinitionHasher;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Throwable;

/**
 * Internal synchronous checkpoints. There is deliberately no public start or
 * automatic retry. A durable dispatcher can later use the same reservations.
 */
final readonly class LocalStudyRunService
{
    public function __construct(
        private LocalStudyRunManifest $manifest,
        private LocalRunItems $items,
        private RunCohortEvidence $cohorts,
        private RunQualityEvidence $quality,
        private RunEstimationService $estimates,
        private StudyRunGateService $gates,
        private RunGateEvidence $proof,
        private DefinitionHasher $hash,
        private AuditDispatcher $audit,
    ) {}

    public function start(Study $study, StudyDesignVersion $version, Source $source, User $actor, string $idempotencyKey): StudyRun
    {
        if (trim($idempotencyKey) === '' || mb_strlen($idempotencyKey) > 128) {
            throw ValidationException::withMessages(['idempotency_key' => 'Supply a nonempty key of up to 128 characters.']);
        }

        return DB::transaction(function () use ($study, $version, $source, $actor, $idempotencyKey) {
            $actor = User::findOrFail($actor->id);
            $study = $this->authorizedStudy($study->id, $actor);
            $version = StudyDesignVersion::query()->sharedLock()->findOrFail($version->id);
            $manifest = $this->manifest->build($study, $version, $this->manifest->source($source->id, $actor));
            $digest = $this->hash->hashExpression($manifest);
            $existing = $study->runs()->where('actor_id', $actor->id)->where('idempotency_key', $idempotencyKey)->first();
            if ($existing) {
                $this->proof->assertTenant($existing);
                if ($existing->input_digest !== $digest) {
                    throw new ConflictHttpException('The idempotency key already belongs to different run inputs.');
                }

                return $existing;
            }

            $run = $study->runs()->create([
                'study_design_session_id' => $version->session_id, 'study_design_version_id' => $version->id,
                'actor_id' => $actor->id, 'idempotency_key' => $idempotencyKey, 'input_digest' => $digest,
                'execution_contract_sha256' => $manifest['execution_contract_sha256'], 'manifest_json' => $manifest,
                'revision' => 1, 'stage' => GateStage::Design->value, 'state' => 'awaiting_review', 'started_at' => now(),
            ]);
            $this->gates->evaluate($run, new RunGateKey(GateStage::Design), $run->revision);

            return $run->refresh();
        });
    }

    private function authorizedStudy(int $id, User $actor): Study
    {
        if (! config('studies.gating_enabled')) {
            throw new ConflictHttpException('Study run execution requires gating.');
        }
        abort_unless($actor->can('studies.execute'), 403);

        return Study::query()->accessibleBy($actor->id)->lockForUpdate()->findOrFail($id);
    }

    /** Advance one checkpoint. A stale delivery cannot claim or dispatch a second execution. */
    public function advance(StudyRun $run, int $expectedRevision): StudyRun
    {
        $run = DB::transaction(function () use ($run, $expectedRevision) {
            $run = StudyRun::query()->lockForUpdate()->findOrFail($run->id);
            $this->proof->assertTenant($run);
            if ($run->finished_at !== null || $run->revision !== $expectedRevision
                || ! in_array($run->state, ['awaiting_review', 'running', 'halted'], true)
                || ($run->manifest_json['local_version'] ?? null) !== 1) {
                throw new ConflictHttpException('This run is busy, stale or closed.');
            }
            $this->authorizedStudy($run->study_id, $run->actor()->firstOrFail());
            $this->manifest->verify($run);
            $next = match (GateStage::from($run->stage)) {
                GateStage::Design => GateStage::Phenotype,
                GateStage::Phenotype => GateStage::CohortDiagnostics,
                GateStage::CohortDiagnostics => GateStage::DataQuality,
                GateStage::DataQuality => GateStage::StudyDiagnostics,
                GateStage::StudyDiagnostics => GateStage::EstimationCalibration,
                default => throw new ConflictHttpException('No further local computation at this stage.'),
            };
            $this->prerequisites($run, $next);
            $run->update([
                'stage' => $next->value, 'revision' => $run->revision + 1,
                'state' => $next === GateStage::Phenotype ? 'awaiting_review' : 'executing',
            ]);
            match ($next) {
                GateStage::Phenotype => $this->gates->evaluate($run, new RunGateKey($next), $run->revision),
                GateStage::CohortDiagnostics => $this->cohorts->reserve($run),
                GateStage::DataQuality => $this->quality->reserve($run),
                GateStage::StudyDiagnostics => $this->estimates->reserve($run),
                GateStage::EstimationCalibration => null,
            };

            return $run->refresh();
        });

        if ($run->state !== 'executing') {
            return $run;
        }

        $stage = GateStage::from($run->stage);
        try {
            $results = $this->compute($run, $stage);

            return DB::transaction(function () use ($run, $stage, $results) {
                $run = $this->items->assertExecuting($run);
                $this->manifest->verify($run);
                $run->update(['state' => 'running']);
                $this->prerequisites($run, $stage);
                $keys = match ($stage) {
                    GateStage::CohortDiagnostics => $this->cohorts->keys($run),
                    GateStage::DataQuality => ['default'],
                    GateStage::StudyDiagnostics => $this->estimates->keys($run),
                    GateStage::EstimationCalibration => $this->estimates->calibrate($run),
                    default => throw new RunEvidenceMismatch('Unexpected computation stage.'),
                };
                match ($stage) {
                    GateStage::CohortDiagnostics => $this->cohorts->verify($run, $results),
                    GateStage::DataQuality => $this->quality->verify($run, complete: true),
                    GateStage::StudyDiagnostics => $this->estimates->complete($run, $results),
                    default => null,
                };

                return $this->decisions($run, $stage, $keys);
            });
        } catch (Throwable $error) {
            $this->fail($run, $error);
            throw $error;
        }
    }

    private function prerequisites(StudyRun $run, GateStage $next): void
    {
        $this->gates->assertMayRun($run, new RunGateKey(GateStage::Design));
        if ($next === GateStage::Phenotype) {
            return;
        }
        $this->gates->assertMayRun($run, new RunGateKey(GateStage::Phenotype));
        if ($next === GateStage::CohortDiagnostics) {
            return;
        }
        $this->cohorts->verify($run);
        foreach ($this->cohorts->keys($run) as $key) {
            $this->gates->assertMayRun($run, new RunGateKey(GateStage::CohortDiagnostics, $key));
        }
        if ($next === GateStage::DataQuality) {
            return;
        }
        $this->quality->verify($run);
        $this->gates->assertMayRun($run, new RunGateKey(GateStage::DataQuality));
        if ($next === GateStage::EstimationCalibration) {
            $this->gates->assertMayRun($run, new RunGateKey(GateStage::StudyDiagnostics));
        }
    }

    /** @return array<string, array<string, mixed>> */
    private function compute(StudyRun $run, GateStage $stage): array
    {
        if ($stage === GateStage::EstimationCalibration) {
            return [];
        }
        if ($stage === GateStage::StudyDiagnostics) {
            return $this->estimates->execute($run);
        }

        $source = $this->manifest->verify($run);
        $previous = app(SourceContext::class);
        try {
            if ($source->db_host) {
                $source->source_connection = SourceContext::forSource($source)->cdmConnection();
            }
            if ($stage === GateStage::CohortDiagnostics) {
                return $this->cohorts->execute($run, $source);
            }
            $this->quality->execute($run, $source);

            return [];
        } finally {
            if ($source->db_host) {
                if ($previous->source) {
                    SourceContext::forSource($previous->source);
                } else {
                    app()->instance(SourceContext::class, $previous);
                    foreach (['ctx_cdm', 'ctx_results', 'ctx_vocab'] as $name) {
                        DB::purge($name);
                        config(["database.connections.$name" => null]);
                    }
                }
            }
        }
    }

    /** @param list<string> $keys */
    private function decisions(StudyRun $run, GateStage $stage, array $keys): StudyRun
    {
        $passed = true;
        foreach ($keys as $key) {
            $gate = $this->gates->evaluate($run, new RunGateKey($stage, $key), $run->revision);
            $run->refresh();
            $passed = $passed && $gate->status === GateStatus::Passed;
        }
        if (in_array($stage, [GateStage::StudyDiagnostics, GateStage::EstimationCalibration], true)) {
            $summary = $this->gates->evaluate($run, new RunGateKey($stage), $run->revision);
            $run->refresh();
            if ($summary->status === GateStatus::Failed) {
                $this->seal($run, 'halted');
            } elseif ($stage === GateStage::EstimationCalibration) {
                // S7 needs its own manuscript and package evidence before review.
                $run->update(['stage' => GateStage::Publication->value, 'state' => 'awaiting_review', 'revision' => $run->revision + 1]);
            }
        } elseif (! $passed) {
            // Only complete S3/S4 scientific failures may receive a new decision.
            $run->update(['state' => 'halted']);
        }

        return $run->refresh();
    }

    private function fail(StudyRun $attempt, Throwable $error): void
    {
        DB::transaction(function () use ($attempt, $error) {
            $run = StudyRun::query()->lockForUpdate()->findOrFail($attempt->id);
            if ($run->state !== 'executing' || $run->revision !== $attempt->revision || $run->finished_at !== null) {
                return; // A stale delivery cannot change the new decision or a cancellation.
            }
            $items = $run->items()->where('stage', $run->stage)->where('state', 'running');
            $failure = ['status' => ExecutionStatus::Failed, 'completed_at' => now(), 'fail_message' => 'Study run evidence incomplete.'];
            CohortGeneration::whereIn('id', (clone $items)->pluck('cohort_generation_id')->filter())
                ->where('status', ExecutionStatus::Pending)->update($failure);
            AnalysisExecution::whereIn('id', (clone $items)->pluck('analysis_execution_id')->filter())
                ->whereIn('status', [ExecutionStatus::Pending, ExecutionStatus::Running])->update($failure);
            $items->update(['state' => 'failed', 'finished_at' => now(), 'revision' => DB::raw('revision + 1')]);
            // An indeterminate writer or transport must be reconciled before release.
            $this->seal($run, $error instanceof RunEvidenceMismatch ? 'failed' : 'interrupted');
        });
    }

    private function seal(StudyRun $run, string $state): void
    {
        $run->update([
            'state' => $state, 'finished_at' => now(), 'revision' => $run->revision + 1,
            'evidence_snapshot_json' => [
                'state' => $state, 'stage' => $run->stage, 'input_digest' => $run->input_digest,
                'items' => $run->items()->orderBy('id')->get([
                    'id', 'stage', 'item_key', 'state', 'input_digest', 'result_digest', 'cohort_generation_id',
                    'dqd_run_id', 'analysis_execution_id',
                ])->toArray(),
                'gate_ids' => $run->gates()->orderBy('id')->pluck('id')->all(),
                'result_ids' => $run->results()->orderBy('id')->pluck('id')->all(),
            ],
        ]);
        $this->audit->recordInTransaction($run->getConnection(), 'study.run.'.$state, $run->actor_id,
            $run->manifest_json['tenant_id'], [
                'study_id' => $run->study_id, 'run_id' => $run->id, 'stage' => $run->stage, 'revision' => $run->revision,
            ]);
    }
}
