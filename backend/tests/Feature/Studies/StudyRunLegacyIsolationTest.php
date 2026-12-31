<?php

declare(strict_types=1);

use App\Enums\GateStage;
use App\Enums\GateStatus;
use App\Models\App\EstimationAnalysis;
use App\Models\App\Source;
use App\Models\App\Study;
use App\Models\App\StudyAnalysis;
use App\Models\App\StudyDesignSession;
use App\Models\App\StudyDesignVersion;
use App\Models\App\StudyResult;
use App\Models\App\StudyRun;
use App\Models\App\StudyRunItem;
use App\Models\User;
use App\Services\Publication\ManuscriptComposer;
use App\Services\Studies\Gates\StudyGateService;
use App\Services\Studies\StudyResultProjector;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Permission;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

uses(DatabaseTransactions::class);

beforeEach(function () {
    config(['studies.gating_enabled' => true]);
    $this->actor = User::factory()->create();
    foreach (['studies.view', 'studies.edit', 'studies.execute'] as $permission) {
        $this->actor->givePermissionTo(Permission::findOrCreate($permission, 'web'));
    }
    $this->actingAs($this->actor);
    $this->study = Study::factory()->create([
        'created_by' => $this->actor->id, 'principal_investigator_id' => $this->actor->id,
    ]);
    $this->url = "/api/v1/studies/{$this->study->slug}";
    $this->source = Source::factory()->create();
    $session = StudyDesignSession::create([
        'study_id' => $this->study->id, 'title' => 'Synthetic design', 'created_by' => $this->actor->id,
    ]);
    $version = StudyDesignVersion::create([
        'session_id' => $session->id, 'version_number' => 1, 'status' => 'locked', 'locked_at' => now(),
    ]);
    $this->run = StudyRun::create([
        'study_id' => $this->study->id, 'study_design_session_id' => $session->id,
        'study_design_version_id' => $version->id, 'actor_id' => $this->actor->id,
        'idempotency_key' => 'example', 'input_digest' => hash('sha256', 'inputs'),
        'execution_contract_sha256' => hash('sha256', 'contract'), 'manifest_json' => ['synthetic' => true],
        'state' => 'created', 'stage' => 'design',
    ]);
    $this->key = ['stage' => GateStage::StudyDiagnostics->value, 'gate_key' => 'default'];
    $this->runGate = $this->run->gates()->create($this->key + [
        'study_id' => $this->study->id, 'scope' => 'local', 'revision' => 1, 'status' => GateStatus::Passed,
    ]);
});

it('limits the legacy upsert to null-run rows even when a run row with the same key came first', function () {
    $service = app(StudyGateService::class);
    expect($service->find($this->study, GateStage::StudyDiagnostics))->toBeNull();

    $first = $this->study->gates()->updateOrCreate($this->key, ['status' => GateStatus::Pending]);
    $second = $this->study->gates()->updateOrCreate($this->key, ['status' => GateStatus::Failed]);

    expect($second->id)->toBe($first->id)
        ->and($second->study_run_id)->toBeNull()
        ->and($service->find($this->study, GateStage::StudyDiagnostics)->status)->toBe(GateStatus::Failed)
        ->and($this->runGate->refresh()->status)->toBe(GateStatus::Passed)
        ->and($this->run->gates()->sole()->id)->toBe($this->runGate->id);
});

it('keeps historical gates readable but blocks legacy decisions and execution after adoption', function () {
    Http::fake();
    $legacy = $this->study->gates()->create($this->key + ['status' => GateStatus::Approved]);
    $this->getJson("$this->url/gates")->assertOk()->assertJsonCount(1, 'data')
        ->assertJsonPath('read_only', true)->assertJsonPath('data.0.id', $legacy->id);
    $this->postJson("$this->url/gates/evaluate")->assertConflict();
    foreach (['approve', 'override'] as $decision) {
        $input = ['rationale' => 'Documented rationale for synthetic study'];
        $this->postJson("$this->url/gates/{$legacy->id}/$decision", $input)->assertConflict();
        $this->postJson("$this->url/gates/{$this->runGate->id}/$decision", $input)->assertNotFound();
    }
    $this->postJson("$this->url/orchestrate", ['execute' => true, 'source_id' => $this->source->id])->assertConflict();
    Http::assertNothingSent();
    $service = app(StudyGateService::class);
    expect(fn () => $service->evaluate($this->study, GateStage::StudyDiagnostics, []))
        ->toThrow(ConflictHttpException::class)
        ->and($service->mayProceed($this->study, GateStage::StudyDiagnostics))->toBeFalse()
        ->and($legacy->refresh()->status)->toBe(GateStatus::Approved)
        ->and($this->run->gates()->count())->toBe(1);
});

it('isolates observer, backfill, review and Shiny paths from the reserved execution and its result', function () {
    $analysis = EstimationAnalysis::create(['name' => 'Synthetic', 'author_id' => $this->actor->id, 'design_json' => []]);
    $link = StudyAnalysis::create([
        'study_id' => $this->study->id, 'analysis_type' => EstimationAnalysis::class, 'analysis_id' => $analysis->id,
    ]);
    $reserved = $analysis->executions()->create(['source_id' => $this->source->id, 'status' => 'running']);
    $item = StudyRunItem::create([
        'study_id' => $this->study->id, 'study_run_id' => $this->run->id, 'stage' => 'study_diagnostics',
        'scope' => 'local', 'source_id' => $this->source->id, 'study_analysis_id' => $link->id,
        'analysis_type' => EstimationAnalysis::class, 'analysis_id' => $analysis->id,
        'analysis_execution_id' => $reserved->id, 'expected_input_json' => ['fixture' => true],
        'item_key' => 'contrast', 'input_digest' => hash('sha256', 'inputs'), 'state' => 'reserved',
    ]);
    $reserved->update(['status' => 'completed', 'result_json' => ['synthetic' => 'reserved']]);
    $projector = app(StudyResultProjector::class);
    expect($projector->projectExecution($reserved))->toBe(0)
        ->and($projector->projectStudy($this->study))->toBe(0)
        ->and($this->study->results()->count())->toBe(0);
    $document = app(ManuscriptComposer::class)->compose($this->study->fresh());
    expect($document['manuscript_meta']['estimation_contrasts'])->toBe(0);

    $row = StudyResult::create([
        'study_id' => $this->study->id, 'study_analysis_id' => $link->id, 'study_run_id' => $this->run->id,
        'study_run_item_id' => $item->id, 'study_design_version_id' => $this->run->study_design_version_id,
        'scope' => 'local', 'revision' => 1, 'analysis_execution_id' => $reserved->id,
        'result_type' => 'effect_estimate', 'summary_data' => ['synthetic' => 'reserved'],
        'result_digest' => hash('sha256', 'result'),
    ]);
    $legacy = $analysis->executions()->create([
        'source_id' => $this->source->id, 'status' => 'completed', 'result_json' => ['synthetic' => 'history'],
    ]);
    $legacy->forceFill(['created_at' => now()->subDay()])->save();
    expect($projector->projectStudy($this->study))->toBe(1)
        ->and($this->study->results()->sole()->analysis_execution_id)->toBe($legacy->id)
        ->and($this->run->results()->sole()->summary_data)->toBe(['synthetic' => 'reserved']);
    $this->getJson("$this->url/results")->assertOk()->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $this->study->results()->sole()->id);
    $this->getJson("$this->url/results/{$row->id}")->assertNotFound();
    $this->putJson("$this->url/results/{$row->id}", ['is_publishable' => true])->assertNotFound();
    $this->postJson("$this->url/results/{$row->id}/shiny-launch")->assertNotFound();
    expect($row->refresh()->is_publishable)->toBeFalse();
});
