<?php

declare(strict_types=1);

use App\Models\App\Characterization;
use App\Models\App\CohortDefinition;
use App\Models\App\EstimationAnalysis;
use App\Models\App\Source;
use App\Models\App\Study;
use App\Models\App\StudyAnalysis;
use App\Models\App\StudyArtifact;
use App\Models\App\StudyCohort;
use App\Models\App\StudyDesignAsset;
use App\Models\App\StudyDesignVersion;
use App\Models\App\StudyResult;
use App\Models\App\StudySite;
use App\Models\User;
use App\Services\StudyDesign\StudyExecutionContract;
use App\Services\StudyDesign\StudyExecutionContractValidator;
use App\Support\Hashing\DefinitionHasher;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('local');
    $this->seed(RolePermissionSeeder::class);
    $this->actor = User::factory()->create();
    $this->actor->assignRole('researcher');
    $this->actingAs($this->actor);
    $this->study = Study::factory()->create(['study_type' => 'estimation', 'created_by' => $this->actor->id]);
    $this->baseUrl = '/api/v1/studies/'.$this->study->slug;
    $ids = [];
    foreach (['target', 'comparator', 'outcome', 'outcome'] as $index => $role) {
        $cohort = CohortDefinition::create([
            'name' => "Synthetic $role $index",
            'author_id' => $this->actor->id,
            'expression_json' => ['ConceptSets' => [$index + 1]],
        ]);
        StudyCohort::create([
            'study_id' => $this->study->id,
            'cohort_definition_id' => $cohort->id,
            'role' => $role, 'label' => $cohort->name, 'sort_order' => $index,
        ]);
        $ids[] = $cohort->id;
    }

    $this->estimation = EstimationAnalysis::create([
        'name' => 'Synthetic contrast',
        'author_id' => $this->actor->id,
        'design_json' => [
            'targetCohortId' => $ids[0], 'comparatorCohortId' => $ids[1],
            'outcomeCohortIds' => [$ids[2], $ids[3]],
            'model' => ['type' => 'cox', 'timeAtRiskEnd' => 60],
        ],
    ]);
    $this->link = StudyAnalysis::create([
        'study_id' => $this->study->id,
        'analysis_type' => EstimationAnalysis::class,
        'analysis_id' => $this->estimation->id,
    ]);

    $sessionId = $this->postJson($this->baseUrl.'/design-sessions')->assertCreated()->json('data.id');
    $sessionUrl = $this->baseUrl.'/design-sessions/'.$sessionId;
    $versionId = $this->postJson($sessionUrl.'/import-existing')->assertCreated()->json('data.id');
    $this->version = StudyDesignVersion::findOrFail($versionId);
    $this->url = $sessionUrl.'/versions/'.$versionId;
    StudyDesignAsset::create([
        'session_id' => $sessionId, 'version_id' => $versionId,
        'asset_type' => 'feasibility_result', 'verification_status' => 'verified',
    ]);
    $this->postJson($this->url.'/accept')->assertOk();
    $this->version->refresh();
    $this->draft = [
        'version' => 1, 'primaries_reviewed' => true,
        'primary_contrast_key' => 'comparison', 'primary_outcome_key' => 'second',
        'contrasts' => [['key' => 'comparison', 'study_analysis_id' => $this->link->id]],
        'outcomes' => [
            ['key' => 'first', 'cohort_definition_id' => $ids[2]],
            ['key' => 'second', 'cohort_definition_id' => $ids[3]],
        ],
        'secondary_hypotheses' => [['contrast_key' => 'comparison', 'outcome_key' => 'first']],
        'site_mode' => 'single_source', 'required_site_ids' => [], 'cross_site_rule' => 'all_required_sites',
    ];
    $this->contracts = app(StudyExecutionContract::class);
});

function saveExecutionPlan(object $test, array $contract): void
{
    $spec = $test->version->normalized_spec_json;
    $spec['validation_plan']['execution_contract'] = $contract;
    $test->putJson($test->url, ['normalized_spec_json' => $spec])->assertOk();
}

it('does not promote an imported first outcome to a primary without explicit review', function () {
    $field = StudyExecutionContractValidator::FIELD;
    $this->getJson($this->url.'/lock-readiness')->assertOk()
        ->assertJsonPath('data.can_lock', false)
        ->assertJsonValidationErrors([$field], 'data.execution_contract_errors');
    $this->postJson($this->url.'/lock')->assertUnprocessable()->assertJsonValidationErrors([$field]);
    $draft = $this->draft;
    unset($draft['primaries_reviewed']);
    saveExecutionPlan($this, $draft);
    $this->postJson($this->url.'/lock')->assertUnprocessable()->assertJsonValidationErrors([$field.'.primaries_reviewed']);
    expect($this->version->fresh()->locked_at)->toBeNull()
        ->and(StudyArtifact::count())->toBe(0);
});

it('freezes the reviewed pair and values in the version, digest and downloadable manifest', function () {
    $siteIds = [];
    foreach ([1, 2] as $index) {
        $siteIds[] = StudySite::create([
            'study_id' => $this->study->id, 'source_id' => Source::factory()->create()->id,
        ])->id;
    }
    saveExecutionPlan($this, array_replace($this->draft, [
        'site_mode' => 'federated', 'required_site_ids' => $siteIds,
        's5' => ['min_equipoise' => 0.4, 'rationale' => 'Prespecified synthetic limit'],
    ]));
    $this->getJson($this->url.'/lock-readiness')->assertOk()->assertJsonPath('data.can_lock', true);
    $response = $this->postJson($this->url.'/lock')->assertOk()->assertJsonPath('data.status', 'locked');
    $contract = $this->contracts->requireForRun($this->study, $this->version);
    $digest = app(DefinitionHasher::class)->hashExpression($contract);
    $response->assertJsonPath('data.provenance_json.execution_contract_sha256', $digest)
        ->assertJsonPath('readiness.execution_contract_sha256', $digest)
        ->assertJsonPath('package_artifact.metadata.execution_contract_sha256', $digest)
        ->assertJsonPath('data.provenance_json.execution_contract_review.user_id', $this->actor->id);
    $artifact = StudyArtifact::findOrFail($response->json('package_artifact.id'));
    $json = Storage::disk('local')->get($artifact->file_path);
    $manifest = json_decode($json, true, flags: JSON_THROW_ON_ERROR);

    expect($contract['primary_outcome_key'])->toBe('second')
        ->and($contract['bindings']['analyses'][0]['design_json']['model']['timeAtRiskEnd'])->toBe(60)
        ->and($contract['s5']['min_equipoise'])->toBe(0.4)
        ->and($contract['s6']['min_informative_negative_controls'])->toBe(25)
        ->and(array_column($contract['bindings']['sites'], 'site_id'))->toBe($siteIds)
        ->and($manifest['execution_contract_sha256'])->toBe($digest)
        ->and($manifest['version']['normalized_spec_json']['validation_plan']['execution_contract'])->toEqual($contract)
        ->and(hash('sha256', $json))->toBe($artifact->metadata['sha256']);
    $this->putJson($this->url, ['normalized_spec_json' => []])->assertConflict();
    $this->postJson($this->url.'/lock')->assertConflict();
});

it('accepts a directly materialized verified estimation and detects design drift', function () {
    $this->version->assets()->where('asset_type', 'imported_study_analysis')->firstOrFail()->update([
        'asset_type' => 'analysis_plan',
        'materialized_type' => EstimationAnalysis::class, 'materialized_id' => $this->estimation->id,
        'draft_payload_json' => ['analysis_type' => 'estimation', 'design_json' => $this->estimation->design_json],
    ]);
    saveExecutionPlan($this, $this->draft);
    $this->postJson($this->url.'/lock')->assertOk();
    $this->estimation->update(['design_json' => array_replace($this->estimation->design_json, ['model' => ['timeAtRiskEnd' => 30]])]);
    expect(fn () => $this->contracts->requireForRun($this->study, $this->version))->toThrow(ValidationException::class);
});

it('keeps legacy locked versions readable and explains why they cannot authorize a fresh run', function () {
    $this->version->update(['status' => 'locked', 'locked_at' => now()]);
    $this->getJson($this->url.'/lock-readiness')->assertOk()
        ->assertJsonPath('data.locked', true)
        ->assertJsonPath('data.execution_contract_sha256', null)
        ->assertJsonPath('data.execution_contract_errors', []);
    expect(fn () => $this->contracts->requireForRun($this->study, $this->version))
        ->toThrow(ValidationException::class, 'This locked version has no reviewed execution contract.');
});

it('validates supplied contracts on non-estimation versions but still allows their original lock flow', function () {
    $analysis = Characterization::create([
        'name' => 'Synthetic characterization', 'author_id' => $this->actor->id, 'design_json' => [],
    ]);
    $this->link->update(['analysis_type' => Characterization::class, 'analysis_id' => $analysis->id]);
    $this->version->assets()->where('asset_type', 'imported_study_analysis')->firstOrFail()->update([
        'draft_payload_json' => ['analysis_type' => Characterization::class, 'analysis_id' => $analysis->id],
    ]);
    $spec = $this->version->normalized_spec_json;
    saveExecutionPlan($this, $this->draft);
    $this->postJson($this->url.'/lock')->assertUnprocessable()
        ->assertJsonValidationErrors([StudyExecutionContractValidator::FIELD.'.contrasts.0.study_analysis_id']);
    $this->putJson($this->url, ['normalized_spec_json' => $spec, 'provenance_json' => [
        'execution_contract_sha256' => str_repeat('a', 64),
    ]])->assertOk();
    $this->postJson($this->url.'/lock')->assertOk()
        ->assertJsonMissingPath('data.provenance_json.execution_contract_sha256');
    expect(fn () => $this->contracts->requireForRun($this->study, $this->version))
        ->toThrow(ValidationException::class, 'This locked version has no reviewed execution contract.');
});

it('rejects a foreign required site before locking and a remapped site after locking', function () {
    $site = StudySite::create(['study_id' => Study::factory()->create()->id, 'source_id' => Source::factory()->create()->id]);
    saveExecutionPlan($this, array_replace($this->draft, ['site_mode' => 'federated', 'required_site_ids' => [$site->id]]));
    $this->postJson($this->url.'/lock')->assertUnprocessable()
        ->assertJsonValidationErrors([StudyExecutionContractValidator::FIELD.'.required_site_ids']);
    $site->update(['study_id' => $this->study->id]);
    $this->postJson($this->url.'/lock')->assertOk();
    $site->update(['source_id' => Source::factory()->create()->id]);
    expect(fn () => $this->contracts->requireForRun($this->study, $this->version))
        ->toThrow(ValidationException::class, 'The analysis, cohort or site bindings have changed.');
});

it('rejects a required site that declined or withdrew before or after lock', function (string $status) {
    $site = StudySite::create([
        'study_id' => $this->study->id, 'source_id' => Source::factory()->create()->id, 'status' => $status,
    ]);
    saveExecutionPlan($this, array_replace($this->draft, ['site_mode' => 'federated', 'required_site_ids' => [$site->id]]));
    $this->postJson($this->url.'/lock')->assertUnprocessable()
        ->assertJsonValidationErrors([StudyExecutionContractValidator::FIELD.'.required_site_ids']);
    $site->update(['status' => 'approved']);
    $this->postJson($this->url.'/lock')->assertOk();
    $contract = $this->contracts->requireForRun($this->study, $this->version);
    expect($contract['bindings']['sites'][0]['status'])->toBe('approved');
    $site->update(['status' => $status]);
    expect(fn () => $this->contracts->requireForRun($this->study, $this->version))
        ->toThrow(ValidationException::class, 'A withdrawn or declined site cannot be required for this design.');
    $site->update(['status' => 'irb_pending']);
    expect(fn () => $this->contracts->requireForRun($this->study, $this->version))
        ->toThrow(ValidationException::class, 'The analysis, cohort or site bindings have changed.');
})->with(['withdrawn', 'declined']);

it('rejects client-supplied bindings on an unlocked draft', function () {
    saveExecutionPlan($this, $this->draft + ['bindings' => ['study_id' => $this->study->id]]);
    $response = $this->postJson($this->url.'/lock')->assertUnprocessable()
        ->assertJsonValidationErrors([StudyExecutionContractValidator::FIELD]);
    expect(json_decode($response->getContent())->errors)->toBeObject()
        ->and($this->version->fresh()->locked_at)->toBeNull();
});

it('returns empty objects for non-contract blockers on both readiness and lock', function () {
    saveExecutionPlan($this, $this->draft);
    $this->version->assets()->where('asset_type', 'feasibility_result')->update(['verification_status' => 'blocked']);
    $readiness = $this->getJson($this->url.'/lock-readiness')->assertOk()->assertJsonPath('data.can_lock', false);
    $lock = $this->postJson($this->url.'/lock')->assertUnprocessable();
    expect(json_decode($readiness->getContent())->data->execution_contract_errors)->toEqual(new stdClass)
        ->and(json_decode($lock->getContent())->errors)->toEqual(new stdClass);
});

it('rejects unverified, mismatched or drifted cohort and analysis bindings', function (string $change) {
    $outcome = $this->draft['outcomes'][1]['cohort_definition_id'];
    $asset = $this->version->assets()->where('asset_type', 'imported_study_cohort')->where('materialized_id', $outcome)->firstOrFail();
    $estimation = $this->version->assets()->where('asset_type', 'imported_study_analysis')->firstOrFail();
    match ($change) {
        'unverified outcome' => $asset->update(['verification_status' => 'blocked']),
        'different role' => $asset->update(['role' => 'comparator']),
        'different cohort' => $asset->update(['materialized_id' => $this->draft['outcomes'][0]['cohort_definition_id']]),
        'changed definition' => CohortDefinition::findOrFail($outcome)->update(['expression_json' => ['ConceptSets' => [99]]]),
        'unverified estimation' => $estimation->update(['verification_status' => 'blocked']),
        'duplicated analysis' => $estimation->replicate()->save(),
        'wrong analysis link' => $estimation->update(['materialized_id' => $this->link->id + 1]),
        'outcome repeated' => $this->estimation->update(['design_json' => array_replace($this->estimation->design_json, ['outcomeCohortIds' => [$outcome, $outcome]])]),
    };
    saveExecutionPlan($this, $this->draft);
    $this->postJson($this->url.'/lock')->assertUnprocessable()
        ->assertJsonValidationErrors([StudyExecutionContractValidator::FIELD.'.contrasts']);
    expect($this->version->fresh()->locked_at)->toBeNull();
})->with(['unverified outcome', 'different role', 'different cohort', 'changed definition', 'unverified estimation', 'duplicated analysis', 'wrong analysis link', 'outcome repeated']);

it('reads the stored lock and refuses a draft, another study, or a tampered contract', function () {
    saveExecutionPlan($this, $this->draft);
    expect(fn () => $this->contracts->requireForRun($this->study, $this->version))
        ->toThrow(ValidationException::class, 'Choose a locked design version belonging to this study.');
    $this->postJson($this->url.'/lock')->assertOk();
    $this->postJson($this->url.'/accept')->assertConflict();
    $locked = $this->version->fresh();
    $foreign = Study::factory()->create();
    expect(fn () => $this->contracts->requireForRun($foreign, $locked))
        ->toThrow(ValidationException::class, 'Choose a locked design version belonging to this study.');
    $spec = $locked->normalized_spec_json;
    $spec['validation_plan']['execution_contract']['primary_outcome_key'] = 'first';
    $this->version->update(['normalized_spec_json' => $spec]);
    expect(fn () => $this->contracts->requireForRun($this->study, $locked))
        ->toThrow(ValidationException::class, 'The locked execution contract does not match its recorded digest.');
});

it('prevents result edits from changing the primary after lock while retaining publication review', function () {
    $result = StudyResult::create([
        'study_id' => $this->study->id, 'study_analysis_id' => $this->link->id,
        'result_type' => 'effect_estimate', 'summary_data' => [],
    ]);
    $url = $this->baseUrl.'/results/'.$result->id;
    $this->putJson($url, ['is_primary' => true])->assertOk();
    saveExecutionPlan($this, $this->draft);
    $this->postJson($this->url.'/lock')->assertOk();
    $this->putJson($url, ['is_primary' => false, 'is_publishable' => true])->assertUnprocessable()
        ->assertJsonValidationErrors(['is_primary']);
    expect($result->fresh()->is_primary)->toBeTrue()->and($result->fresh()->is_publishable)->toBeFalse();
    $this->putJson($url, ['is_publishable' => true])->assertOk();
    expect($result->fresh()->is_publishable)->toBeTrue()
        ->and($this->contracts->requireForRun($this->study, $this->version)['primary_outcome_key'])->toBe('second');
});
