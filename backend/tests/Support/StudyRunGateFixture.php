<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Contracts\TenantResolverInterface;
use App\Enums\GateStage;
use App\Models\App\CohortDefinition;
use App\Models\App\CohortGeneration;
use App\Models\App\EstimationAnalysis;
use App\Models\App\Source;
use App\Models\App\SourceRelease;
use App\Models\App\Study;
use App\Models\App\StudyAnalysis;
use App\Models\App\StudyCohort;
use App\Models\App\StudyDesignAsset;
use App\Models\App\StudyDesignVersion;
use App\Models\App\StudyExecution;
use App\Models\App\StudyRun;
use App\Models\App\StudyRunItem;
use App\Models\App\StudySite;
use App\Models\User;
use App\Services\Studies\Gates\RunGateKey;
use App\Services\Studies\Gates\StudyRunGateService;
use App\Support\Hashing\DefinitionHasher;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/** Synthetic study built through the real import, accept and design-lock endpoints. */
final class StudyRunGateFixture
{
    public User $creator;

    public User $pi;

    public User $statistician;

    public Study $study;

    public StudyAnalysis $link;

    public StudyDesignVersion $version;

    public array $cohorts = [];

    public array $sites = [];

    public array $sources = [];

    public function __construct(TestCase $test, array $limits = [], int $siteCount = 0, ?\Closure $configure = null)
    {
        config(['studies.gating_enabled' => true]);
        Storage::fake('local');
        foreach (['studies.view', 'studies.create', 'studies.edit'] as $name) {
            Permission::findOrCreate($name, 'web');
        }
        $this->creator = User::factory()->create()->givePermissionTo(['studies.view', 'studies.create', 'studies.edit']);
        $this->pi = User::factory()->create()->givePermissionTo(['studies.view', 'studies.edit']);
        $this->statistician = User::factory()->create()->givePermissionTo(['studies.view', 'studies.edit']);
        $test->actingAs($this->creator);
        $this->study = Study::factory()->create([
            'study_type' => 'estimation', 'created_by' => $this->creator->id,
            'principal_investigator_id' => $this->pi->id, 'lead_statistician_id' => $this->statistician->id,
        ]);
        $study = ['study_id' => $this->study->id];
        for ($i = 0; $i < $siteCount; $i++) {
            $this->sites[] = StudySite::create($study + ['source_id' => Source::factory()->create()->id, 'status' => 'irb_approved']);
        }
        foreach ($this->sites ?: [null] as $site) {
            $release = SourceRelease::factory()->create(['source_id' => $site?->source_id ?? Source::factory()->create()->id]);
            $this->sources[$site?->id ?? 0] = [
                'site_id' => $site?->id, 'source_id' => $release->source_id, 'source_release_id' => $release->id,
                'release_key' => $release->release_key, 'vocabulary_version' => $release->vocabulary_version,
            ];
        }
        foreach (['target', 'comparator', 'outcome'] as $index => $role) {
            $cohort = CohortDefinition::create([
                'name' => "Synthetic $role", 'author_id' => $this->creator->id,
                'expression_json' => ['ConceptSets' => [$index + 1]],
            ]);
            StudyCohort::create($study + [
                'cohort_definition_id' => $cohort->id, 'role' => $role, 'label' => $cohort->name, 'sort_order' => $index,
            ]);
            $this->cohorts[$role] = $cohort->id;
        }
        $analysis = EstimationAnalysis::create([
            'name' => 'Synthetic contrast', 'author_id' => $this->creator->id,
            'design_json' => [
                'targetCohortId' => $this->cohorts['target'], 'comparatorCohortId' => $this->cohorts['comparator'],
                'outcomeCohortIds' => [$this->cohorts['outcome']],
            ],
        ]);
        $this->link = StudyAnalysis::create($study + ['analysis_type' => EstimationAnalysis::class, 'analysis_id' => $analysis->id]);
        if ($configure !== null) {
            $limits += $configure($this, $analysis);
        }
        $url = "/api/v1/studies/{$this->study->slug}/design-sessions";
        $session = $test->postJson($url)->assertCreated()->json('data.id');
        $version = $test->postJson("$url/$session/import-existing")->assertCreated()->json('data.id');
        $url .= "/$session/versions/$version";
        StudyDesignAsset::create([
            'session_id' => $session, 'version_id' => $version, 'asset_type' => 'feasibility_result',
            'verification_status' => 'verified',
        ]);
        $test->postJson("$url/accept")->assertOk();
        $this->version = StudyDesignVersion::findOrFail($version);
        $spec = $this->version->normalized_spec_json;
        $spec['validation_plan']['execution_contract'] = $limits + [
            'version' => 1, 'primaries_reviewed' => true, 'primary_contrast_key' => 'trial', 'primary_outcome_key' => 'endpoint',
            'contrasts' => [['key' => 'trial', 'study_analysis_id' => $this->link->id]],
            'outcomes' => [['key' => 'endpoint', 'cohort_definition_id' => $this->cohorts['outcome']]],
            'secondary_hypotheses' => [], 'site_mode' => $siteCount ? 'federated' : 'single_source',
            'required_site_ids' => array_column($this->sites, 'id'), 'cross_site_rule' => 'all_required_sites',
        ];
        $test->putJson($url, ['normalized_spec_json' => $spec])->assertOk();
        $test->postJson("$url/lock")->assertOk();
        $this->version->refresh();
    }

    public function run(GateStage $stage = GateStage::Design, array $manifest = [], array $changes = []): StudyRun
    {
        $digest = $this->version->provenance_json['execution_contract_sha256'];
        $manifest += [
            'tenant_id' => app(TenantResolverInterface::class)->currentId(),
            'sources' => array_values($this->sources),
            'execution_contract_sha256' => $digest,
            'phenotype_digest' => hash('sha256', 'phenotypes'), 'compiled_sql_digest' => hash('sha256', 'compiled'),
        ];

        return StudyRun::create($changes + [
            'study_id' => $this->study->id, 'study_design_session_id' => $this->version->session_id,
            'study_design_version_id' => $this->version->id, 'actor_id' => $this->creator->id,
            'idempotency_key' => (string) Str::uuid(), 'input_digest' => $this->digest($manifest),
            'execution_contract_sha256' => $digest, 'manifest_json' => $manifest,
            'state' => 'running', 'stage' => $stage->value,
        ])->refresh();
    }

    public function item(StudyRun $run, RunGateKey $key, array $result, array $inputs = [], array $changes = []): StudyRunItem
    {
        $inputs += ['run_input_digest' => $run->input_digest];
        $result += ['status' => 'completed'];
        $source = $this->sources[$key->siteId ?? 0] ?? [];
        $sourceId = $source['source_id'] ?? null;
        if ($key->stage === GateStage::CohortDiagnostics) {
            $changes += ['cohort_generation_id' => CohortGeneration::create([
                'cohort_definition_id' => $inputs['cohort_definition_id'], 'source_id' => $sourceId,
                'status' => 'completed', 'person_count' => $result['distinct_persons'] ?? null,
            ])->id];
        } elseif ($key->stage === GateStage::DataQuality) {
            $changes += ['dqd_run_id' => (string) Str::uuid()];
        } elseif ($key->stage === GateStage::StudyDiagnostics && $key->siteId !== null) {
            $changes += ['study_execution_id' => StudyExecution::create([
                'study_id' => $run->study_id, 'study_analysis_id' => $this->link->id, 'status' => 'completed',
                'site_id' => $key->siteId, 'submitted_by' => $this->creator->id,
            ])->id];
        } elseif ($key->stage === GateStage::StudyDiagnostics) {
            $changes += ['analysis_execution_id' => DB::table('analysis_executions')->insertGetId([
                'analysis_type' => $this->link->analysis_type, 'analysis_id' => $this->link->analysis_id,
                'source_id' => $sourceId, 'status' => 'completed',
            ])];
        }

        return StudyRunItem::create($changes + [
            'study_id' => $run->study_id, 'study_run_id' => $run->id, 'stage' => $key->stage->value,
            'scope' => $key->scope, 'site_id' => $key->siteId, 'item_key' => $key->key, 'state' => 'completed',
            'source_id' => $sourceId, 'source_release_id' => $source['source_release_id'] ?? null,
            'study_analysis_id' => $this->link->id, 'analysis_type' => $this->link->analysis_type,
            'analysis_id' => $this->link->analysis_id,
            'input_digest' => $this->digest($inputs), 'expected_input_json' => $inputs,
            'result_digest' => $this->digest($result), 'result_manifest_json' => $result,
        ]);
    }

    public function calibrate(StudyRun $run, ?int $siteId = null): int
    {
        $service = app(StudyRunGateService::class);
        $contrast = 'contrast:'.$this->link->id;
        $scope = $siteId === null ? 'local' : 'site';
        $diagnostics = new RunGateKey(GateStage::StudyDiagnostics, $contrast, $scope, $siteId);
        $run->refresh()->update(['stage' => $diagnostics->stage->value]);
        $this->item($run, $diagnostics, ['ps_auc' => 0.7, 'max_smd_after' => 0.05, 'equipoise' => 0.6]);
        $s5 = $service->evaluate($run, $diagnostics, $run->revision);
        $calibration = new RunGateKey(GateStage::EstimationCalibration, $contrast, $scope, $siteId);
        $run->refresh()->update(['stage' => $calibration->stage->value]);
        $this->item($run, $calibration, ['calibration' => [
            'status' => 'completed', 'informative_negative_controls' => 25, 'artifact_digest' => hash('sha256', 'report'),
        ]], ['diagnostics_gate_id' => $s5->id]);
        $s6 = $service->evaluate($run, $calibration, $run->revision);
        $run->refresh()->update(['stage' => GateStage::Publication->value]);

        return $s6->id;
    }

    public function url(StudyRun $run): string
    {
        return "/api/v1/studies/{$this->study->slug}/runs/{$run->id}/gates";
    }

    private function digest(array $data): string
    {
        return app(DefinitionHasher::class)->hashExpression($data);
    }
}
