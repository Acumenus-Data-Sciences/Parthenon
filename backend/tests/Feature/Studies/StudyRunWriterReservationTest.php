<?php

declare(strict_types=1);

use App\Enums\ExecutionStatus;
use App\Enums\GateStage;
use App\Models\App\CohortDefinition;
use App\Models\App\CohortGeneration;
use App\Models\App\StudyRun;
use App\Services\Cohort\CohortGenerationService;
use App\Services\Cohort\CohortWriteReservation;
use App\Services\Studies\Runs\RunEvidenceMismatch;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Tests\Support\LocalStudyRunFixture;

uses(DatabaseTransactions::class);

it('excludes overlapping study, standalone and maintenance writers through consumption', function () {
    $f = new LocalStudyRunFixture($this);
    $first = $f->through(GateStage::DataQuality);
    $second = $f->through(GateStage::Phenotype);
    $cohort = CohortDefinition::findOrFail($f->design->cohorts['target']);
    $source = $f->source->id;
    $generator = app(CohortGenerationService::class);
    $attempt = fn () => $generator->generate($cohort, $f->source);
    expect(fn () => $f->next($second))->toThrow(ConflictHttpException::class)
        ->and($second->items()->count())->toBe(0)
        ->and($attempt)->toThrow(ConflictHttpException::class)
        ->and(fn () => CohortWriteReservation::guard($source, [], fn () => true))->toThrow(ConflictHttpException::class)
        ->and(fn () => CohortWriteReservation::guard(null, [$cohort->id], fn () => true))->toThrow(ConflictHttpException::class)
        ->and(CohortWriteReservation::guard($source, [$cohort->id + 5000], fn () => true))->toBeTrue();

    Permission::findOrCreate('cohorts.generate', 'web');
    $this->actingAs($f->design->creator->givePermissionTo('cohorts.generate'));
    Queue::fake();
    $this->postJson("/api/v1/cohort-definitions/{$cohort->id}/generate", ['source_id' => $source])->assertConflict();
    Queue::assertNothingPushed();

    $f->change = function ($result) use ($attempt) {
        expect($attempt)->toThrow(ConflictHttpException::class);

        return $result;
    };
    $first = $f->next($f->next($first));
    expect($first->stage)->toBe('publication');
    $prior = $first->items()->where('item_key', 'cohort:'.$cohort->id)->sole()->cohortGeneration;
    $later = $attempt();
    expect($later->status)->toBe(ExecutionStatus::Completed)
        ->and($later->id)->not->toBe($prior->id)
        ->and($prior->refresh()->compiled_sql)->not->toBeNull()
        ->and($f->next($second)->stage)->toBe('cohort_diagnostics');
});

it('will not steal a generation from a normal queued or active writer', function (ExecutionStatus $status) {
    $f = new LocalStudyRunFixture($this);
    $run = $f->through(GateStage::Phenotype);
    $gate = $run->gates()->where('stage', GateStage::Phenotype)->sole();
    $f->gates->approve($run, $gate->id, $f->design->pi, $run->revision, (string) Str::uuid());
    $writer = CohortGeneration::create([
        'cohort_definition_id' => $f->design->cohorts['outcome'], 'source_id' => $f->source->id, 'status' => $status,
    ]);
    expect(fn () => $f->next($run))->toThrow(ConflictHttpException::class)
        ->and($writer->refresh()->status)->toBe($status)
        ->and($run->refresh()->stage)->toBe('phenotype')
        ->and($run->items()->count())->toBe(0);
})->with([ExecutionStatus::Queued, ExecutionStatus::Running]);

it('does not allow a reserved generation to be materialized twice', function () {
    $f = new LocalStudyRunFixture($this);
    $run = $f->through(GateStage::CohortDiagnostics);
    $item = $run->items()->whereNotNull('cohort_generation_id')->first();
    $prior = $item->cohortGeneration;
    expect(fn () => app(CohortGenerationService::class)->generateReserved(
        $prior->cohortDefinition, $f->source, $prior->id, $item->expected_input_json['sql_digest']
    ))->toThrow(RunEvidenceMismatch::class);
    expect($prior->refresh()->status)->toBe(ExecutionStatus::Completed)
        ->and($item->result_manifest_json['diagnostics']['counts']['distinct_persons'])->toBe($prior->person_count)
        ->and(hash('sha256', $prior->compiled_sql))->toBe($item->expected_input_json['sql_digest']);
});

it('rejects a pending writer with matching inputs but no active run reservation', function () {
    $f = new LocalStudyRunFixture($this);
    $run = $f->start();
    $input = $run->manifest_json['cohorts'][0];
    $cohort = CohortDefinition::findOrFail($input['cohort_definition_id']);
    $other = CohortGeneration::create([
        'cohort_definition_id' => $cohort->id, 'source_id' => $f->source->id,
        'status' => ExecutionStatus::Pending, 'expression_sha256' => $input['definition_sha256'],
    ]);
    expect(fn () => app(CohortGenerationService::class)->generateReserved(
        $cohort, $f->source, $other->id, $input['sql_digest']
    ))->toThrow(RunEvidenceMismatch::class)
        ->and($other->refresh()->status)->toBe(ExecutionStatus::Pending)
        ->and($other->started_at)->toBeNull();
});

it('keeps the writer fence after cancellation and does not dispatch another cohort', function () {
    $f = new LocalStudyRunFixture($this);
    $run = $f->through(GateStage::Phenotype);
    $gate = $run->gates()->where('stage', GateStage::Phenotype)->sole();
    $f->gates->approve($run, $gate->id, $f->design->pi, $run->revision, (string) Str::uuid());
    $writes = 0;
    DB::connection()->beforeExecuting(function (string $sql) use ($run, &$writes) {
        if (str_starts_with($sql, 'SET LOCAL work_mem') && ++$writes === 1) {
            StudyRun::query()->whereKey($run->id)->update([
                'state' => 'cancelled', 'finished_at' => now(), 'revision' => DB::raw('revision + 1'),
            ]);
        }
    });
    expect(fn () => $f->next($run))->toThrow(RunEvidenceMismatch::class)
        ->and($writes)->toBe(1)
        ->and($run->refresh()->state)->toBe('cancelled')
        ->and($run->gates()->where('stage', GateStage::CohortDiagnostics)->count())->toBe(0)
        ->and(fn () => CohortWriteReservation::guard($f->source->id, [], fn () => true))->toThrow(ConflictHttpException::class);
});
