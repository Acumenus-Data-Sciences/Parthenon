<?php

namespace App\Support\Studies;

use App\Enums\GateStage;
use App\Enums\GateStatus;
use App\Models\App\Study;
use App\Models\App\StudyGate;
use App\Services\Studies\Gates\GateThresholdEvaluator;

/**
 * Single source of truth for whether an estimation contrast is "estimable" —
 * i.e. its calibrated effect estimates may be reported rather than withheld
 * (blinded). Shared by the StudyResultProjector (to set is_publishable) and the
 * ManuscriptComposer (to decide what to print), so the Results tab, the gate
 * ledger, and the manuscript can never disagree about a contrast's status.
 */
final class EstimationClearance
{
    /**
     * A contrast is cleared when its own propensity diagnostics meet the
     * pre-specified thresholds, OR a human has overridden/approved the
     * study-diagnostics gate. An explicit gate failure blinds every contrast.
     *
     * @param  array<string, mixed>  $result  a normalized estimation result_json
     */
    public static function isCleared(array $result, Study $study): bool
    {
        foreach ($study->gates as $gate) {
            if ($gate instanceof StudyGate && $gate->study_run_id === null
                && $gate->stage === GateStage::StudyDiagnostics && $gate->gate_key === 'default') {
                if (in_array($gate->status->value, ['overridden', 'approved'], true)) {
                    return true;
                }
                if ($gate->status->value === 'failed') {
                    return false;
                }
                break;
            }
        }

        $ps = is_array($result['propensity_score'] ?? null) ? $result['propensity_score'] : [];

        return self::passes(GateStage::StudyDiagnostics, $ps);
    }

    /**
     * Whether a normalized estimation result carries a completed empirical
     * calibration block (calibrated estimates are present and trustworthy).
     *
     * @param  array<string, mixed>  $result
     */
    public static function isCalibrated(array $result): bool
    {
        $calibration = is_array($result['calibration'] ?? null) ? $result['calibration'] : null;

        return $calibration !== null && self::passes(GateStage::EstimationCalibration, $calibration);
    }

    /** @param array<string, mixed> $metrics */
    private static function passes(GateStage $stage, array $metrics): bool
    {
        $limits = config('studies.gate_thresholds.'.$stage->value);

        return is_array($limits)
            && GateThresholdEvaluator::evaluate($stage, $metrics, $limits)['status'] === GateStatus::Passed;
    }
}
