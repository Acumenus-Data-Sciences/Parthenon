<?php

use App\Enums\GateStage;
use App\Enums\GateStatus;
use App\Services\Studies\Gates\GateThresholdEvaluator;

$thresholds = [
    'data_quality' => ['max_severe_failed_checks' => 0],
    'cohort_diagnostics' => ['min_subjects' => 1],
    'study_diagnostics' => ['max_ps_auc' => 0.80, 'max_smd_after' => 0.10, 'min_equipoise' => 0.30],
    'estimation_calibration' => ['min_informative_negative_controls' => 5],
];

it('FAILS study diagnostics on propensity-score separation (study-114 case)', function () use ($thresholds) {
    // PS separation: AUC ~1.0, equipoise ~0 — the exec-258 failure mode.
    $result = GateThresholdEvaluator::evaluate(
        GateStage::StudyDiagnostics,
        ['ps_auc' => 0.99, 'max_smd_after' => 0.45, 'equipoise' => 0.01],
        $thresholds['study_diagnostics'],
    );

    expect($result['status'])->toBe(GateStatus::Failed)
        ->and($result['reasons'])->toHaveCount(3); // AUC, SMD, equipoise all violated
});

it('PASSES study diagnostics on a well-balanced design', function () use ($thresholds) {
    $result = GateThresholdEvaluator::evaluate(
        GateStage::StudyDiagnostics,
        ['ps_auc' => 0.68, 'max_smd_after' => 0.04, 'equipoise' => 0.55],
        $thresholds['study_diagnostics'],
    );

    expect($result['status'])->toBe(GateStatus::Passed)
        ->and($result['reasons'])->toBe([]);
});

it('FAILS calibration with too few informative negative controls (study-114 case)', function () use ($thresholds) {
    $result = GateThresholdEvaluator::evaluate(
        GateStage::EstimationCalibration,
        ['status' => 'insufficient_controls', 'informative_negative_controls' => 0],
        $thresholds['estimation_calibration'],
    );

    expect($result['status'])->toBe(GateStatus::Failed)
        ->and($result['reasons'][0])->toContain('negative control');
});

it('PASSES calibration with enough informative controls', function () use ($thresholds) {
    $result = GateThresholdEvaluator::evaluate(
        GateStage::EstimationCalibration,
        ['status' => 'completed', 'informative_negative_controls' => 8],
        $thresholds['estimation_calibration'],
    );

    expect($result['status'])->toBe(GateStatus::Passed);
});

it('FAILS data quality on severe DQD failures and PASSES when clean', function () use ($thresholds) {
    expect(GateThresholdEvaluator::evaluate(GateStage::DataQuality, ['severe_failed_checks' => 3], $thresholds['data_quality'])['status'])
        ->toBe(GateStatus::Failed)
        ->and(GateThresholdEvaluator::evaluate(GateStage::DataQuality, ['severe_failed_checks' => 0], $thresholds['data_quality'])['status'])
        ->toBe(GateStatus::Passed);
});

it('FAILS cohort diagnostics on an empty cohort', function () use ($thresholds) {
    expect(GateThresholdEvaluator::evaluate(GateStage::CohortDiagnostics, ['distinct_persons' => 0], $thresholds['cohort_diagnostics'])['status'])
        ->toBe(GateStatus::Failed);
});

it('never clears a stage on empty evidence', function () {
    foreach (GateStage::cases() as $stage) {
        $decision = GateThresholdEvaluator::evaluate($stage, [], []);
        expect($decision['status']->clears())->toBeFalse()
            ->and($decision['complete'])->toBeFalse();
    }
});

it('requires finite metrics in range and honors both strict limits and the inclusive equipoise floor', function (array $changes, GateStatus $status, bool $complete) {
    $metrics = $changes + ['ps_auc' => 0.79, 'max_smd_after' => -0.09, 'equipoise' => 0.30];
    $decision = GateThresholdEvaluator::evaluate(GateStage::StudyDiagnostics, $metrics, []);
    expect($decision['status'])->toBe($status)
        ->and($decision['complete'])->toBe($complete);
})->with([
    'exact equipoise floor' => [[], GateStatus::Passed, true],
    'AUC equality' => [['ps_auc' => 0.80], GateStatus::Failed, true],
    'SMD equality' => [['max_smd_after' => 0.10], GateStatus::Failed, true],
    'negative SMD equality' => [['max_smd_after' => -0.10], GateStatus::Failed, true],
    'low equipoise' => [['equipoise' => 0.2999], GateStatus::Failed, true],
    'missing SMD' => [['max_smd_after' => null], GateStatus::Failed, false],
    'nonfinite' => [['max_smd_after' => INF], GateStatus::Failed, false],
    'not a number' => [['ps_auc' => NAN], GateStatus::Failed, false],
    'negative AUC' => [['ps_auc' => -0.1], GateStatus::Failed, false],
    'equipoise over one' => [['equipoise' => 1.01], GateStatus::Failed, false],
    'invalid type' => [['ps_auc' => '0.7'], GateStatus::Failed, false],
]);

it('requires completed calibration and a sufficient integer count', function () {
    $evaluate = fn (string $status, mixed $count) => GateThresholdEvaluator::evaluate(GateStage::EstimationCalibration, [
        'status' => $status, 'informative_negative_controls' => $count,
    ], []);
    expect($evaluate('completed', 24)['status'])->toBe(GateStatus::Failed)
        ->and($evaluate('completed', 25)['status'])->toBe(GateStatus::Passed)
        ->and($evaluate('completed', 25.5)['complete'])->toBeFalse()
        ->and($evaluate('error', 50)['complete'])->toBeFalse()
        ->and($evaluate('pending', 50)['status']->clears())->toBeFalse();
});

it('distinguishes a completed zero count from missing evidence or an unexplained empty stratum', function () {
    $evaluate = fn (array $metrics) => GateThresholdEvaluator::evaluate(GateStage::CohortDiagnostics, $metrics, []);
    $optional = ['role' => 'optional_stratum', 'distinct_persons' => 0];
    foreach (['target', 'comparator', 'outcome'] as $role) {
        expect($evaluate(['role' => $role, 'distinct_persons' => 0, 'empty_reason' => 'documented'])['status'])
            ->toBe(GateStatus::Failed);
    }
    expect($evaluate(['distinct_persons' => -1])['complete'])->toBeFalse()
        ->and($evaluate($optional + ['empty_reason' => '  '])['complete'])->toBeFalse()
        ->and($evaluate($optional + ['empty_reason' => 'anticipated empty age band'])['status'])->toBe(GateStatus::Passed)
        ->and(GateThresholdEvaluator::evaluate(GateStage::DataQuality, ['severe_failed_checks' => -1], [])['complete'])->toBeFalse();
});
