<?php

namespace App\Services\Studies\Gates;

use App\Enums\GateStage;
use App\Enums\GateStatus;
use App\Exceptions\GateBlockedException;
use App\Models\App\EstimationAnalysis;
use App\Models\App\Study;
use App\Models\App\StudyAnalysis;
use App\Models\App\StudyGate;
use App\Models\User;
use App\Support\EstimationResultNormalizer;
use Closure;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * The spine of the Abby gate ledger (ADR-0020 Phase 3): auto-evaluates stage
 * gates from computed metrics, records human approvals / justified overrides,
 * and answers whether downstream work may proceed. When gating is disabled the
 * service is inert and never blocks anything.
 */
class StudyGateService
{
    public function gatingEnabled(): bool
    {
        return (bool) config('studies.gating_enabled', false);
    }

    /**
     * Auto-evaluate a stage gate from its computed metrics and persist it.
     *
     * @param  array<string, mixed>  $metrics
     */
    public function evaluate(Study $study, GateStage $stage, array $metrics, string $gateKey = 'default'): StudyGate
    {
        $thresholds = $this->thresholdsFor($stage);
        $result = GateThresholdEvaluator::evaluate($stage, $metrics, $thresholds);

        return $this->writeLegacy($study->id, fn (Study $locked) => $locked->gates()->updateOrCreate(
            ['stage' => $stage->value, 'gate_key' => $gateKey],
            [
                'status' => $result['status'],
                'metrics_json' => $metrics + ['reasons' => $result['reasons']],
                'threshold_json' => $thresholds,
                'decision' => 'auto',
                'decided_by' => null,
                'decided_at' => null,
                'override_rationale' => null,
            ],
        ));
    }

    public function approve(StudyGate $gate, User $user): StudyGate
    {
        return $this->decideLegacy($gate, [
            'status' => GateStatus::Approved,
            'decision' => 'human',
            'decided_by' => $user->id,
            'decided_at' => now(),
        ]);
    }

    public function override(StudyGate $gate, User $user, string $rationale): StudyGate
    {
        $rationale = trim($rationale);
        if ($rationale === '') {
            throw new InvalidArgumentException('A written rationale is required to override a gate.');
        }

        return $this->decideLegacy($gate, [
            'status' => GateStatus::Overridden,
            'decision' => 'human',
            'decided_by' => $user->id,
            'decided_at' => now(),
            'override_rationale' => $rationale,
        ]);
    }

    /** @param array<string, mixed> $decision */
    private function decideLegacy(StudyGate $gate, array $decision): StudyGate
    {
        return $this->writeLegacy($gate->study_id, function (Study $study) use ($gate, $decision) {
            $legacy = $study->gates()->findOrFail($gate->id);
            $legacy->update($decision);

            return $legacy;
        });
    }

    /** @param Closure(Study): StudyGate $write */
    private function writeLegacy(int $studyId, Closure $write): StudyGate
    {
        return DB::transaction(function () use ($studyId, $write) {
            // Serialize with adoption. Inserting the first run takes a key-share
            // lock on this FK parent, so a legacy decision cannot slip past it.
            $study = Study::query()->lockForUpdate()->findOrFail($studyId);
            $this->assertLegacyWritable($study);

            return $write($study);
        });
    }

    private function assertLegacyWritable(Study $study): void
    {
        if ($study->runs()->exists()) {
            throw new ConflictHttpException('Historical gates are read-only. Select a study run.');
        }
    }

    /**
     * Historical decisions never authorize work for a study that has adopted runs.
     */
    public function mayProceed(Study $study, GateStage $stage, string $gateKey = 'default'): bool
    {
        if ($study->runs()->exists()) {
            return false;
        }

        if (! $this->gatingEnabled()) {
            return true;
        }

        $gate = $this->find($study, $stage, $gateKey);

        return $gate !== null && $gate->status->clears();
    }

    /**
     * Enforce a gate at a tool boundary — throws unless the gate has cleared.
     */
    public function assertMayRun(Study $study, GateStage $stage, string $gateKey = 'default'): void
    {
        if ($this->mayProceed($study, $stage, $gateKey)) {
            return;
        }

        $gate = $this->find($study, $stage, $gateKey);
        $metrics = is_array($gate?->metrics_json) ? $gate->metrics_json : [];
        $reasons = is_array($metrics['reasons'] ?? null)
            ? implode(' ', array_map('strval', $metrics['reasons']))
            : '';

        throw new GateBlockedException(
            $stage,
            trim(sprintf('Study gate "%s" has not cleared. %s', $stage->value, $reasons)),
        );
    }

    /**
     * Evaluate the estimation-derived gates (S5 study diagnostics, S6 empirical
     * calibration) across ALL of the study's estimation contrasts.
     *
     * A study may carry several contrasts with very different balance (e.g. a
     * recording-comparable normotensive comparator that balances cleanly
     * alongside a within-disease delay-stratum contrast that is structurally
     * unbalanceable). The single study-level S5 gate therefore PASSES when at
     * least one contrast meets the diagnostic thresholds, and its representative
     * metrics are taken from that cleared contrast (or, when none clears, the
     * least-imbalanced attempt). Per-contrast blinding of the contrasts that do
     * not clear is enforced downstream by EstimationClearance, so one
     * unbalanceable secondary contrast no longer fails the entire study.
     *
     * Previously each contrast was evaluated in turn into the same `default`
     * gate row, so whichever contrast happened to be evaluated last silently
     * clobbered the verdict.
     *
     * @return list<StudyGate>
     */
    public function evaluateStudyEstimationGates(Study $study): array
    {
        $this->assertLegacyWritable($study);
        $study->loadMissing('analyses.analysis');

        $diagThresholds = $this->thresholdsFor(GateStage::StudyDiagnostics);
        $contrasts = [];

        foreach ($study->analyses as $studyAnalysis) {
            if ($studyAnalysis->analysis_type !== EstimationAnalysis::class) {
                continue;
            }

            /** @var EstimationAnalysis|null $analysis */
            $analysis = $studyAnalysis->analysis;
            $execution = $analysis?->executions()
                ->whereDoesntHave('studyRunItem')
                ->where('status', 'completed')
                ->orderByDesc('created_at')
                ->first();

            if ($execution === null || ! is_array($execution->result_json)) {
                continue;
            }

            $normalized = EstimationResultNormalizer::normalize($execution->result_json);
            $ps = is_array($normalized['propensity_score'] ?? null) ? $normalized['propensity_score'] : [];
            $diagMetrics = [
                'ps_auc' => $ps['auc'] ?? null,
                'max_smd_after' => $ps['max_smd_after'] ?? null,
                'equipoise' => $ps['equipoise'] ?? null,
            ];
            $eval = GateThresholdEvaluator::evaluate(GateStage::StudyDiagnostics, $diagMetrics, $diagThresholds);
            $calibration = is_array($normalized['calibration'] ?? null) ? $normalized['calibration'] : [];

            $contrasts[] = [
                'name' => (string) ($analysis->name ?? 'Contrast #'.$studyAnalysis->analysis_id),
                'diag_metrics' => $diagMetrics,
                'cleared' => $eval['status'] === GateStatus::Passed,
                'smd' => is_numeric($diagMetrics['max_smd_after']) ? (float) $diagMetrics['max_smd_after'] : INF,
                'calibration_metrics' => [
                    'status' => $calibration['status'] ?? 'missing',
                    'informative_negative_controls' => $calibration['informative_negative_controls'] ?? 0,
                ],
            ];
        }

        if ($contrasts === []) {
            return [];
        }

        // Representative contrast = a cleared one (least imbalanced), else the
        // least-imbalanced attempt overall.
        usort($contrasts, static fn (array $a, array $b): int => $a['smd'] <=> $b['smd']);
        $cleared = array_values(array_filter($contrasts, static fn (array $c): bool => $c['cleared']));
        $representative = $cleared[0] ?? $contrasts[0];
        $blinded = array_values(array_filter($contrasts, static fn (array $c): bool => ! $c['cleared']));

        $summary = [
            'contrasts_total' => count($contrasts),
            'contrasts_cleared' => count($cleared),
            'cleared_contrast' => $cleared !== [] ? $representative['name'] : null,
            'blinded_contrasts' => array_map(static fn (array $c): string => $c['name'], $blinded),
        ];

        return [
            $this->evaluate($study, GateStage::StudyDiagnostics, $representative['diag_metrics'] + $summary),
            $this->evaluate($study, GateStage::EstimationCalibration, $representative['calibration_metrics'] + $summary),
        ];
    }

    /**
     * Evaluate the estimation-derived gates (S5 study diagnostics, S6 empirical
     * calibration) from a single normalized estimation result. Prefer
     * evaluateStudyEstimationGates() for multi-contrast studies.
     *
     * @param  array<string, mixed>  $resultJson
     * @return list<StudyGate>
     */
    public function evaluateEstimationGates(Study $study, array $resultJson): array
    {
        $ps = is_array($resultJson['propensity_score'] ?? null) ? $resultJson['propensity_score'] : [];
        $gates = [
            $this->evaluate($study, GateStage::StudyDiagnostics, [
                'ps_auc' => $ps['auc'] ?? null,
                'max_smd_after' => $ps['max_smd_after'] ?? null,
                'equipoise' => $ps['equipoise'] ?? null,
            ]),
        ];

        $calibration = is_array($resultJson['calibration'] ?? null) ? $resultJson['calibration'] : null;
        $gates[] = $this->evaluate($study, GateStage::EstimationCalibration, [
            'status' => $calibration['status'] ?? 'missing',
            'informative_negative_controls' => $calibration['informative_negative_controls'] ?? 0,
        ]);

        return $gates;
    }

    /**
     * Blind an estimation result if it belongs to a study whose S5 gate has not
     * cleared. Standalone analyses (no study) and disabled gating pass through.
     *
     * @param  array<string, mixed>  $resultJson
     * @param  class-string  $analysisType
     * @return array<string, mixed>
     */
    public function blindEstimationIfGated(array $resultJson, string $analysisType, int $analysisId): array
    {
        if (! $this->gatingEnabled()) {
            return $resultJson;
        }

        $study = StudyAnalysis::query()
            ->where('analysis_type', $analysisType)
            ->where('analysis_id', $analysisId)
            ->first()?->study;

        if ($study === null || $this->mayProceed($study, GateStage::StudyDiagnostics)) {
            return $resultJson;
        }

        return EstimationResultNormalizer::blind($resultJson);
    }

    public function find(Study $study, GateStage $stage, string $gateKey = 'default'): ?StudyGate
    {
        return $study->gates()
            ->where('stage', $stage->value)
            ->where('gate_key', $gateKey)
            ->first();
    }

    /**
     * @return array<string, mixed>
     */
    private function thresholdsFor(GateStage $stage): array
    {
        $all = config('studies.gate_thresholds', []);
        $stageThresholds = is_array($all) ? ($all[$stage->value] ?? []) : [];

        return is_array($stageThresholds) ? $stageThresholds : [];
    }
}
