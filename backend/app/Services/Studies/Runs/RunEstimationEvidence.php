<?php

declare(strict_types=1);

namespace App\Services\Studies\Runs;

use App\Enums\ExecutionStatus;
use App\Enums\GateStage;
use App\Enums\GateStatus;
use App\Models\App\AnalysisExecution;
use App\Models\App\EstimationAnalysis;
use App\Models\App\StudyRunItem;
use App\Services\Studies\Gates\GateThresholdEvaluator;
use App\Support\Hashing\DefinitionHasher;

/** Validate Darkstar's run-specific envelope before it can contribute to a gate. */
final readonly class RunEstimationEvidence
{
    public function __construct(private DefinitionHasher $hash) {}

    /**
     * @param  array<string, mixed>  $design
     * @return 'matching'|'stratification'
     */
    public static function requireAdjustment(array $design): string
    {
        $ps = $design['propensityScore'] ?? [];
        // The designer omits the method for default matching. A supplied
        // null or non-string must never select that default.
        $method = is_array($ps) && array_key_exists('method', $ps) ? $ps['method'] : 'matching';
        $method = is_string($method) ? strtolower($method) : '';
        if ($method === 'iptw') {
            throw new RunEvidenceMismatch('IPTW is not implemented for study runs.');
        }
        if (($ps['enabled'] ?? null) !== true || ! in_array($method, ['matching', 'stratification'], true)) {
            throw new RunEvidenceMismatch('Study runs require propensity-score matching or stratification.');
        }

        return $method;
    }

    public function execution(StudyRunItem $item, ExecutionStatus $status): AnalysisExecution
    {
        $query = $item->analysisExecution();
        $row = ($status === ExecutionStatus::Completed ? $query->sharedLock() : $query->lockForUpdate())->firstOrFail();
        $input = $item->expected_input_json;
        $analysis = $input['analysis'];
        RunEvidenceMismatch::check($row->getAttribute('status') === $status && $row->fail_message === null
            && $row->analysis_type === EstimationAnalysis::class && $row->analysis_id === $analysis['analysis_id']
            && $item->study_analysis_id === $analysis['study_analysis_id'] && $row->source_id === $item->source_id
            && $row->design_sha256 === $analysis['design_sha256']
            && $row->design_sha256 === $this->hash->hashExpression($analysis['design_json'])
            && $row->vocabulary_version === $input['source']['vocabulary_version']
            && $row->cdm_source_release === $input['source']['release_key']
            && $row->created_at?->lte($item->started_at) && $row->created_at->getTimestamp() >= $input['run_started_at']
            && ($status === ExecutionStatus::Pending || ($row->started_at?->gte($item->started_at) && $row->started_at->lte(now())))
            && ($status === ExecutionStatus::Completed || ($row->completed_at === null && $row->result_json === null)),
            'reserved estimation provenance');

        return $row;
    }

    public function verifyExecution(StudyRunItem $item): void
    {
        $row = $this->execution($item, ExecutionStatus::Completed);
        $result = $row->getAttribute('result_json');
        RunEvidenceMismatch::check(is_array($result) && ($result['status'] ?? null) === 'completed'
            && ($result['execution_ref'] ?? null) === $item->input_digest
            && $this->hash->hashExpression($result) === $item->result_manifest_json['execution_result_digest']
            && $row->completed_at?->gte($row->started_at) && $row->completed_at->lte($item->finished_at), 'completed execution digest and timing');
    }

    /**
     * @param  array<string, mixed>  $result
     * @param  array<string, mixed>  $contract
     * @return array<string, mixed>
     */
    public function diagnostics(StudyRunItem $item, array $result, array $contract): array
    {
        RunEvidenceMismatch::check(($result['status'] ?? null) === 'completed' && ! isset($result['error'])
            && ($result['execution_ref'] ?? null) === $item->input_digest, 'estimation response');
        $analysis = $item->expected_input_json['analysis'];
        self::requireAdjustment($analysis['design_json']);
        $outcomes = $analysis['outcome_cohort_ids'];
        $this->indexedRows($result['estimates'] ?? null, $outcomes);
        $diagnostics = $this->outcomeDiagnostics($contract, $analysis['study_analysis_id'], $result['outcome_diagnostics'] ?? []);

        $controls = $this->indexedRows($result['negative_controls'] ?? null, $analysis['design_json']['negativeControlOutcomes'] ?? []);
        $informative = [];
        foreach ($controls as $id => $control) {
            RunEvidenceMismatch::check(array_key_exists('log_rr', $control) && array_key_exists('se_log_rr', $control), 'control measurements');
            $log = $control['log_rr'] === null ? null : RunEvidenceMismatch::number($control['log_rr'], 'control estimate');
            $se = $control['se_log_rr'] === null ? null : RunEvidenceMismatch::number($control['se_log_rr'], 'control error');
            if ($log !== null && $se !== null && $se > 0) {
                $informative[] = ['outcome_id' => $id, 'log_rr' => $log, 'se_log_rr' => $se];
            }
        }

        return $diagnostics + [
            'control_distribution' => $informative,
            'informative_negative_controls' => count($informative),
        ];
    }

    /**
     * Evaluate only the outcomes bound to this analysis at lock. A secondary
     * with incomplete data stays blinded independently of its siblings.
     *
     * @param  array<string, mixed>  $contract
     * @return array{outcome_diagnostics: list<array<string, mixed>>, eligible_outcome_ids: list<int>}
     */
    public function outcomeDiagnostics(array $contract, int $link, mixed $observed): array
    {
        $contrast = array_column($contract['contrasts'], 'key', 'study_analysis_id')[$link];
        $ids = array_column($contract['bindings']['analyses'], 'outcome_cohort_ids', 'study_analysis_id')[$link];
        $keys = array_column($contract['outcomes'], 'key', 'cohort_definition_id');
        $primary = $contrast === $contract['primary_contrast_key'] ? $contract['primary_outcome_key'] : null;
        $rows = $this->indexedRows($observed, $ids, allowMissing: true);
        $diagnostics = $eligible = [];
        foreach ($ids as $id) {
            $row = $rows[$id] ?? [];
            $metrics = ['outcome_id' => $id, 'outcome_key' => $keys[$id]];
            $missing = [];
            foreach (['ps_auc', 'equipoise', 'max_smd_after'] as $field) {
                if (! isset($row[$field])) {
                    $missing[] = $field;

                    continue;
                }
                $metrics[$field] = $field === 'max_smd_after'
                    ? RunEvidenceMismatch::number($row[$field], 'maximum adjusted SMD')
                    : RunEvidenceMismatch::probability($row[$field], $field);
                RunEvidenceMismatch::check($metrics[$field] >= 0, $field);
            }
            $decision = GateThresholdEvaluator::evaluate(GateStage::StudyDiagnostics, $metrics, $contract['s5']);
            RunEvidenceMismatch::check($decision['complete'] || $keys[$id] !== $primary, 'primary outcome diagnostics');
            $diagnostics[] = $metrics + [
                'status' => $decision['complete'] ? $decision['status']->value : 'incomplete',
                'reasons' => $missing === [] ? $decision['reasons'] : ['Missing '.implode(', ', $missing).'.'],
            ];
            if ($decision['status'] === GateStatus::Passed) {
                $eligible[$keys[$id]] = $id;
            }
        }

        return [
            'outcome_diagnostics' => $diagnostics,
            'eligible_outcome_ids' => $primary === null || isset($eligible[$primary]) ? array_values($eligible) : [],
        ];
    }

    /**
     * Rebuild the effective control design from the reserved contrast. Older
     * workers can return a valid execution reference but fit unadjusted controls.
     *
     * @return array<string, mixed>|null
     */
    private function controlDesign(StudyRunItem $item, mixed $observed): ?array
    {
        $design = $item->expected_input_json['analysis']['design_json'];
        $ps = $design['propensityScore'] ?? [];
        $method = self::requireAdjustment($design);
        $model = $design['model']['type'] ?? 'cox';
        if (! is_array($observed) || ! is_string($model)) {
            return null;
        }
        $parameters = match ($method) {
            'matching' => ['caliper' => $ps['matching']['caliper'] ?? .2, 'maxRatio' => $ps['matching']['ratio'] ?? 1],
            'stratification' => ['numberOfStrata' => $ps['stratification']['num_strata']
                ?? $ps['stratification']['numStrata'] ?? $ps['stratification']['strata'] ?? 5],
        };
        $controls = $design['negativeControlOutcomes'] ?? [];
        sort($controls, SORT_NUMERIC);
        $expected = [
            'model_type' => strtolower($model), 'ps_method' => $method, 'ps_parameters' => $parameters,
            'stratified' => true, 'adjusted_control_ids' => $controls,
        ];

        return $this->hash->hashExpression($observed) === $this->hash->hashExpression($expected)
            ? $expected : null;
    }

    /**
     * Keep only typed calibration inputs in protected item storage. A broken
     * calibration cannot erase valid S5 diagnostics, but must block S6.
     *
     * @param  list<int>  $eligibleIds
     * @return array<string, mixed>|null
     */
    public function calibrationArtifact(StudyRunItem $item, mixed $artifact, array $eligibleIds): ?array
    {
        if (! is_array($artifact) || isset($artifact['error']) || ($artifact['execution_ref'] ?? null) !== $item->input_digest
            || ! in_array($artifact['status'] ?? null, ['completed', 'insufficient_controls'], true)
            || ! is_int($artifact['min_negative_controls'] ?? null) || ! is_int($artifact['informative_negative_controls'] ?? null)
            || ! is_array($artifact['calibrated_estimates'] ?? null) || ! array_is_list($artifact['calibrated_estimates'])) {
            return null;
        }

        $retained = array_intersect_key($artifact, array_flip([
            'execution_ref', 'status', 'min_negative_controls', 'informative_negative_controls',
        ]));
        $controlDesign = $this->controlDesign($item, $artifact['control_design'] ?? null);
        if ($controlDesign === null) {
            return null;
        }
        $retained['control_design'] = $controlDesign;
        $retained['calibrated_estimates'] = [];
        $remaining = array_fill_keys($item->expected_input_json['analysis']['outcome_cohort_ids'], true);
        foreach ($artifact['calibrated_estimates'] as $estimate) {
            $id = $estimate['outcome_id'] ?? null;
            if (! is_int($id) || ! isset($remaining[$id])) {
                return null;
            }
            unset($remaining[$id]);
            if (! in_array($id, $eligibleIds, true)) {
                continue; // Never retain an effect for a blinded outcome.
            }
            if (isset($estimate['error']) || ($estimate['calibrated'] ?? null) !== true) {
                return null;
            }
            $row = ['outcome_id' => $estimate['outcome_id'], 'calibrated' => true];
            foreach (['calibrated_hr', 'cal_ci_lower', 'cal_ci_upper', 'calibrated_p'] as $field) {
                $value = $estimate[$field] ?? null;
                if ((! is_int($value) && ! is_float($value)) || ! is_finite((float) $value)) {
                    return null;
                }
                $row[$field] = $value;
            }
            $retained['calibrated_estimates'][] = $row;
        }

        return $retained;
    }

    /**
     * @param  array<int, string>  $keys  S5-eligible definition ID => locked outcome key.
     * @return array{metrics: array<string, mixed>, rows: array<string, array<string, mixed>>}
     */
    public function calibration(StudyRunItem $item, array $keys): array
    {
        $report = $item->result_manifest_json;
        $artifact = $report['calibration_artifact'] ?? null;
        $minimum = $item->expected_input_json['min_informative_negative_controls'];
        $count = $report['informative_negative_controls'];
        RunEvidenceMismatch::check(is_array($artifact) && ($artifact['execution_ref'] ?? null) === $item->input_digest
            && $this->controlDesign($item, $artifact['control_design'] ?? null) !== null
            && ($artifact['min_negative_controls'] ?? null) === $minimum
            && ($artifact['informative_negative_controls'] ?? null) === $count
            && ! isset($artifact['error']), 'calibration for this contrast');
        $metrics = ['informative_negative_controls' => $count];
        if ($count < $minimum) {
            RunEvidenceMismatch::check(($artifact['status'] ?? null) === 'insufficient_controls'
                && ($artifact['calibrated_estimates'] ?? null) === [], 'insufficient controls report');

            return ['metrics' => $metrics + ['status' => 'insufficient_controls'], 'rows' => []];
        }
        RunEvidenceMismatch::check(($artifact['status'] ?? null) === 'completed', 'completed calibration');
        $estimates = $this->indexedRows($artifact['calibrated_estimates'] ?? null, array_keys($keys));
        $rows = [];
        foreach ($estimates as $id => $estimate) {
            $hr = RunEvidenceMismatch::number($estimate['calibrated_hr'] ?? null, 'calibrated effect');
            $lo = RunEvidenceMismatch::number($estimate['cal_ci_lower'] ?? null, 'lower confidence limit');
            $hi = RunEvidenceMismatch::number($estimate['cal_ci_upper'] ?? null, 'upper confidence limit');
            RunEvidenceMismatch::check(($estimate['calibrated'] ?? null) === true && isset($keys[$id])
                && $lo > 0 && $lo <= $hr && $hr <= $hi && $lo < $hi, 'calibrated interval');
            $rows[$keys[$id]] = [
                'outcome_id' => $id, 'calibrated_hr' => $hr, 'cal_ci_lower' => $lo, 'cal_ci_upper' => $hi,
                'calibrated_p' => RunEvidenceMismatch::probability($estimate['calibrated_p'] ?? null, 'calibrated p'),
            ];
        }
        $metrics += ['status' => 'completed', 'artifact_digest' => $this->hash->hashExpression($artifact)];

        return ['metrics' => $metrics, 'rows' => $rows];
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, array<string, mixed>>
     */
    private function indexedRows(mixed $rows, array $ids, bool $allowMissing = false): array
    {
        $expected = array_fill_keys($ids, true);
        RunEvidenceMismatch::check(is_array($rows) && array_is_list($rows)
            && ($allowMissing || count($rows) === count($expected)) && count($ids) === count($expected), 'outcome set');
        $found = [];
        foreach ($rows as $row) {
            $id = $row['outcome_id'] ?? null;
            RunEvidenceMismatch::check(is_int($id) && isset($expected[$id]) && ! isset($row['error']), 'unique outcome ID');
            $found[$id] = $row;
            unset($expected[$id]);
        }
        ksort($found);

        return $found;
    }
}
