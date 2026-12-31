<?php

declare(strict_types=1);

namespace App\Services\Studies\Runs;

use App\Enums\ExecutionStatus;
use App\Enums\GateStage;
use App\Enums\GateStatus;
use App\Models\App\AnalysisExecution;
use App\Models\App\EstimationAnalysis;
use App\Models\App\StudyRun;
use App\Models\App\StudyRunItem;
use App\Services\Analysis\EstimationService;
use App\Services\Studies\Gates\RunGateKey;
use App\Services\Studies\Gates\StudyRunGateService;
use App\Support\Hashing\DefinitionHasher;
use Illuminate\Support\Facades\DB;

/** Local S5 dispatch and S6 consumption. No search by latest status or representative contrast. */
final readonly class RunEstimationService
{
    public function __construct(
        private LocalRunItems $items,
        private LocalStudyRunManifest $manifest,
        private EstimationService $estimation,
        private RunEstimationEvidence $evidence,
        private StudyRunGateService $gates,
        private DefinitionHasher $hash,
    ) {}

    public function reserve(StudyRun $run): void
    {
        $source = $run->manifest_json['sources'][0];
        $contract = $run->manifest_json['execution_contract'];
        $contrasts = array_column($contract['contrasts'], 'key', 'study_analysis_id');
        foreach ($contract['bindings']['analyses'] as $analysis) {
            $link = $analysis['study_analysis_id'];
            $identity = ['analysis_type' => EstimationAnalysis::class, 'analysis_id' => $analysis['analysis_id']];
            $execution = AnalysisExecution::create($identity + [
                'source_id' => $source['source_id'], 'status' => ExecutionStatus::Pending,
                'design_sha256' => $analysis['design_sha256'], 'cdm_source_release' => $source['release_key'],
                'vocabulary_version' => $source['vocabulary_version'],
            ]);
            $this->items->reserve($run, "contrast:$link", [
                'contrast_key' => $contrasts[$link], 'analysis' => $analysis,
                'min_informative_negative_controls' => $contract['s6']['min_informative_negative_controls'],
            ], $identity + ['study_analysis_id' => $link, 'analysis_execution_id' => $execution->id]);
        }
    }

    /** @return list<string> */
    public function keys(StudyRun $run): array
    {
        return array_values(array_map(static fn ($c) => 'contrast:'.$c['study_analysis_id'],
            $run->manifest_json['execution_contract']['contrasts']));
    }

    /** @return array<string, array<string, mixed>> */
    public function execute(StudyRun $run): array
    {
        $results = [];
        foreach ($this->items->exact($run, GateStage::StudyDiagnostics, $this->keys($run), false) as $key => $item) {
            $source = DB::transaction(function () use ($run, $item) {
                $this->items->assertExecuting($run);
                $source = $this->manifest->verify($run);
                $execution = $this->evidence->execution($item, ExecutionStatus::Pending);
                RunEvidenceMismatch::check($execution->started_at === null && $execution->update([
                    'status' => ExecutionStatus::Running, 'started_at' => now(),
                ]), 'unclaimed execution');

                return $source;
            });

            $results[$key] = $this->estimation->executeReserved($item, $source);
            $this->evidence->diagnostics($item, $results[$key], $run->manifest_json['execution_contract']);
        }

        return $results;
    }

    /** @param array<string, array<string, mixed>> $results */
    public function complete(StudyRun $run, array $results): void
    {
        $contract = $run->manifest_json['execution_contract'];
        $items = $this->items->exact($run, GateStage::StudyDiagnostics, $this->keys($run), false);
        RunEvidenceMismatch::check(count($results) === count($items), 'contrast results');
        $metrics = $passed = [];
        foreach ($items as $key => $item) {
            $metrics[$key] = $this->evidence->diagnostics($item, $results[$key] ?? [], $contract);
            $passed[$item->expected_input_json['contrast_key']] = $metrics[$key]['eligible_outcome_ids'] !== [];
        }

        foreach ($items as $key => $item) {
            $contrast = $item->expected_input_json['contrast_key'];
            $execution = $this->evidence->execution($item, ExecutionStatus::Running);
            // Legacy analysis readers may see this record. Only persist the
            // allowlisted diagnostics and an integrity reference on that surface.
            $blinded = [
                'status' => 'completed', 'blinded' => true, 'execution_ref' => $item->input_digest,
                'diagnostics' => $metrics[$key], 'response_digest' => $this->hash->hashExpression($results[$key]),
            ];
            RunEvidenceMismatch::check($execution->update([
                'status' => ExecutionStatus::Completed, 'completed_at' => now(), 'result_json' => $blinded,
            ]), 'execution completion');

            $eligible = $passed[$contract['primary_contrast_key']] && $passed[$contrast];
            $this->items->complete($item, $metrics[$key] + [
                'execution_result_digest' => $this->hash->hashExpression($blinded),
                'calibration_artifact' => $eligible
                    ? $this->evidence->calibrationArtifact($item, $results[$key]['calibration'] ?? null, $metrics[$key]['eligible_outcome_ids'])
                    : null,
            ]);
            $this->result($run, $item, 'diagnostic', null, ['blinded' => true], $metrics[$key]);
        }
        $this->verify($run);
    }

    /** @return array<string, StudyRunItem> */
    public function verify(StudyRun $run): array
    {
        $items = $this->items->exact($run, GateStage::StudyDiagnostics, $this->keys($run));
        foreach ($items as $item) {
            $this->evidence->verifyExecution($item);
        }

        return $items;
    }

    /**
     * S6 reuses only its own S5 parent. Nothing is written until every eligible
     * artifact has been checked. The enclosing transaction includes the gates.
     *
     * @return list<string>
     */
    public function calibrate(StudyRun $run): array
    {
        $contract = $run->manifest_json['execution_contract'];
        $eligible = $blinded = $calibrations = $rows = $gateIds = [];
        $sufficient = true;
        foreach ($this->verify($run) as $key => $item) {
            $contrast = $item->expected_input_json['contrast_key'];
            $s5 = new RunGateKey(GateStage::StudyDiagnostics, $key);
            $decision = $this->gates->find($run, $s5);
            RunEvidenceMismatch::check($decision !== null && $decision->decision === 'auto', 'S5 decision');
            $gateIds[$contrast] = $decision->id;
            $assessment = $this->evidence->outcomeDiagnostics($contract, $item->expected_input_json['analysis']['study_analysis_id'],
                $item->result_manifest_json['outcome_diagnostics'] ?? []);
            $ids = $assessment['eligible_outcome_ids'];
            RunEvidenceMismatch::check(($decision->getAttribute('metrics_json')['eligible_outcome_ids'] ?? null) === $ids
                && $decision->status === ($ids === [] ? GateStatus::Failed : GateStatus::Passed), 'S5 outcome eligibility');
            $outcomes = [];
            foreach ($assessment['outcome_diagnostics'] as $row) {
                if (in_array($row['outcome_id'], $ids, true)) {
                    $outcomes[$row['outcome_id']] = $row['outcome_key'];
                } else {
                    $blinded[$contrast][$row['outcome_key']] = true;
                }
            }
            if ($ids === []) {
                continue;
            }
            $this->gates->assertMayRun($run, $s5);
            $calibration = $this->evidence->calibration($item, $outcomes);
            $sufficient = $sufficient && $calibration['metrics']['status'] === 'completed';
            $calibrations[$contrast] = $calibration['metrics'];
            $rows[$contrast] = $calibration['rows'];
            $eligible[$contrast] = $item;
        }

        RunEvidenceMismatch::check(isset($eligible[$contract['primary_contrast_key']]), 'primary contrast cleared S5');
        $adjusted = $sufficient ? RunCalibrationFamily::adjust($contract, $rows, $blinded) : [];
        $family = $this->hash->hashExpression([$run->input_digest, $gateIds, $calibrations, $adjusted]);

        $keys = [];
        foreach ($eligible as $contrast => $item) {
            $keys[] = $item->item_key;
            $child = $this->items->reserve($run, $item->item_key, [
                'diagnostics_gate_id' => $gateIds[$contrast], 'diagnostics_item_id' => $item->id,
                'parent_execution_id' => $item->analysis_execution_id, 'parent_result_digest' => $item->result_digest,
            ], [
                'study_analysis_id' => $item->study_analysis_id, 'analysis_type' => $item->analysis_type,
                'analysis_id' => $item->analysis_id,
            ]);
            $resultIds = [];
            foreach ($adjusted[$contrast] ?? [] as $outcome => $estimate) {
                // The S5 reservation owns the typed execution FK. Preserve
                // the S6 item and family link in the new immutable result.
                $resultIds[] = $this->result($run, $item, 'effect_estimate', $outcome, $estimate, [
                    'calibration_item_id' => $child->id, 'diagnostics_gate_id' => $gateIds[$contrast],
                    'family_digest' => $family, 'secondary_family_size' => count($contract['secondary_hypotheses']),
                ]);
            }
            $this->items->complete($child, [
                'calibration' => $calibrations[$contrast], 'family_digest' => $family, 'result_ids' => $resultIds,
            ]);
        }
        $this->items->exact($run, GateStage::EstimationCalibration, $keys);

        return $keys;
    }

    /**
     * @param  array<string, mixed>  $summary
     * @param  array<string, mixed>  $diagnostics
     */
    private function result(StudyRun $run, StudyRunItem $item, string $type, ?string $outcome, array $summary, array $diagnostics): int
    {
        $contract = $run->manifest_json['execution_contract'];
        $contrast = $item->expected_input_json['contrast_key'];
        $payload = [
            'study_id' => $run->study_id, 'study_run_id' => $run->id, 'study_run_item_id' => $item->id,
            'study_design_version_id' => $run->study_design_version_id, 'study_analysis_id' => $item->study_analysis_id,
            'analysis_execution_id' => $item->analysis_execution_id, 'scope' => 'local', 'revision' => 1,
            'result_type' => $type, 'contrast_key' => $contrast, 'outcome_key' => $outcome,
            'is_primary' => $contrast === $contract['primary_contrast_key'] && $outcome === $contract['primary_outcome_key'],
            'is_publishable' => false, 'summary_data' => $summary, 'diagnostics' => $diagnostics,
        ];
        $row = $run->results()->create($payload + ['result_digest' => $this->hash->hashExpression($payload)]);
        RunEvidenceMismatch::check($row->exists, 'persisted result');

        return $row->id;
    }
}
