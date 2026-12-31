<?php

declare(strict_types=1);

use App\Enums\GateStage;
use App\Models\App\CohortDefinition;
use App\Models\App\EstimationAnalysis;
use App\Models\App\Source;
use App\Models\App\Study;
use App\Models\App\StudyAnalysis;
use App\Models\App\StudyDesignSession;
use App\Models\App\StudyDesignVersion;
use App\Models\App\StudyExecution;
use App\Models\App\StudyGate;
use App\Models\App\StudyResult;
use App\Models\App\StudyRun;
use App\Models\App\StudyRunItem;
use App\Models\App\StudySite;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

// This suite runs against a pre-migrated, disposable PostgreSQL database.
// It never runs migrations, even in teardown. Use a savepoint for each expected
// constraint error so a failed statement cannot abort the outer test transaction.
uses(DatabaseTransactions::class);

function expectStudyConstraint(string $state, Closure $operation): void
{
    try {
        DB::transaction($operation);
    } catch (QueryException $error) {
        expect((string) $error->getCode())->toBe($state);

        return;
    }

    throw new RuntimeException("Expected PostgreSQL SQLSTATE $state");
}

beforeEach(function () {
    if (! app()->environment('testing') || DB::getDriverName() !== 'pgsql') {
        $this->markTestSkipped('Requires disposable PostgreSQL.');
    }
    $db = DB::scalar('SELECT current_database()');
    $hosted = getenv('GITHUB_ACTIONS') === 'true' && getenv('RUNNER_ENVIRONMENT') === 'github-hosted'
        && in_array($db, ['parthenon_test', 'parthenon_testing'], true);
    if (! $hosted && (! preg_match('/^parthenon_[a-z0-9_]+_test$/D', $db) || getenv('PARTHENON_DISPOSABLE_DB') !== $db)) {
        $this->markTestSkipped('Set PARTHENON_DISPOSABLE_DB to the exact private parthenon_*_test database name.');
    }

    $this->actor = User::factory()->create();
    $this->study = Study::factory()->create(['created_by' => $this->actor->id]);
    $this->session = StudyDesignSession::create([
        'study_id' => $this->study->id, 'title' => 'Synthetic protocol', 'created_by' => $this->actor->id,
    ]);
    $this->version = StudyDesignVersion::create([
        'session_id' => $this->session->id, 'version_number' => 1, 'status' => 'locked', 'locked_at' => now(),
    ]);
    $this->source = Source::factory()->create();
    $this->site = StudySite::create(['study_id' => $this->study->id, 'source_id' => $this->source->id]);
    $analysis = EstimationAnalysis::create(['name' => 'Synthetic analysis', 'author_id' => $this->actor->id, 'design_json' => []]);
    $this->link = StudyAnalysis::create([
        'study_id' => $this->study->id, 'analysis_type' => EstimationAnalysis::class, 'analysis_id' => $analysis->id,
    ]);
    $this->runData = [
        'study_id' => $this->study->id, 'study_design_session_id' => $this->session->id,
        'study_design_version_id' => $this->version->id, 'actor_id' => $this->actor->id,
        'idempotency_key' => 'synthetic', 'input_digest' => hash('sha256', 'inputs'),
        'execution_contract_sha256' => hash('sha256', 'design'), 'manifest_json' => ['synthetic' => true],
        'state' => 'created', 'stage' => 'design',
    ];
    $this->run = StudyRun::create($this->runData);
    $this->executionId = DB::table('analysis_executions')->insertGetId([
        'analysis_type' => EstimationAnalysis::class, 'analysis_id' => $analysis->id, 'source_id' => $this->source->id,
    ]);
    $this->submission = StudyExecution::create([
        'study_id' => $this->study->id, 'study_analysis_id' => $this->link->id,
        'site_id' => $this->site->id, 'submitted_by' => $this->actor->id,
    ]);
    $this->itemData = [
        'study_id' => $this->study->id, 'study_run_id' => $this->run->id, 'stage' => 'study_diagnostics',
        'scope' => 'local', 'item_key' => 'contrast', 'source_id' => $this->source->id,
        'study_analysis_id' => $this->link->id, 'analysis_type' => EstimationAnalysis::class, 'analysis_id' => $analysis->id,
        'expected_input_json' => ['synthetic' => true], 'input_digest' => hash('sha256', 'item'), 'state' => 'reserved',
    ];
    $this->gateData = [
        'study_id' => $this->study->id, 'stage' => GateStage::StudyDiagnostics, 'gate_key' => 'default',
    ];
    $this->resultData = [
        'study_id' => $this->study->id, 'study_analysis_id' => $this->link->id,
        'result_type' => 'effect_estimate', 'summary_data' => ['synthetic' => true],
    ];
});

function studyRunResult(object $test, StudyRunItem $item): array
{
    return $test->resultData + [
        'study_run_id' => $item->study_run_id, 'study_run_item_id' => $item->id,
        'study_design_version_id' => $test->version->id, 'scope' => $item->scope, 'site_id' => $item->site_id,
        'analysis_execution_id' => $item->analysis_execution_id, 'execution_id' => $item->study_execution_id,
        'revision' => 1, 'contrast_key' => 'comparison', 'outcome_key' => 'stroke', 'result_digest' => hash('sha256', 'result'),
    ];
}

it('keeps null-run gate and projection keys, curation and legacy site duplicates intact', function () {
    $gate = StudyGate::create($this->gateData);
    $gate->update(['metrics_json' => ['legacy' => true]]);
    $legacy = StudyResult::create($this->resultData);
    $legacy->update(['is_primary' => true]);
    expectStudyConstraint('23505', fn () => StudyGate::create($this->gateData));
    expectStudyConstraint('23505', fn () => StudyResult::create($this->resultData));
    $siteData = $this->resultData + ['site_id' => $this->site->id, 'execution_id' => $this->submission->id];
    StudyResult::create($siteData);
    StudyResult::create($siteData);

    $item = StudyRunItem::create($this->itemData + ['analysis_execution_id' => $this->executionId]);
    $row = StudyResult::create(studyRunResult($this, $item));
    expect($row->fresh()->is_primary)->toBeFalse()
        ->and($legacy->fresh()->is_primary)->toBeTrue()
        ->and($gate->fresh()->study_run_id)->toBeNull()
        ->and($gate->fresh()->metrics_json)->toBe(['legacy' => true])
        ->and(StudyResult::where('study_id', $this->study->id)->whereNull('study_run_id')->count())->toBe(3);
});

it('scopes retries to the actor and study and requires the actual session and version', function () {
    expect(Str::isUuid($this->run->id))->toBeTrue()
        ->and($this->run->fresh()->manifest_json)->toBe(['synthetic' => true])
        ->and($this->run->designVersion->is($this->version))->toBeTrue();
    expectStudyConstraint('23505', fn () => StudyRun::create($this->runData));
    $other = StudyRun::create(['actor_id' => User::factory()->create()->id] + $this->runData);
    expect($other->id)->not->toBe($this->run->id);
    $study = Study::factory()->create();
    $session = StudyDesignSession::create(['study_id' => $study->id, 'created_by' => $this->actor->id, 'title' => 'Another']);
    expectStudyConstraint('23503', fn () => StudyRun::create(['study_id' => $study->id] + $this->runData));
    expectStudyConstraint('23503', fn () => StudyRun::create([
        'study_id' => $study->id, 'study_design_session_id' => $session->id,
    ] + $this->runData));
});

it('keeps gate revisions distinct across runs, sites and pooled or local summaries', function () {
    $second = StudyRun::create(['idempotency_key' => 'second'] + $this->runData);
    $site2 = StudySite::create(['study_id' => $this->study->id, 'source_id' => Source::factory()->create()->id]);
    StudyGate::create($this->gateData);
    $gate = $this->gateData + [
        'study_run_id' => $this->run->id, 'scope' => 'local', 'revision' => 1, 'evidence_json' => ['synthetic' => true],
    ];
    foreach ([
        $gate,
        ['revision' => 2] + $gate,
        ['scope' => 'pooled'] + $gate,
        ['scope' => 'site', 'site_id' => $this->site->id] + $gate,
        ['scope' => 'site', 'site_id' => $site2->id] + $gate,
        ['study_run_id' => $second->id] + $gate,
    ] as $data) {
        $stored = StudyGate::create($data);
        expect($stored->fresh()->evidence_json)->toBe(['synthetic' => true]);
        expectStudyConstraint('23505', fn () => StudyGate::create($data));
    }
    expect($this->run->gates()->count())->toBe(5)->and($second->gates()->count())->toBe(1);
    expectStudyConstraint('23514', fn () => $stored->update(['status' => 'failed']));
    expectStudyConstraint('23514', fn () => $stored->delete());
});

it('rejects ambiguous run scopes and missing revisions on gates, work and results', function () {
    $gate = $this->gateData + ['study_run_id' => $this->run->id, 'scope' => 'local', 'revision' => 1];
    $item = StudyRunItem::create($this->itemData + ['analysis_execution_id' => $this->executionId]);
    $result = studyRunResult($this, $item);
    foreach ([
        ['scope' => null], ['scope' => 'site'], ['scope' => 'global'], ['site_id' => $this->site->id],
        ['scope' => 'pooled', 'site_id' => $this->site->id], ['revision' => 0], ['revision' => null], ['study_run_id' => null],
    ] as $override) {
        expectStudyConstraint('23514', fn () => StudyGate::create($override + $gate));
        expectStudyConstraint('23514', fn () => StudyResult::create($override + $result));
    }
    expectStudyConstraint('23514', fn () => StudyRunItem::create(['scope' => 'site'] + $this->itemData));
    expectStudyConstraint('23514', fn () => StudyRunItem::create(['site_id' => $this->site->id] + $this->itemData));
    foreach (['result_digest', 'study_design_version_id', 'study_run_item_id', 'analysis_execution_id', 'contrast_key'] as $field) {
        expectStudyConstraint('23514', fn () => StudyResult::create([$field => null] + $result));
    }
});

it('requires the right study, link, source, version, reservation and execution', function () {
    $foreign = Study::factory()->create();
    $foreignSite = StudySite::create(['study_id' => $foreign->id, 'source_id' => $this->source->id]);
    $siteScope = ['scope' => 'site', 'site_id' => $foreignSite->id];
    expectStudyConstraint('23503', fn () => StudyGate::create($siteScope + $this->gateData + [
        'study_run_id' => $this->run->id, 'revision' => 1,
    ]));
    expectStudyConstraint('23503', fn () => StudyRunItem::create($siteScope + $this->itemData));
    expectStudyConstraint('23503', fn () => StudyRunItem::create([
        'scope' => 'site', 'site_id' => $this->site->id, 'source_id' => Source::factory()->create()->id,
    ] + $this->itemData));
    expectStudyConstraint('23503', fn () => StudyRunItem::create(['analysis_id' => $this->link->analysis_id + 1] + $this->itemData));
    expectStudyConstraint('23503', fn () => StudyRunItem::create(['study_id' => $foreign->id] + $this->itemData));
    $other = StudyRun::create(['idempotency_key' => 'other'] + $this->runData);
    $otherVersion = StudyDesignVersion::create(['session_id' => $this->session->id, 'version_number' => 2]);
    $wrong = DB::table('analysis_executions')->insertGetId([
        'analysis_type' => EstimationAnalysis::class, 'analysis_id' => $this->link->analysis_id,
        'source_id' => Source::factory()->create()->id,
    ]);
    expectStudyConstraint('23503', fn () => StudyRunItem::create(['analysis_execution_id' => $wrong] + $this->itemData));
    $item = StudyRunItem::create($this->itemData + ['analysis_execution_id' => $this->executionId]);
    $result = studyRunResult($this, $item);
    foreach ([
        ['study_run_id' => $other->id], ['study_id' => $foreign->id], ['study_design_version_id' => $otherVersion->id],
        ['analysis_execution_id' => $wrong], ['scope' => 'pooled'],
    ] as $override) {
        expectStudyConstraint('23503', fn () => StudyResult::create($override + $result));
    }
});

it('allows exactly one reservation per typed execution, cohort generation or DQD run', function () {
    $definition = CohortDefinition::create([
        'name' => 'Synthetic', 'author_id' => $this->actor->id, 'expression_json' => ['synthetic' => true],
    ]);
    $generation = DB::table('cohort_generations')->insertGetId([
        'source_id' => $this->source->id, 'cohort_definition_id' => $definition->id,
    ]);
    $second = StudyRun::create(['idempotency_key' => 'another'] + $this->runData);
    foreach ([
        ['analysis_execution_id' => $this->executionId],
        ['study_execution_id' => $this->submission->id, 'scope' => 'site', 'site_id' => $this->site->id],
        ['cohort_generation_id' => $generation],
        ['dqd_run_id' => (string) Str::uuid()],
    ] as $i => $typed) {
        $item = ['item_key' => 'work-'.$i] + $typed + $this->itemData;
        StudyRunItem::create($item);
        expectStudyConstraint('23505', fn () => StudyRunItem::create(['study_run_id' => $second->id] + $item));
    }
    expectStudyConstraint('23503', fn () => DB::table('cohort_generations')->where('id', $generation)->delete());
    expect($second->items()->count())->toBe(0)->and($this->run->items()->count())->toBe(4);
});

it('allows state transitions but never releases a recorded reservation or replaces a sealed snapshot', function () {
    $this->run->update(['state' => 'running']);
    $this->run->update(['evidence_snapshot_json' => ['sealed' => true]]);
    expectStudyConstraint('23514', fn () => $this->run->update(['evidence_snapshot_json' => null]));
    expectStudyConstraint('23514', fn () => $this->run->fresh()->update(['manifest_json' => ['substituted' => true]]));
    $item = StudyRunItem::create($this->itemData);
    $item->update(['state' => 'running', 'analysis_execution_id' => $this->executionId]);
    $item->update(['state' => 'complete', 'result_digest' => hash('sha256', 'frozen')]);
    expectStudyConstraint('23514', fn () => $item->update(['analysis_execution_id' => null]));
    expectStudyConstraint('23514', fn () => $item->fresh()->update(['result_digest' => null]));
    expect($item->fresh()->state)->toBe('complete')->and($item->fresh()->analysis_execution_id)->toBe($this->executionId);
});

it('distinguishes site and pooled evidence and checks the exact reserved federated execution', function () {
    $secondSite = StudySite::create(['study_id' => $this->study->id, 'source_id' => Source::factory()->create()->id]);
    $other = StudyExecution::create([
        'study_id' => $this->study->id, 'study_analysis_id' => $this->link->id,
        'site_id' => $secondSite->id, 'submitted_by' => $this->actor->id,
    ]);
    $first = ['scope' => 'site', 'site_id' => $this->site->id] + $this->itemData;
    expectStudyConstraint('23503', fn () => StudyRunItem::create(['study_execution_id' => $other->id] + $first));
    $one = StudyRunItem::create(['study_execution_id' => $this->submission->id] + $first);
    $two = StudyRunItem::create([
        'scope' => 'site', 'site_id' => $secondSite->id, 'source_id' => $secondSite->source_id, 'study_execution_id' => $other->id,
    ] + $this->itemData);
    $pool = StudyRunItem::create(['scope' => 'pooled', 'source_id' => null] + $this->itemData);
    expectStudyConstraint('23505', fn () => StudyRunItem::create($first));
    expectStudyConstraint('23505', fn () => StudyRunItem::create(['scope' => 'pooled'] + $this->itemData));
    $data = studyRunResult($this, $one);
    expectStudyConstraint('23503', fn () => StudyResult::create(['site_id' => $secondSite->id] + $data));
    expectStudyConstraint('23503', fn () => StudyResult::create(['execution_id' => $other->id] + $data));
    expectStudyConstraint('23514', fn () => StudyResult::create(['execution_id' => null] + $data));
    foreach ([$one, $two, $pool] as $item) {
        $attributes = studyRunResult($this, $item);
        $row = StudyResult::create($attributes);
        expect($row->runItem->is($item))->toBeTrue()->and($row->run->is($this->run))->toBeTrue();
        expectStudyConstraint('23505', fn () => StudyResult::create($attributes));
        StudyResult::create(['revision' => 2] + $attributes);
    }
    expect($this->run->results()->count())->toBe(6)->and($pool->results()->count())->toBe(2)
        ->and($one->studyExecution->is($this->submission))->toBeTrue();
});

it('preserves outcomes and local run history without admitting duplicate null or keyed outputs', function () {
    $item = StudyRunItem::create(['analysis_execution_id' => $this->executionId] + $this->itemData);
    $data = studyRunResult($this, $item);
    $result = StudyResult::create($data);
    StudyResult::create(['outcome_key' => 'secondary'] + $data);
    StudyResult::create(['revision' => 2] + $data);
    $summary = ['contrast_key' => null, 'outcome_key' => null, 'result_type' => 'diagnostic'] + $data;
    StudyResult::create($summary);
    expectStudyConstraint('23505', fn () => StudyResult::create($summary));
    expectStudyConstraint('23505', fn () => StudyResult::create($data));
    $second = StudyRun::create(['idempotency_key' => 'new'] + $this->runData);
    $execution = DB::table('analysis_executions')->insertGetId([
        'analysis_type' => EstimationAnalysis::class, 'analysis_id' => $this->link->analysis_id, 'source_id' => $this->source->id,
    ]);
    $other = StudyRunItem::create(['study_run_id' => $second->id, 'analysis_execution_id' => $execution] + $this->itemData);
    expectStudyConstraint('23503', fn () => StudyResult::create(['analysis_execution_id' => $execution, 'revision' => 3] + $data));
    StudyResult::create(studyRunResult($this, $other));
    expect($this->run->results()->count())->toBe(4)->and($second->results()->count())->toBe(1)
        ->and($item->analysisExecution->id)->toBe($this->executionId);
    expectStudyConstraint('23514', fn () => $result->update(['summary_data' => ['changed' => true]]));
    expectStudyConstraint('23514', fn () => $result->delete());
});

it('stops parent cascades, null-on-delete reclassification and direct evidence deletion', function () {
    $item = StudyRunItem::create([
        'scope' => 'site', 'site_id' => $this->site->id, 'study_execution_id' => $this->submission->id,
        'analysis_execution_id' => $this->executionId,
    ] + $this->itemData);
    $row = StudyResult::create(studyRunResult($this, $item));
    foreach ([
        'studies' => $this->study->id, 'study_design_sessions' => $this->session->id,
        'study_design_versions' => $this->version->id, 'study_sites' => $this->site->id,
        'study_analyses' => $this->link->id, 'study_executions' => $this->submission->id,
        'analysis_executions' => $this->executionId, 'sources' => $this->source->id,
        'study_runs' => $this->run->id, 'study_run_items' => $item->id, 'study_results' => $row->id,
    ] as $table => $id) {
        // An older cascading FK can hit the immutable leaf first. Either the
        // parent FK or the leaf retention trigger must reject the statement.
        try {
            DB::transaction(fn () => DB::table($table)->where('id', $id)->delete());
            $this->fail("Deleted $table with retained evidence");
        } catch (QueryException $error) {
            expect((string) $error->getCode())->toBeIn(['23503', '23514']);
        }
    }
    expect($row->fresh()->site_id)->toBe($this->site->id)
        ->and($row->fresh()->execution_id)->toBe($this->submission->id)
        ->and($row->fresh()->analysis_execution_id)->toBe($this->executionId);
});
