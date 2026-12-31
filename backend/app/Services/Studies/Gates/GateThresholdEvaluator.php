<?php

declare(strict_types=1);

namespace App\Services\Studies\Gates;

use App\Enums\GateStage;
use App\Enums\GateStatus;

/**
 * Pure threshold policy. Incomplete evidence can never be overridden in a run.
 * The caller binds evidence to its source and supplies the frozen run limits.
 */
final class GateThresholdEvaluator
{
    /**
     * @param  array<string, mixed>  $metrics
     * @param  array<string, mixed>  $thresholds
     * @return array{status: GateStatus, reasons: list<string>, complete: bool}
     */
    public static function evaluate(GateStage $stage, array $metrics, array $thresholds): array
    {
        if (in_array($stage, [GateStage::Design, GateStage::Phenotype, GateStage::Publication], true)) {
            return ['status' => GateStatus::Pending, 'reasons' => ['Explicit approval required.'], 'complete' => false];
        }

        $reasons = match ($stage) {
            GateStage::DataQuality => self::dataQuality($metrics, $thresholds),
            GateStage::CohortDiagnostics => self::cohortDiagnostics($metrics, $thresholds),
            GateStage::StudyDiagnostics => self::studyDiagnostics($metrics, $thresholds),
            GateStage::EstimationCalibration => self::calibration($metrics, $thresholds),
        };

        return [
            'status' => $reasons === [] ? GateStatus::Passed : GateStatus::Failed,
            'reasons' => $reasons ?? ['Evidence or thresholds are missing or invalid.'],
            'complete' => $reasons !== null,
        ];
    }

    /**
     * @param  array<string, mixed>  $m
     * @param  array<string, mixed>  $t
     * @return list<string>|null
     */
    private static function dataQuality(array $m, array $t): ?array
    {
        $severe = $m['severe_failed_checks'] ?? null;
        $max = $t['max_severe_failed_checks'] ?? 0;
        if (! is_int($severe) || $severe < 0 || ! is_int($max) || $max < 0) {
            return null;
        }

        return $severe > $max ? ["$severe severe DQD failure(s) exceed the maximum of $max."] : [];
    }

    /**
     * @param  array<string, mixed>  $m
     * @param  array<string, mixed>  $t
     * @return list<string>|null
     */
    private static function cohortDiagnostics(array $m, array $t): ?array
    {
        $subjects = $m['distinct_persons'] ?? $m['subjects'] ?? null;
        $min = $t['min_subjects'] ?? 1;
        if (! is_int($subjects) || $subjects < 0 || ! is_int($min) || $min < 1) {
            return null;
        }
        if (($m['role'] ?? null) === 'optional_stratum' && $subjects === 0) {
            $reason = $m['empty_reason'] ?? null;

            return is_string($reason) && trim($reason) !== '' ? [] : null;
        }

        return $subjects < $min ? ["Cohort has $subjects subject(s). The minimum is $min."] : [];
    }

    /**
     * @param  array<string, mixed>  $m
     * @param  array<string, mixed>  $t
     * @return list<string>|null
     */
    private static function studyDiagnostics(array $m, array $t): ?array
    {
        $auc = $m['ps_auc'] ?? $m['auc'] ?? null;
        $smd = $m['max_smd_after'] ?? null;
        $equipoise = $m['equipoise'] ?? null;
        $maxAuc = $t['max_ps_auc'] ?? 0.80;
        $maxSmd = $t['max_smd_after'] ?? 0.10;
        $minEquipoise = $t['min_equipoise'] ?? 0.30;
        if (! self::probability($auc) || ! self::finite($smd) || ! self::probability($equipoise)
            || ! self::probability($maxAuc) || $maxAuc <= 0 || $maxAuc >= 1
            || ! self::finite($maxSmd) || $maxSmd <= 0
            || ! self::probability($minEquipoise) || $minEquipoise <= 0) {
            return null;
        }

        $reasons = [];
        if ($auc >= $maxAuc) {
            $reasons[] = sprintf('Propensity-score AUC %.3f must be below %.3f. Groups are too separable.', $auc, $maxAuc);
        }
        if (abs($smd) >= $maxSmd) {
            $reasons[] = sprintf('Maximum absolute adjusted SMD %.3f must be below %.3f.', abs($smd), $maxSmd);
        }
        if ($equipoise < $minEquipoise) {
            $reasons[] = sprintf('Equipoise %.3f is below %.3f.', $equipoise, $minEquipoise);
        }

        return $reasons;
    }

    /**
     * @param  array<string, mixed>  $m
     * @param  array<string, mixed>  $t
     * @return list<string>|null
     */
    private static function calibration(array $m, array $t): ?array
    {
        $status = $m['status'] ?? null;
        $informative = $m['informative_negative_controls'] ?? null;
        $min = $t['min_informative_negative_controls'] ?? 25;
        if (! in_array($status, ['completed', 'insufficient_controls'], true)
            || ! is_int($informative) || $informative < 0 || ! is_int($min) || $min < 1) {
            return null;
        }
        if ($status === 'insufficient_controls' || $informative < $min) {
            return ["Only $informative informative negative control(s). Empirical calibration needs at least $min."];
        }

        return [];
    }

    private static function finite(mixed $value): bool
    {
        return (is_int($value) || is_float($value)) && is_finite((float) $value);
    }

    private static function probability(mixed $value): bool
    {
        return self::finite($value) && $value >= 0 && $value <= 1;
    }
}
