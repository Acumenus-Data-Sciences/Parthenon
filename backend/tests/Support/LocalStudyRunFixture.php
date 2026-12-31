<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Enums\GateStage;
use App\Enums\GateStatus;
use App\Models\App\CohortDefinition;
use App\Models\App\ConceptSet;
use App\Models\App\EstimationAnalysis;
use App\Models\App\Source;
use App\Models\App\StudyAnalysis;
use App\Models\App\StudyCohort;
use App\Models\App\StudyDesignAsset;
use App\Models\App\StudyRun;
use App\Services\Dqd\Checks\Plausibility\AgeRangeCheck;
use App\Services\Dqd\DqdCheckRegistry;
use App\Services\Studies\Gates\RunGateKey;
use App\Services\Studies\Gates\StudyRunGateService;
use App\Services\Studies\Runs\LocalStudyRunService;
use Closure;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/** Real locked study, SQL generation, diagnostics and DQD on session-local synthetic tables. */
final class LocalStudyRunFixture
{
    public StudyRunGateFixture $design;

    public LocalStudyRunService $runs;

    public StudyRunGateService $gates;

    public Source $source;

    public ?StudyAnalysis $secondary = null;

    public array $requests = [];

    public ?Closure $change = null;

    public int $httpStatus = 200;

    public function __construct(TestCase $test, int $controls = 2, bool $multiple = false, array $limits = [], bool $defaultMinimum = false, ?string $stratumReason = null, ?array $propensityScore = null)
    {
        $this->tables();
        $registry = new DqdCheckRegistry;
        $registry->register(new AgeRangeCheck);
        app()->instance(DqdCheckRegistry::class, $registry);
        Permission::findOrCreate('studies.execute', 'web');
        if (! $defaultMinimum) {
            $limits += ['s6' => ['min_informative_negative_controls' => 2, 'rationale' => 'Small synthetic control panel.']];
        }
        $this->design = new StudyRunGateFixture($test, $limits, configure: function (StudyRunGateFixture $f, EstimationAnalysis $analysis) use ($controls, $multiple, $stratumReason, $propensityScore) {
            $f->creator->givePermissionTo('studies.execute');
            $this->source = Source::findOrFail($f->sources[0]['source_id']);
            $this->source->update(['source_connection' => config('database.default')]);
            foreach (['cdm', 'results', 'vocabulary'] as $type) {
                $this->source->daimons()->create(['daimon_type' => $type, 'table_qualifier' => 'pg_temp', 'priority' => 1]);
            }
            foreach (array_values($f->cohorts) as $i => $id) {
                CohortDefinition::findOrFail($id)->update(['expression_json' => $this->expression($i + 1)]);
            }
            $set = ConceptSet::create([
                'author_id' => $f->creator->id, 'name' => 'Synthetic exposure concepts',
                'expression_json' => $this->expression(1)['conceptSets'][0]['expression'],
            ]);
            $set->items()->create(['concept_id' => 1]);
            $f->study->cohorts()->where('role', 'target')->update(['concept_set_ids' => [$set->id]]);
            $make = fn (int $id) => CohortDefinition::create([
                'author_id' => $f->creator->id, 'name' => "Synthetic endpoint $id", 'expression_json' => $this->expression($id),
            ]);
            if ($stratumReason !== null) {
                $subgroup = $make(501);
                StudyCohort::create([
                    'study_id' => $f->study->id, 'cohort_definition_id' => $subgroup->id,
                    'role' => 'subgroup', 'label' => $subgroup->name, 'sort_order' => 4,
                ]);
                StudyDesignAsset::creating(function (StudyDesignAsset $asset) use ($subgroup, $stratumReason) {
                    if ($asset->role === 'subgroup' && $asset->materialized_id === $subgroup->id) {
                        $asset->draft_payload_json = $asset->draft_payload_json + ['empty_reason' => $stratumReason];
                    }
                });
            }
            $design = $analysis->design_json;
            $design['negativeControlOutcomes'] = [];
            for ($i = 0; $i < $controls; $i++) {
                $design['negativeControlOutcomes'][] = $make(10 + $i)->id;
            }
            $design['propensityScore'] = $propensityScore ?? ['enabled' => true, 'method' => 'matching'];
            $plan = [];
            if ($multiple) {
                $safety = $make(4);
                StudyCohort::create([
                    'study_id' => $f->study->id, 'cohort_definition_id' => $safety->id, 'role' => 'outcome',
                    'label' => $safety->name, 'sort_order' => 3,
                ]);
                $design['outcomeCohortIds'][] = $safety->id;
                $other = EstimationAnalysis::create([
                    'author_id' => $f->creator->id, 'name' => 'Synthetic second contrast',
                    'design_json' => ['model' => ['type' => 'cox', 'timeAtRiskStart' => 14]] + $design,
                ]);
                $this->secondary = StudyAnalysis::create([
                    'study_id' => $f->study->id, 'analysis_type' => EstimationAnalysis::class, 'analysis_id' => $other->id,
                ]);
                $plan = [
                    'contrasts' => [
                        ['key' => 'other', 'study_analysis_id' => $this->secondary->id],
                        ['key' => 'trial', 'study_analysis_id' => $f->link->id],
                    ],
                    'outcomes' => [
                        ['key' => 'safety', 'cohort_definition_id' => $safety->id],
                        ['key' => 'endpoint', 'cohort_definition_id' => $f->cohorts['outcome']],
                    ],
                    'secondary_hypotheses' => [
                        ['contrast_key' => 'trial', 'outcome_key' => 'safety'],
                        ['contrast_key' => 'other', 'outcome_key' => 'endpoint'],
                        ['contrast_key' => 'other', 'outcome_key' => 'safety'],
                    ],
                ];
            }
            $analysis->update(['design_json' => $design]);

            return $plan;
        });
        config(['services.darkstar.url' => 'http://synthetic.invalid']);
        Http::preventStrayRequests();
        Http::fake(['http://synthetic.invalid/analysis/estimation/run' => function (Request $request) {
            $spec = $request->data();
            unset($spec['source']);
            $this->requests[] = $spec;
            $result = $this->response($spec);

            return Http::response($this->change ? ($this->change)($result, $spec) : $result, $this->httpStatus);
        }]);
        $this->runs = app(LocalStudyRunService::class);
        $this->gates = app(StudyRunGateService::class);
    }

    public function start(?string $key = null): StudyRun
    {
        $f = $this->design;

        return $this->runs->start($f->study, $f->version, $this->source, $f->creator, $key ?? (string) Str::uuid());
    }

    public function next(StudyRun $run): StudyRun
    {
        return $this->runs->advance($run, $run->refresh()->revision);
    }

    public function through(GateStage $stage): StudyRun
    {
        $run = $this->start();
        do {
            $current = GateStage::from($run->stage);
            if ($current === $stage) {
                return $run;
            }
            if (in_array($current, [GateStage::Design, GateStage::Phenotype], true)) {
                $gate = $this->gates->find($run, new RunGateKey($current));
                if ($gate->status === GateStatus::Pending) {
                    $this->gates->approve($run, $gate->id, $this->design->pi, $run->revision, (string) Str::uuid());
                }
            }
            $run = $this->next($run);
        } while ($run->stage !== GateStage::Publication->value && $run->finished_at === null);

        return $run;
    }

    private function expression(int $id): array
    {
        return [
            'conceptSets' => [['id' => 1, 'expression' => ['items' => [['concept' => ['CONCEPT_ID' => $id]]]]]],
            'PrimaryCriteria' => ['CriteriaList' => [['ConditionOccurrence' => ['CodesetId' => 1]]]],
        ];
    }

    private function tables(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TEMP TABLE cohort (cohort_definition_id bigint, subject_id bigint, cohort_start_date date, cohort_end_date date);
            CREATE TEMP TABLE concept (concept_id bigint, concept_name text);
            CREATE TEMP TABLE person (person_id bigint, year_of_birth integer);
            CREATE TEMP TABLE observation_period (person_id bigint, observation_period_start_date date, observation_period_end_date date);
            CREATE TEMP TABLE condition_occurrence (person_id bigint, condition_concept_id bigint, condition_start_date date, condition_end_date date);
            CREATE TEMP TABLE visit_occurrence (person_id bigint, visit_concept_id bigint, visit_start_date date, visit_end_date date);
            CREATE TEMP TABLE drug_exposure (person_id bigint, drug_concept_id bigint, drug_exposure_start_date date);
            CREATE TEMP TABLE procedure_occurrence (person_id bigint, procedure_concept_id bigint, procedure_date date);
            CREATE TEMP TABLE measurement (person_id bigint, measurement_concept_id bigint, measurement_date date);
            CREATE TEMP TABLE observation (person_id bigint, observation_concept_id bigint, observation_date date);
            INSERT INTO pg_temp.concept SELECT i, 'Synthetic ' || i FROM generate_series(1, 50) i;
            INSERT INTO pg_temp.person SELECT i, 1984 FROM generate_series(1, 40) i;
            INSERT INTO pg_temp.observation_period SELECT person_id, DATE '2010-01-01', DATE '2025-01-01' FROM pg_temp.person;
            INSERT INTO pg_temp.condition_occurrence
                SELECT person_id, concept_id, DATE '2020-01-01', DATE '2020-01-02'
                FROM pg_temp.person CROSS JOIN pg_temp.concept WHERE concept_id > 2 OR concept_id = (person_id % 2) + 1;
            SQL);
    }

    private function response(array $spec): array
    {
        $reference = $spec['study_run']['execution_ref'];
        $minimum = $spec['study_run']['min_informative_negative_controls'];
        $ids = $spec['cohorts']['outcome_cohort_ids'];
        $other = ($spec['model']['timeAtRiskStart'] ?? null) === 14;
        $controls = array_map(fn ($id) => ['outcome_id' => $id, 'log_rr' => .01, 'se_log_rr' => .1],
            $spec['negative_control_outcomes']);
        $controlIds = $spec['negative_control_outcomes'];
        sort($controlIds);
        $sufficient = count($controls) >= $minimum;

        return [
            'status' => 'completed', 'execution_ref' => $reference,
            'estimates' => array_map(fn ($id) => ['outcome_id' => $id], $ids),
            'outcome_diagnostics' => array_map(fn ($id) => [
                'outcome_id' => $id, 'ps_auc' => .71, 'max_smd_after' => .04, 'equipoise' => .6,
            ], $ids),
            'negative_controls' => $controls,
            'calibration' => [
                'execution_ref' => $reference, 'status' => $sufficient ? 'completed' : 'insufficient_controls',
                'control_design' => [
                    'model_type' => 'cox', 'ps_method' => 'matching',
                    'ps_parameters' => ['caliper' => .2, 'maxRatio' => 1],
                    'stratified' => true, 'adjusted_control_ids' => $controlIds,
                ],
                'informative_negative_controls' => count($controls), 'min_negative_controls' => $minimum,
                'calibrated_estimates' => $sufficient ? array_reverse(array_map(fn ($id) => [
                    'outcome_id' => $id, 'calibrated' => true, 'calibrated_hr' => .8,
                    'cal_ci_lower' => .7, 'cal_ci_upper' => .9,
                    'calibrated_p' => $id === $ids[0] ? ($other ? .03 : .001) : ($other ? .4 : .01),
                    'calibrated_adjusted_p' => .99,
                ], $ids)) : [],
            ],
        ];
    }
}
