<?php

declare(strict_types=1);

namespace App\Services\Studies\Runs;

use App\Enums\ExecutionStatus;
use App\Enums\GateStage;
use App\Models\App\CohortDefinition;
use App\Models\App\CohortGeneration;
use App\Models\App\Source;
use App\Models\App\StudyRun;
use App\Models\App\StudyRunItem;
use App\Services\Analysis\CohortDiagnosticsService;
use App\Services\Cohort\CohortGenerationService;
use App\Services\Cohort\CohortWriteReservation;
use Illuminate\Support\Facades\DB;

final readonly class RunCohortEvidence
{
    public function __construct(
        private LocalRunItems $items,
        private CohortGenerationService $generator,
        private CohortDiagnosticsService $diagnostics,
    ) {}

    public function reserve(StudyRun $run): void
    {
        $source = $run->manifest_json['sources'][0];
        $plan = $run->manifest_json['cohorts'];
        CohortWriteReservation::guard($source['source_id'], array_column($plan, 'cohort_definition_id'), function () use ($run, $source, $plan) {
            foreach ($plan as $input) {
                $id = $input['cohort_definition_id'];
                $generation = CohortGeneration::create([
                    'source_id' => $source['source_id'], 'cohort_definition_id' => $id,
                    'status' => ExecutionStatus::Pending, 'expression_sha256' => $input['definition_sha256'],
                    'cdm_source_release' => $source['release_key'], 'vocabulary_version' => $source['vocabulary_version'],
                ]);
                $this->items->reserve($run, "cohort:$id", $input, ['cohort_generation_id' => $generation->id]);
            }
        }, reserve: true);
    }

    /** @return list<string> */
    public function keys(StudyRun $run, bool $gatedOnly = true): array
    {
        return array_values(array_map(static fn ($c) => 'cohort:'.$c['cohort_definition_id'],
            array_filter($run->manifest_json['cohorts'], static fn ($c) => ! $gatedOnly || $c['role'] !== 'negative_control')));
    }

    /** @return array<string, array<string, mixed>> */
    public function execute(StudyRun $run, Source $source): array
    {
        $observed = [];
        $items = $this->items->exact($run, GateStage::CohortDiagnostics, $this->keys($run, false), false);
        foreach ($items as $key => $item) {
            DB::transaction(fn () => $this->items->assertExecuting($run));
            $input = $item->expected_input_json;
            $definition = CohortDefinition::findOrFail((int) $input['cohort_definition_id']);
            RunEvidenceMismatch::check($item->cohort_generation_id !== null, 'reserved generation ID');
            $generation = $this->generator->generateReserved($definition, $source, $item->cohort_generation_id, $input['sql_digest']);
            RunEvidenceMismatch::check($generation->status === ExecutionStatus::Completed, 'cohort materialization');
            $diagnostics = $this->diagnostics->run($definition, $source);
            $attrition = $diagnostics['inclusion_attrition'] ?? [];
            $counts = array_column($attrition['stages'] ?? [], 'person_count', 'stage');
            RunEvidenceMismatch::check(($diagnostics['cohort_id'] ?? null) === $definition->id
                && ($diagnostics['counts']['distinct_persons'] ?? null) === $generation->person_count
                && ($attrition['entry_recomputed'] ?? null) === true && is_int($counts['qualifying_entry_events'] ?? null)
                && ($counts['final_cohort'] ?? null) === $generation->person_count
                && is_array($diagnostics['index_event_breakdown'] ?? null)
                && is_array($diagnostics['orphan_concepts'] ?? null), 'cohort diagnostics');
            $observed[$key] = [
                'distinct_persons' => $generation->person_count, 'sql_digest' => $input['sql_digest'],
                'diagnostics' => array_intersect_key($diagnostics,
                    array_flip(['counts', 'inclusion_attrition', 'index_event_breakdown', 'orphan_concepts'])),
            ];
            if ($input['role'] === 'optional_stratum' && $generation->person_count === 0) {
                RunEvidenceMismatch::check(trim($input['empty_reason'] ?? '') !== '', 'reason for empty optional stratum');
                $observed[$key]['empty_reason'] = $input['empty_reason'];
            }
        }

        return $observed;
    }

    /** @param array<string, array<string, mixed>>|null $observed */
    public function verify(StudyRun $run, ?array $observed = null): void
    {
        $items = $this->items->exact($run, GateStage::CohortDiagnostics, $this->keys($run, false), $observed === null);
        foreach ($items as $key => $item) {
            $generation = $item->cohortGeneration()->sharedLock()->firstOrFail();
            $this->verifyGeneration($item, $generation);
            $result = $observed === null ? $item->result_manifest_json : ($observed[$key] ?? []);
            RunEvidenceMismatch::check(is_int($generation->person_count) && $generation->person_count >= 0
                && ($result['distinct_persons'] ?? null) === $generation->person_count
                && ($result['sql_digest'] ?? null) === $item->expected_input_json['sql_digest'], 'cohort output');
            if ($observed !== null) {
                $this->items->complete($item, $result);
            }
        }
    }

    private function verifyGeneration(StudyRunItem $item, CohortGeneration $row): void
    {
        $input = $item->expected_input_json;
        RunEvidenceMismatch::check($row->status === ExecutionStatus::Completed && $row->fail_message === null
            && $row->source_id === $item->source_id && $row->cohort_definition_id === $input['cohort_definition_id']
            && $row->expression_sha256 === $input['definition_sha256'] && is_string($row->compiled_sql)
            && hash('sha256', $row->compiled_sql) === $input['sql_digest']
            && $row->vocabulary_version === $input['source']['vocabulary_version']
            && $row->cdm_source_release === $input['source']['release_key']
            && $row->created_at?->getTimestamp() >= $input['run_started_at'] && $row->created_at->lte($item->started_at)
            && $row->started_at?->gte($item->started_at) && $row->completed_at?->gte($row->started_at)
            && $row->completed_at->lte($item->finished_at ?? now()), 'generation provenance');
    }
}
