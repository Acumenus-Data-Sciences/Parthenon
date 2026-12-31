<?php

declare(strict_types=1);

namespace App\Services\Studies\Gates;

use App\Contracts\TenantResolverInterface;
use App\Enums\GateStage;
use App\Enums\GateStatus;
use App\Models\App\StudyRun;
use App\Models\App\StudyRunItem;
use App\Services\Studies\Runs\RunEstimationEvidence;
use App\Services\Studies\Runs\RunEvidenceMismatch;
use App\Services\StudyDesign\StudyExecutionContract;
use Illuminate\Validation\ValidationException;

/**
 * Reads protected, server-produced inputs only. The dispatcher owns execution
 * reservations and the generation of each completed item's aggregate manifest.
 * An incomplete item never becomes an overridable scientific failure.
 */
final readonly class RunGateEvidence
{
    public function __construct(
        private StudyExecutionContract $contracts,
        private TenantResolverInterface $tenants,
        private RunEstimationEvidence $estimates,
    ) {}

    public function assertTenant(StudyRun $run): void
    {
        abort_unless(($run->manifest_json['tenant_id'] ?? null) === $this->tenants->currentId(), 404);
    }

    /**
     * @return array{status: GateStatus, metrics: array<string, mixed>, thresholds: array<string, mixed>, references: array<string, mixed>}
     */
    public function resolve(StudyRun $run, RunGateKey $key): array
    {
        $this->assertTenant($run);
        $contract = $this->contracts->requireForRun($run->study()->firstOrFail(), $run->designVersion()->firstOrFail());
        $manifest = $run->manifest_json;
        $this->requireEvidence(
            $this->contracts->digest($contract) === $run->execution_contract_sha256
            && ($manifest['execution_contract_sha256'] ?? null) === $run->execution_contract_sha256
            && $this->contracts->digest($manifest) === $run->input_digest
            && ($contract['site_mode'] === 'single_source'
                ? $key->scope === 'local'
                : ($key->scope === 'site' && in_array($key->siteId, $contract['required_site_ids'], true))
                    || ($key->scope === 'pooled' && $key->isReview()))
        );
        $sources = $this->sources($manifest['sources'] ?? null, $contract);

        $references = [
            'input_digest' => $run->input_digest,
            'execution_contract_sha256' => $run->execution_contract_sha256,
            'study_design_version_id' => $run->study_design_version_id,
        ];
        $thresholds = match ($key->stage) {
            GateStage::CohortDiagnostics => ['min_subjects' => 1],
            GateStage::DataQuality => ['max_severe_failed_checks' => 0],
            GateStage::StudyDiagnostics => $contract['s5'],
            GateStage::EstimationCalibration => $contract['s6'],
            default => [],
        };
        $metrics = [];
        if (($manifest['local_version'] ?? null) === 1 && $key->scope === 'local' && $key->key === 'default'
            && in_array($key->stage, [GateStage::StudyDiagnostics, GateStage::EstimationCalibration], true)) {
            return $this->summary($run, $key->stage, $contract, $thresholds, $references);
        }
        if ($key->stage === GateStage::Phenotype) {
            foreach (['phenotype_digest', 'compiled_sql_digest'] as $field) {
                $this->requireEvidence($this->isDigest($manifest[$field] ?? null));
                $references[$field] = $manifest[$field];
            }
        } elseif ($key->stage !== GateStage::Design) {
            $item = $this->completedItem($run, $key);
            if ($key->scope !== 'pooled') {
                $source = $sources[$key->siteId ?? 0];
                $this->requireEvidence($source['source_id'] === $item->source_id
                    && $source['source_release_id'] === $item->source_release_id);
            }
            $references += ['item_id' => $item->id, 'result_digest' => $item->result_digest]
                + array_filter($item->only(['cohort_generation_id', 'dqd_run_id', 'analysis_execution_id', 'study_execution_id']))
                + array_intersect_key($item->expected_input_json, array_flip(['diagnostics_gate_id', 'calibration_gate_ids']));
            $metrics = $this->aggregate($run, $key, $item, $contract);
        }

        if ($key->stage === GateStage::StudyDiagnostics && isset($metrics['eligible_outcome_ids'])) {
            // The shared evaluator has already applied the locked limits per outcome.
            $failed = $metrics['eligible_outcome_ids'] === [];
            $result = [
                'status' => $failed ? GateStatus::Failed : GateStatus::Passed,
                'reasons' => $failed ? array_merge(...array_column($metrics['outcome_diagnostics'], 'reasons')) : [],
            ];
        } else {
            $result = GateThresholdEvaluator::evaluate($key->stage, $metrics, $thresholds);
            $this->requireEvidence($key->isReview() || $result['complete']);
        }

        return [
            'status' => $result['status'], 'metrics' => $metrics + ['reasons' => $result['reasons']],
            'thresholds' => $thresholds, 'references' => $references,
        ];
    }

    /**
     * @param  array<string, mixed>  $contract
     * @return array<int, array<string, mixed>>
     */
    private function sources(mixed $sources, array $contract): array
    {
        $expected = array_column($contract['bindings']['sites'], 'source_id', 'site_id');
        $this->requireEvidence(is_array($sources) && array_is_list($sources)
            && count($sources) === max(1, count($expected)));
        $bySite = [];
        foreach ($sources as $source) {
            $site = $source['site_id'] ?? null;
            $this->requireEvidence(is_int($source['source_id'] ?? null) && $source['source_id'] > 0
                && is_int($source['source_release_id'] ?? null) && $source['source_release_id'] > 0
                && is_string($source['release_key'] ?? null) && trim($source['release_key']) !== ''
                && is_string($source['vocabulary_version'] ?? null) && trim($source['vocabulary_version']) !== ''
                && ($expected === [] ? $site === null : is_int($site) && ($expected[$site] ?? null) === $source['source_id'])
                && ! isset($bySite[$site ?? 0]));
            $bySite[$site ?? 0] = $source;
        }

        return $bySite;
    }

    private function completedItem(StudyRun $run, RunGateKey $key): StudyRunItem
    {
        $item = $run->items()->where('study_id', $run->study_id)->where('stage', $key->stage->value)
            ->where('scope', $key->scope)->where('site_id', $key->siteId)->where('item_key', $key->key)
            ->sharedLock()->first();
        $this->requireEvidence($item !== null && $item->state === 'completed'
            && is_array($item->result_manifest_json) && ($item->result_manifest_json['status'] ?? null) === 'completed'
            && ! isset($item->result_manifest_json['error'])
            && $this->contracts->digest($item->result_manifest_json) === $item->result_digest
            && $this->contracts->digest($item->expected_input_json) === $item->input_digest
            && ($item->expected_input_json['run_input_digest'] ?? null) === $run->input_digest
        );

        if (($run->manifest_json['local_version'] ?? null) === 1 && $key->stage === GateStage::StudyDiagnostics) {
            try {
                $this->estimates->verifyExecution($item);
            } catch (RunEvidenceMismatch) {
                throw ValidationException::withMessages(['evidence' => 'The reserved execution no longer matches the recorded gate.']);
            }
        }

        return $item;
    }

    /**
     * Derive the stage summary from every declared contrast, including failures.
     * A failed secondary stays blinded. Every S5-eligible contrast needs S6.
     *
     * @param  array<string, mixed>  $contract
     * @param  array<string, mixed>  $thresholds
     * @param  array<string, mixed>  $references
     * @return array{status: GateStatus, metrics: array<string, mixed>, thresholds: array<string, mixed>, references: array<string, mixed>}
     */
    private function summary(StudyRun $run, GateStage $stage, array $contract, array $thresholds, array $references): array
    {
        $calibrating = $stage === GateStage::EstimationCalibration;
        $primary = $contract['primary_contrast_key'];
        $ids = $passed = $failed = $excluded = $diagnostics = [];
        foreach ($contract['contrasts'] as $contrast) {
            $name = $contrast['key'];
            $key = 'contrast:'.$contrast['study_analysis_id'];
            if ($calibrating) {
                $s5 = new RunGateKey(GateStage::StudyDiagnostics, $key);
                $prior = $s5->history($run)->first();
                $this->requireEvidence($prior !== null && $prior->decision === 'auto');
                $diagnostics[$name] = $prior->getAttribute('metrics_json')['outcome_diagnostics'] ?? null;
                if ($prior->status === GateStatus::Failed) {
                    $this->requireEvidence($name !== $primary);
                    $excluded[$name] = $prior->id;

                    continue;
                }
                $this->passedGateId($run, $s5);
            }
            $detail = new RunGateKey($stage, $key);
            $item = $this->completedItem($run, $detail);
            $gate = $detail->history($run)->first();
            $this->requireEvidence($gate !== null && $gate->decision === 'auto'
                && in_array($gate->status, [GateStatus::Passed, GateStatus::Failed], true)
                && ($gate->evidence_json['input_digest'] ?? null) === $run->input_digest
                && ($gate->evidence_json['item_id'] ?? null) === $item->id
                && ($gate->evidence_json['result_digest'] ?? null) === $item->result_digest);
            $ids[$name] = $gate->id;
            if (! $calibrating) {
                $diagnostics[$name] = $gate->getAttribute('metrics_json')['outcome_diagnostics'] ?? null;
            }
            if ($gate->status === GateStatus::Passed) {
                $passed[] = $name;
            } else {
                $failed[] = $name;
            }
        }
        $this->requireEvidence(isset($ids[$primary]) && $run->items()->where('stage', $stage->value)->count() === count($ids));
        $clears = in_array($primary, $passed, true) && (! $calibrating || $failed === []);
        $blinded = $clears ? ($calibrating ? array_keys($excluded) : $failed) : array_column($contract['contrasts'], 'key');

        $blindedOutcomes = [];
        foreach ($diagnostics as $name => $rows) {
            $this->requireEvidence(is_array($rows) && $rows !== []);
            foreach ($rows as $row) {
                $this->requireEvidence(isset($row['status'], $row['outcome_key']));
                if (! $clears || $row['status'] !== GateStatus::Passed->value) {
                    $blindedOutcomes[$name][] = $row['outcome_key'];
                }
            }
        }

        return [
            'status' => $clears ? GateStatus::Passed : GateStatus::Failed,
            'metrics' => [
                'primary_contrast_key' => $primary, 'primary_outcome_key' => $contract['primary_outcome_key'],
                'passed' => $passed, 'failed' => $failed, 'blinded' => $blinded, 'blinded_outcomes' => $blindedOutcomes,
            ],
            'thresholds' => $thresholds,
            'references' => $references + ['contrast_gate_ids' => $ids, 'excluded_s5_gate_ids' => $excluded],
        ];
    }

    /**
     * Only gate diagnostics and protected references enter the ledger.
     *
     * @param  array<string, mixed>  $contract
     * @return array<string, mixed>
     */
    private function aggregate(StudyRun $run, RunGateKey $key, StudyRunItem $item, array $contract): array
    {
        $inputs = $item->expected_input_json;
        $result = $item->result_manifest_json;
        if ($key->stage === GateStage::CohortDiagnostics) {
            $role = $inputs['role'] ?? null;
            $id = $inputs['cohort_definition_id'] ?? null;
            $this->requireEvidence($item->cohort_generation_id !== null && is_int($id) && $id > 0 && ($role === 'optional_stratum'
                ? ! in_array($id, array_column($contract['bindings']['cohorts'], 'cohort_definition_id'), true)
                : collect($contract['bindings']['cohorts'])->contains(
                    fn ($c) => $c['role'] === $role && $c['cohort_definition_id'] === $id
                )));
            $metrics = ['role' => $role, 'cohort_definition_id' => $id, 'distinct_persons' => $result['distinct_persons'] ?? null];
            if ($role === 'optional_stratum' && $metrics['distinct_persons'] === 0) {
                $metrics['empty_reason'] = $result['empty_reason'] ?? null;
            }

            return $metrics;
        }

        if ($key->stage === GateStage::DataQuality) {
            $this->requireEvidence($item->dqd_run_id !== null);

            return $this->quality($inputs['check_ids'] ?? null, $result['checks'] ?? null);
        }

        if ($key->stage === GateStage::Publication) {
            $this->requireCalibration($run, $contract, $inputs['calibration_gate_ids'] ?? null);
            $this->requireEvidence(is_int($result['manuscript_revision_id'] ?? null) && $result['manuscript_revision_id'] > 0
                && $this->isDigest($result['manuscript_digest'] ?? null) && $this->isDigest($result['package_digest'] ?? null));

            return array_intersect_key($result, array_flip(['manuscript_revision_id', 'manuscript_digest', 'package_digest']));
        }

        $this->requireEvidence($item->study_analysis_id !== null && $key->key === 'contrast:'.$item->study_analysis_id
            && in_array($item->study_analysis_id, array_column($contract['contrasts'], 'study_analysis_id'), true));
        if ($key->stage === GateStage::StudyDiagnostics) {
            $this->requireEvidence($key->scope === 'site' ? $item->study_execution_id !== null : $item->analysis_execution_id !== null);

            $local = ($run->manifest_json['local_version'] ?? null) === 1;
            if (! $local && ! array_key_exists('outcome_diagnostics', $result)) {
                // An older scalar manifest can only identify a single locked outcome.
                $ids = array_column($contract['bindings']['analyses'], 'outcome_cohort_ids', 'study_analysis_id');
                $this->requireEvidence(count($ids[$item->study_analysis_id]) === 1);

                return array_intersect_key($result, array_flip(['ps_auc', 'max_smd_after', 'equipoise']));
            }
            try {
                $metrics = $this->estimates->outcomeDiagnostics($contract, $item->study_analysis_id, $result['outcome_diagnostics'] ?? []);
            } catch (RunEvidenceMismatch) {
                throw ValidationException::withMessages(['evidence' => 'The outcome diagnostics do not match the locked analysis or lack primary evidence.']);
            }
            if ($local) {
                $metrics['informative_negative_controls'] = $result['informative_negative_controls'];
            }

            return $metrics;
        }

        $s5 = new RunGateKey(GateStage::StudyDiagnostics, $key->key, $key->scope, $key->siteId);
        $this->requireEvidence($this->passedGateId($run, $s5) === ($inputs['diagnostics_gate_id'] ?? null));
        $calibration = $result['calibration'] ?? null;
        $this->requireEvidence(is_array($calibration)
            && ($this->isDigest($calibration['artifact_digest'] ?? null)
                || (($calibration['status'] ?? null) === 'insufficient_controls' && ! isset($calibration['artifact_digest']))));

        return array_intersect_key($calibration, array_flip(['status', 'informative_negative_controls', 'artifact_digest']));
    }

    /** @param array<string, mixed> $contract */
    private function requireCalibration(StudyRun $run, array $contract, mixed $pinned): void
    {
        if (($run->manifest_json['local_version'] ?? null) === 1) {
            $summary = (new RunGateKey(GateStage::EstimationCalibration))->history($run)->first();
            $this->requireEvidence($summary?->status === GateStatus::Passed && $summary->decision === 'auto'
                && ($summary->evidence_json['input_digest'] ?? null) === $run->input_digest);
        }
        $primary = array_column($contract['contrasts'], 'study_analysis_id', 'key')[$contract['primary_contrast_key']];
        $sites = $contract['required_site_ids'] ?: [null];
        $this->requireEvidence(is_array($pinned) && array_is_list($pinned) && count($pinned) === count($sites));
        foreach ($sites as $site) {
            $key = new RunGateKey(GateStage::EstimationCalibration, 'contrast:'.$primary, $site ? 'site' : 'local', $site);
            $this->requireEvidence(in_array($this->passedGateId($run, $key), $pinned, true));
        }
    }

    private function passedGateId(StudyRun $run, RunGateKey $key): int
    {
        $gate = $key->history($run)->first();
        $this->requireEvidence($gate !== null && $gate->status === GateStatus::Passed && $gate->decision === 'auto');
        $item = $this->completedItem($run, $key);
        $this->requireEvidence(($gate->evidence_json['item_id'] ?? null) === $item->id
            && ($gate->evidence_json['result_digest'] ?? null) === $item->result_digest
            && ($gate->evidence_json['input_digest'] ?? null) === $run->input_digest);
        if ($key->stage === GateStage::EstimationCalibration) {
            $s5 = new RunGateKey(GateStage::StudyDiagnostics, $key->key, $key->scope, $key->siteId);
            $this->requireEvidence($this->passedGateId($run, $s5) === ($gate->evidence_json['diagnostics_gate_id'] ?? null));
        }

        return $gate->id;
    }

    /** @return array{severe_failed_checks: int, completed_checks: int} */
    private function quality(mixed $expected, mixed $checks): array
    {
        $this->requireEvidence(is_array($expected) && array_is_list($expected) && $expected !== []
            && is_array($checks) && array_is_list($checks) && count($checks) === count($expected));
        $remaining = [];
        foreach ($expected as $id) {
            $this->requireEvidence(is_string($id) && trim($id) !== '' && ! isset($remaining[$id]));
            $remaining[$id] = true;
        }
        $severe = 0;
        foreach ($checks as $check) {
            $id = $check['check_id'] ?? null;
            $this->requireEvidence(is_string($id) && isset($remaining[$id])
                && ($check['status'] ?? null) === 'completed'
                && ! isset($check['error']) && ! isset($check['details']['error'])
                && is_bool($check['passed'] ?? null)
                && in_array($check['severity'] ?? null, ['error', 'warning', 'info'], true));
            unset($remaining[$id]);
            if (! $check['passed'] && $check['severity'] === 'error') {
                $severe++;
            }
        }

        return ['severe_failed_checks' => $severe, 'completed_checks' => count($checks)];
    }

    private function isDigest(mixed $value): bool
    {
        return is_string($value) && preg_match('/^[a-f0-9]{64}$/D', $value) === 1;
    }

    /** @phpstan-assert true $valid */
    private function requireEvidence(bool $valid): void
    {
        if (! $valid) {
            throw ValidationException::withMessages([
                'evidence' => 'Complete, matching run evidence is required. An incomplete result cannot be approved or overridden.',
            ]);
        }
    }
}
