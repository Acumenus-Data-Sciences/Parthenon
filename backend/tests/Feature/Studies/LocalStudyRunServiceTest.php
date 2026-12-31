<?php

declare(strict_types=1);

use App\Enums\GateStage;
use App\Enums\GateStatus;
use App\Exceptions\GateBlockedException;
use App\Models\App\CohortDefinition;
use App\Models\App\ConceptSet;
use App\Models\App\DqdResult;
use App\Models\App\SourceRelease;
use App\Services\Dqd\Checks\Plausibility\AgeRangeCheck;
use App\Services\Dqd\DqdCheckRegistry;
use App\Services\Dqd\DqdEngineService;
use App\Services\Studies\Gates\RunGateKey;
use App\Services\Studies\Runs\RunEvidenceMismatch;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\LocalStudyRunFixture;

uses(DatabaseTransactions::class);

it('executes the complete locked family on the reserved local rows and stops before publication', function () {
    $f = new LocalStudyRunFixture($this, multiple: true);
    $run = $f->through(GateStage::Publication);
    expect($run->stage)->toBe(GateStage::Publication->value)
        ->and($run->state)->toBe('awaiting_review')
        ->and($run->gates()->where('stage', GateStage::Publication)->count())->toBe(0)
        ->and($f->requests)->toHaveCount(2)
        ->and($run->items()->whereNotNull('cohort_generation_id')->count())->toBe(6)
        ->and($run->items()->whereNotNull('dqd_run_id')->count())->toBe(1)
        ->and($run->items()->whereNotNull('analysis_execution_id')->count())->toBe(2)
        ->and($run->results()->where('result_type', 'diagnostic')->count())->toBe(2);

    foreach ([GateStage::StudyDiagnostics, GateStage::EstimationCalibration] as $stage) {
        $summary = $f->gates->find($run, new RunGateKey($stage));
        expect($summary->status)->toBe(GateStatus::Passed)
            ->and($summary->evidence_json['contrast_gate_ids'])->toHaveCount(2);
    }
    $results = $run->results()->where('result_type', 'effect_estimate')->get()
        ->keyBy(fn ($r) => "$r->contrast_key:$r->outcome_key");
    expect($results)->toHaveCount(4)
        ->and($results->where('is_primary', true))->toHaveCount(1)
        ->and($results['trial:endpoint']->is_primary)->toBeTrue()
        ->and($results['trial:endpoint']->summary_data['calibrated_p'])->toBe(.001)
        ->and($results['trial:endpoint']->summary_data)->not->toHaveKey('calibrated_adjusted_p')
        ->and($results['trial:safety']->summary_data['calibrated_adjusted_p'])->toBe(.03)
        ->and($results['other:endpoint']->summary_data['calibrated_adjusted_p'])->toBe(.045);
    foreach ($results as $result) {
        expect($result->is_publishable)->toBeFalse()
            ->and($result->reviewed_at)->toBeNull()
            ->and($result->analysis_execution_id)->toBe($result->runItem->analysis_execution_id)
            ->and($result->analysisExecution->result_json['blinded'])->toBeTrue()
            ->and(json_encode($result->analysisExecution->result_json))->not->toContain('calibrated_hr');
    }
});

it('keeps idempotency separate from approval reuse and generates new evidence on a second identical run', function () {
    $f = new LocalStudyRunFixture($this);
    $a = $f->through(GateStage::Publication);
    expect($f->start($a->idempotency_key)->id)->toBe($a->id);
    $b = $f->through(GateStage::Publication);
    expect($b->id)->not->toBe($a->id)
        ->and($b->input_digest)->toBe($a->input_digest)
        ->and($b->gates()->where('decision', 'carry_forward')->count())->toBe(2)
        ->and($f->requests)->toHaveCount(2)
        ->and($f->requests[0]['study_run']['execution_ref'])->not->toBe($f->requests[1]['study_run']['execution_ref']);
    foreach (['id', 'cohort_generation_id', 'dqd_run_id', 'analysis_execution_id'] as $field) {
        $first = $a->items()->whereNotNull($field)->pluck($field);
        $second = $b->items()->whereNotNull($field)->pluck($field);
        expect($first)->not->toBeEmpty()
            ->and($second)->toHaveCount($first->count())
            ->and($second->intersect($first))->toBeEmpty();
    }
    expect($b->results()->pluck('id')->intersect($a->results()->pluck('id')))->toBeEmpty()
        ->and($b->gates()->pluck('id')->intersect($a->gates()->pluck('id')))->toBeEmpty();
});

it('checks execute permission, source visibility, idempotency conflicts, gating and revision before dispatch', function () {
    $f = new LocalStudyRunFixture($this);
    $run = $f->start('request');
    expect(fn () => $f->next($run))->toThrow(GateBlockedException::class)
        ->and(fn () => $f->runs->advance($run, $run->revision - 1))->toThrow(ConflictHttpException::class)
        ->and($run->items()->count())->toBe(0);
    SourceRelease::factory()->create(['source_id' => $f->source->id]);
    expect(fn () => $f->start('request'))->toThrow(ConflictHttpException::class);
    $f->source->update(['restricted_to_roles' => ['not_a_member']]);
    expect(fn () => $f->start())->toThrow(ModelNotFoundException::class);
    $f->design->creator->revokePermissionTo('studies.execute');
    expect(fn () => $f->start())->toThrow(HttpException::class);
    config(['studies.gating_enabled' => false]);
    expect(fn () => $f->start())->toThrow(ConflictHttpException::class)
        ->and($f->requests)->toBeEmpty();
});

it('rechecks live inputs before dispatch and never uses stale completed work', function (string $mutation) {
    $f = new LocalStudyRunFixture($this);
    $run = $f->through(GateStage::DataQuality);
    $generation = $run->items()->whereNotNull('cohort_generation_id')->first()->cohortGeneration;
    $quality = DqdResult::where('run_id', $run->items()->whereNotNull('dqd_run_id')->sole()->dqd_run_id)->sole();
    $error = RunEvidenceMismatch::class;
    switch ($mutation) {
        case 'design':
            $f->design->link->analysis->update(['design_json' => []]);
            $error = ValidationException::class;
            break;
        case 'release':
            SourceRelease::factory()->create(['source_id' => $f->source->id]);
            break;
        case 'vocabulary':
            $quality->release->update(['vocabulary_version' => 'different']);
            break;
        case 'control':
            $control = $f->design->link->analysis->design_json['negativeControlOutcomes'][0];
            CohortDefinition::findOrFail($control)->update(['expression_json' => $generation->cohortDefinition->expression_json]);
            break;
        case 'library-expression':
        case 'library-item':
        case 'library-link':
            $pinned = $run->manifest_json['concept_sets'][0];
            $set = ConceptSet::findOrFail($pinned['concept_set_id']);
            match ($mutation) {
                'library-expression' => $set->update(['expression_json' => ['items' => []]]),
                'library-item' => $set->items()->sole()->update(['concept_id' => 42]),
                'library-link' => $f->design->study->cohorts()->where('role', 'target')->update(['concept_set_ids' => []]),
            };
            break;
        case 'generation':
            $generation->update(['compiled_sql' => 'changed']);
            break;
        case 'missing':
            $quality->delete();
            break;
        case 'duplicate':
            $quality->replicate()->save();
            break;
        case 'wrong-release':
            $quality->update(['release_id' => null]);
            break;
        case 'error':
            $quality->update(['details' => ['error' => 'synthetic']]);
            break;
        case 'stale':
            $quality->created_at = $run->started_at->subDay();
            $quality->save();
            break;
    }
    expect(fn () => $f->next($run))->toThrow($error)
        ->and($run->items()->whereNotNull('analysis_execution_id')->count())->toBe(0)
        ->and($f->requests)->toBeEmpty();
})->with(['design', 'release', 'vocabulary', 'control', 'library-expression', 'library-item', 'library-link', 'generation', 'missing', 'duplicate', 'wrong-release', 'error', 'stale']);

it('blocks S3 if the diagnostics service could not recompute entry attrition', function () {
    $f = new LocalStudyRunFixture($this);
    DB::connection()->beforeExecuting(function (string $sql) {
        if (str_contains($sql, ') qualifying_entry_events')) {
            throw new RuntimeException('Synthetic attrition computation failed.');
        }
    });
    expect(fn () => $f->through(GateStage::CohortDiagnostics))->toThrow(RunEvidenceMismatch::class, 'cohort diagnostics')
        ->and($f->design->study->runs()->sole()->gates()->where('stage', GateStage::CohortDiagnostics)->count())->toBe(0);
});

it('halts on a completed empty cohort or severe finding and resumes after an authorized override only', function (GateStage $stage) {
    $f = new LocalStudyRunFixture($this);
    if ($stage === GateStage::DataQuality) {
        DB::table('pg_temp.person')->where('person_id', 1)->update(['year_of_birth' => 2200]);
    } else {
        DB::table('pg_temp.condition_occurrence')->where('condition_concept_id', 1)->update(['condition_concept_id' => 99]);
    }
    $run = $f->through($stage);
    $failed = $run->gates()->where('status', 'failed')->sole();
    expect($run->state)->toBe('halted')
        ->and($run->finished_at)->toBeNull()
        ->and($failed->stage)->toBe($stage)
        ->and(fn () => $f->next($run))->toThrow(GateBlockedException::class);
    $f->gates->override($run, $failed->id, $f->design->statistician, $run->revision, (string) Str::uuid(), 'Synthetic review only.');
    expect($f->next($run)->stage)->toBe($stage === GateStage::DataQuality ? GateStage::StudyDiagnostics->value : GateStage::DataQuality->value);
})->with([GateStage::CohortDiagnostics, GateStage::DataQuality]);

it('rejects an uncomputable check plan before reservation', function () {
    $f = new LocalStudyRunFixture($this);
    app(DqdCheckRegistry::class)->register(new class extends AgeRangeCheck
    {
        public function sqlTotal(string $cdmSchema, string $vocabSchema): string
        {
            throw new RuntimeException('Synthetic DQD outage');
        }
    });
    // The SQL plan itself must be computable before any reservation.
    expect(fn () => $f->start())->toThrow(RuntimeException::class, 'Synthetic DQD outage')
        ->and($f->design->study->runs()->count())->toBe(0);
});

it('requires a recorded reason before admitting an empty optional stratum', function (string $reason) {
    $f = new LocalStudyRunFixture($this, stratumReason: $reason);
    if (trim($reason) === '') {
        expect(fn () => $f->through(GateStage::CohortDiagnostics))->toThrow(RunEvidenceMismatch::class, 'empty optional stratum')
            ->and($f->design->study->runs()->sole()->gates()->where('stage', GateStage::CohortDiagnostics)->count())->toBe(0);

        return;
    }

    $run = $f->through(GateStage::CohortDiagnostics);
    $gate = $run->gates()->where('metrics_json->role', 'optional_stratum')->sole();
    expect($gate->status)->toBe(GateStatus::Passed)
        ->and($gate->metrics_json['distinct_persons'])->toBe(0)
        ->and($gate->metrics_json['empty_reason'])->toBe($reason)
        ->and($f->next($run)->stage)->toBe(GateStage::DataQuality->value);
})->with(['   ', 'The synthetic fixture intentionally omits this subgroup.']);

it('distinguishes an errored DQD job from an overridable severe finding', function () {
    $f = new LocalStudyRunFixture($this);
    $run = $f->through(GateStage::CohortDiagnostics);
    $query = (new AgeRangeCheck)->sqlTotal('pg_temp', 'pg_temp');
    DB::connection()->beforeExecuting(function (string $sql) use ($query) {
        if ($sql === $query) {
            throw new RuntimeException('Synthetic DQD outage');
        }
    });
    expect(fn () => $f->next($run))->toThrow(RunEvidenceMismatch::class)
        ->and($run->refresh()->state)->toBe('failed')
        ->and($run->evidence_snapshot_json['stage'])->toBe(GateStage::DataQuality->value)
        ->and($run->gates()->where('stage', GateStage::DataQuality)->exists())->toBeFalse()
        ->and($f->requests)->toBeEmpty();
});

it('does not infer a zero violation count from missing DQD measurements', function (string $query) {
    $f = new LocalStudyRunFixture($this);
    app(DqdCheckRegistry::class)->register(new class($query) extends AgeRangeCheck
    {
        public function __construct(private string $query) {}

        public function sqlViolated(string $cdmSchema, string $vocabSchema): string
        {
            return $this->query;
        }
    });
    $run = $f->through(GateStage::CohortDiagnostics);
    expect(fn () => $f->next($run))->toThrow(RunEvidenceMismatch::class)
        ->and($run->refresh()->state)->toBe('failed')
        ->and($run->gates()->where('stage', GateStage::DataQuality)->exists())->toBeFalse();
})->with(['SELECT NULL AS count', 'SELECT 0 AS count WHERE FALSE', 'SELECT 0 AS count UNION ALL SELECT 1 AS count']);

it('refuses a reserved DQD check without an explicit connection before querying a default', function (?string $connection) {
    $f = new LocalStudyRunFixture($this);
    $f->source->source_connection = $connection;
    $id = (string) Str::uuid();
    expect(fn () => app(DqdEngineService::class)->runAll(
        $f->source, $id, $f->design->sources[0]['source_release_id']
    ))->toThrow(RuntimeException::class, 'explicit source connection')
        ->and(DqdResult::where('run_id', $id)->exists())->toBeFalse();
})->with([null, '', '  ']);
