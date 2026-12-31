<?php

declare(strict_types=1);

use App\Enums\ExecutionStatus;
use App\Enums\GateStage;
use App\Enums\GateStatus;
use App\Exceptions\GateBlockedException;
use App\Models\App\SourceRelease;
use App\Models\App\StudyRun;
use App\Services\Studies\Gates\RunGateKey;
use App\Services\Studies\Runs\RunEvidenceMismatch;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Tests\Support\LocalStudyRunFixture;

uses(DatabaseTransactions::class);

it('does not let the first outcome or a passing secondary rescue a failing primary', function (string $metric, float $boundary) {
    $f = new LocalStudyRunFixture($this, multiple: true);
    $f->change = function ($response, $spec) use ($metric, $boundary) {
        if (! isset($spec['model']['timeAtRiskStart'])) {
            $response['outcome_diagnostics'][1][$metric] = $boundary;
        }

        return $response;
    };
    $run = $f->through(GateStage::StudyDiagnostics);
    $primary = $f->gates->find($run, new RunGateKey(GateStage::StudyDiagnostics, 'contrast:'.$f->design->link->id));
    $summary = $f->gates->find($run, new RunGateKey(GateStage::StudyDiagnostics));
    expect($run->state)->toBe('halted')
        ->and($run->stage)->toBe(GateStage::StudyDiagnostics->value)
        ->and($run->finished_at)->not->toBeNull()
        ->and($run->evidence_snapshot_json['gate_ids'])->toContain($summary->id)
        ->and($summary->metrics_json['passed'])->toBe(['other'])
        ->and($summary->status)->toBe(GateStatus::Failed)
        ->and($primary->status)->toBe(GateStatus::Failed)
        ->and($primary->metrics_json['outcome_diagnostics'])->toHaveCount(2)
        ->and($primary->metrics_json[$metric])->toBe($boundary)
        ->and($run->gates()->where('stage', GateStage::EstimationCalibration)->count())->toBe(0)
        ->and($run->results()->whereNotNull('outcome_key')->count())->toBe(0)
        ->and(json_encode($run->items()->get()))->not->toContain('calibrated_p')
        ->and(fn () => $f->next($run))->toThrow(ConflictHttpException::class);
    $json = $this->getJson($f->design->url($run))->assertOk()->getContent();
    expect($json)->not->toContain('calibrated_hr', 'calibrated_p', 'cal_ci_lower');
})->with([['ps_auc', .8], ['max_smd_after', .1], ['equipoise', .2999999]]);

it('keeps a failed secondary blind while the primary clears at inclusive equipoise and the BH family stays fixed', function () {
    $f = new LocalStudyRunFixture($this, multiple: true);
    $f->change = function ($result, $spec) {
        if (isset($spec['model']['timeAtRiskStart'])) {
            $result['outcome_diagnostics'][0]['max_smd_after'] = .10000001;
            $result['calibration'] = null;
        } else {
            $result['outcome_diagnostics'][0]['equipoise'] = .30;
        }

        return $result;
    };
    $run = $f->through(GateStage::Publication);
    $key = 'contrast:'.$f->secondary->id;
    $summary = $f->gates->find($run, new RunGateKey(GateStage::EstimationCalibration));
    $failed = $run->items()->where('item_key', $key)->sole();
    $safety = $run->results()->where('outcome_key', 'safety')->sole();
    expect($run->stage)->toBe('publication')
        ->and($summary->metrics_json['blinded'])->toBe(['other'])
        ->and($failed->result_manifest_json['calibration_artifact'])->toBeNull()
        ->and($failed->results()->whereNotNull('outcome_key')->count())->toBe(0)
        ->and($safety->diagnostics['secondary_family_size'])->toBe(3)
        ->and($safety->summary_data['calibrated_adjusted_p'])->toBe(.03)
        ->and($f->gates->find($run, new RunGateKey(GateStage::EstimationCalibration, $key)))->toBeNull();
});

it('uses each locked S5 limit and retains diagnostics by outcome ID regardless of response order', function () {
    $f = new LocalStudyRunFixture($this, multiple: true, limits: ['s5' => [
        'max_ps_auc' => .85, 'max_smd_after' => .15, 'min_equipoise' => .25,
        'rationale' => 'Synthetic prespecified diagnostic limits.',
    ]]);
    $f->change = function ($result) {
        $rows = &$result['outcome_diagnostics'];
        $rows[0]['ps_auc'] = .84;
        $rows[1]['max_smd_after'] = .14;
        $rows[1]['equipoise'] = .25;
        $rows = array_reverse($rows);

        return $result;
    };
    $run = $f->through(GateStage::StudyDiagnostics);
    $primary = $f->gates->find($run, new RunGateKey(GateStage::StudyDiagnostics, 'contrast:'.$f->design->link->id));
    expect($primary->status)->toBe(GateStatus::Passed)
        ->and($primary->metrics_json)->toMatchArray(['ps_auc' => .84, 'max_smd_after' => .14, 'equipoise' => .25])
        ->and(array_column($primary->metrics_json['outcome_diagnostics'], 'ps_auc', 'outcome_id')[$f->design->cohorts['outcome']])->toBe(.84);
});

it('cannot infer diagnostics for a missing second outcome from the first', function () {
    $f = new LocalStudyRunFixture($this, multiple: true);
    $run = $f->through(GateStage::DataQuality);
    $f->change = function ($result) {
        array_pop($result['outcome_diagnostics']);

        return $result;
    };
    expect(fn () => $f->next($run))->toThrow(RunEvidenceMismatch::class)
        ->and($run->refresh()->state)->toBe('failed')
        ->and($run->results()->count())->toBe(0)
        ->and($run->gates()->where('stage', GateStage::StudyDiagnostics)->count())->toBe(0)
        ->and($f->requests)->toHaveCount(1);
});

it('uses the locked S6 minimum in R and counts informative controls from this execution', function (int $n, int $minimum, bool $passes) {
    $limits = $minimum === 25 ? [] : ['s6' => ['min_informative_negative_controls' => $minimum, 'rationale' => 'Locked synthetic alternative.']];
    $f = new LocalStudyRunFixture($this, controls: $n, limits: $limits, defaultMinimum: true);
    $run = $f->through(GateStage::Publication);
    $gate = $f->gates->find($run, new RunGateKey(GateStage::EstimationCalibration, 'contrast:'.$f->design->link->id));
    expect($f->requests[0]['study_run']['min_informative_negative_controls'])->toBe($minimum)
        ->and($gate->threshold_json['min_informative_negative_controls'])->toBe($minimum)
        ->and($gate->metrics_json['informative_negative_controls'])->toBe($n)
        ->and($gate->status)->toBe($passes ? GateStatus::Passed : GateStatus::Failed)
        ->and($run->state)->toBe($passes ? 'awaiting_review' : 'halted')
        ->and($run->results()->where('result_type', 'effect_estimate')->count())->toBe($passes ? 1 : 0);
})->with([[24, 25, false], [25, 25, true], [3, 3, true], [3, 4, false], [0, 25, false]]);

it('rejects incomplete or misattributed execution responses before writing scientific decisions', function (string $failure) {
    $f = new LocalStudyRunFixture($this);
    $run = $f->through(GateStage::DataQuality);
    $f->change = function ($result) use ($failure) {
        match ($failure) {
            'error' => $result['error'] = 'failure',
            'wrong reference' => $result['execution_ref'] = str_repeat('0', 64),
            'wrong outcome' => $result['estimates'][0]['outcome_id'] = 999999,
            'duplicate outcome' => $result['estimates'][] = $result['estimates'][0],
            'missing diagnostic' => $result['outcome_diagnostics'] = [],
            'invalid SMD' => $result['outcome_diagnostics'][0]['max_smd_after'] = -.01,
            'missing AUC' => $result['outcome_diagnostics'][0]['ps_auc'] = null,
            'wrong control' => $result['negative_controls'][1]['outcome_id'] = 999999,
            'missing control' => array_pop($result['negative_controls']),
            'duplicate control' => $result['negative_controls'][1] = $result['negative_controls'][0],
        };

        return $result;
    };
    expect(fn () => $f->next($run))->toThrow(RunEvidenceMismatch::class)
        ->and($run->refresh()->state)->toBe('failed')
        ->and($run->evidence_snapshot_json['stage'])->toBe('study_diagnostics')
        ->and($run->gates()->where('stage', GateStage::StudyDiagnostics)->count())->toBe(0)
        ->and($run->results()->count())->toBe(0)
        ->and($run->items()->whereNotNull('analysis_execution_id')->sole()->analysisExecution->status)->toBe(ExecutionStatus::Failed);
})->with(['error', 'wrong reference', 'wrong outcome', 'duplicate outcome', 'missing diagnostic', 'invalid SMD', 'missing AUC', 'wrong control', 'missing control', 'duplicate control']);

it('blocks the whole S6 family if a cleared secondary lacks exact calibration', function (string $defect) {
    $f = new LocalStudyRunFixture($this, multiple: true);
    $first = null;
    $f->change = function ($result) use ($defect, &$first) {
        if ($first === null) {
            $first = $result['calibration'];

            return $result;
        }
        $artifact = &$result['calibration'];
        match ($defect) {
            'missing' => $artifact = null,
            'borrowed' => $artifact = $first,
            'wrong minimum' => $artifact['min_negative_controls'] = 5,
            'missing control design' => $artifact['control_design'] = null,
            'unadjusted controls' => $artifact['control_design']['ps_method'] = 'none',
            'different conditioning' => $artifact['control_design']['stratified'] = false,
            'different model' => $artifact['control_design']['model_type'] = 'poisson',
            'different caliper' => $artifact['control_design']['ps_parameters']['caliper'] = .25,
            'missing adjusted control' => array_pop($artifact['control_design']['adjusted_control_ids']),
            'calibration error' => $artifact['error'] = 'synthetic failure',
            'per-outcome error' => $artifact['calibrated_estimates'][0]['error'] = 'synthetic failure',
            'not informative' => $result['negative_controls'][0]['se_log_rr'] = 0,
            'repeated' => $artifact['calibrated_estimates'][1] = $artifact['calibrated_estimates'][0],
            'unplanned' => $artifact['calibrated_estimates'][1]['outcome_id'] = 999999,
            'missing outcome' => array_pop($artifact['calibrated_estimates']),
            'uncalibrated' => $artifact['calibrated_estimates'][0]['calibrated'] = false,
            'interval' => $artifact['calibrated_estimates'][0]['cal_ci_lower'] = 2,
            'null p' => $artifact['calibrated_estimates'][0]['calibrated_p'] = null,
            'p out of range' => $artifact['calibrated_estimates'][0]['calibrated_p'] = 1.1,
        };

        return $result;
    };
    $run = $f->through(GateStage::StudyDiagnostics);
    expect(fn () => $f->next($run))->toThrow(RunEvidenceMismatch::class)
        ->and($run->refresh()->state)->toBe('failed')
        ->and($run->stage)->toBe(GateStage::EstimationCalibration->value)
        ->and($run->gates()->where('stage', GateStage::EstimationCalibration)->count())->toBe(0)
        ->and($run->results()->whereNotNull('outcome_key')->count())->toBe(0);
})->with([
    'missing', 'borrowed', 'wrong minimum', 'calibration error', 'per-outcome error', 'not informative',
    'repeated', 'unplanned', 'missing outcome', 'uncalibrated', 'interval', 'null p', 'p out of range',
    'missing control design', 'unadjusted controls', 'different conditioning', 'different model',
    'different caliper', 'missing adjusted control',
]);

it('keeps only the calibration inputs needed for the locked family', function () {
    $f = new LocalStudyRunFixture($this);
    $f->change = function ($result) {
        $result['calibration']['logs'] = 'synthetic sidecar output';
        $result['calibration']['calibrated_estimates'][0]['raw_p'] = .97;

        return $result;
    };
    $run = $f->through(GateStage::Publication);
    $item = $run->items()->whereNotNull('analysis_execution_id')->sole();
    $artifact = $item->result_manifest_json['calibration_artifact'];
    expect($artifact)->not->toHaveKey('logs')
        ->and($artifact['control_design']['stratified'])->toBeTrue()
        ->and($artifact['control_design']['adjusted_control_ids'])->toHaveCount(2)
        ->and($artifact['calibrated_estimates'][0])->not->toHaveKeys(['raw_p', 'calibrated_adjusted_p'])
        ->and($item->analysisExecution->result_json)->not->toHaveKey('calibration')
        ->and($run->results()->where('is_primary', true)->sole()->summary_data)->not->toHaveKey('calibrated_adjusted_p');
});

it('never substitutes an unrelated more recent execution for a damaged reserved one', function (string $mutation) {
    $f = new LocalStudyRunFixture($this);
    $run = $f->through(GateStage::StudyDiagnostics);
    $parent = $run->items()->whereNotNull('analysis_execution_id')->sole();
    $reserved = $parent->analysisExecution;
    $newer = $reserved->replicate();
    $newer->created_at = now()->addHour();
    $newer->saveQuietly();
    $changes = match ($mutation) {
        'intact' => [],
        'created' => ['created_at' => $run->started_at->subDay()],
        'stale' => ['started_at' => $run->started_at->subDay()],
        'failed' => ['status' => ExecutionStatus::Failed],
        'future' => ['completed_at' => now()->addHour()],
        'preceding' => ['completed_at' => $run->started_at->subDay()],
        'payload' => ['result_json' => ['status' => 'completed']],
        'release' => ['cdm_source_release' => 'different'],
        'vocabulary' => ['vocabulary_version' => 'different'],
        'design' => ['design_sha256' => str_repeat('0', 64)],
    };
    if ($changes === []) {
        $completed = $f->next($run);
        $effect = $completed->results()->where('result_type', 'effect_estimate')->sole();
        expect($effect->analysis_execution_id)->toBe($reserved->id)
            ->and($effect->study_run_item_id)->toBe($parent->id);

        return;
    }
    $reserved->forceFill($changes)->saveQuietly();
    expect($f->gates->mayProceed($run, new RunGateKey(GateStage::StudyDiagnostics)))->toBeFalse()
        ->and(fn () => $f->next($run))->toThrow(GateBlockedException::class)
        ->and($run->results()->whereNotNull('outcome_key')->count())->toBe(0);
})->with(['intact', 'created', 'stale', 'failed', 'future', 'preceding', 'payload', 'release', 'vocabulary', 'design']);

it('stops before a second contrast if the source release changes in flight', function () {
    $f = new LocalStudyRunFixture($this, multiple: true);
    $run = $f->through(GateStage::DataQuality);
    $f->change = function ($result) use ($f) {
        SourceRelease::factory()->create(['source_id' => $f->source->id]);

        return $result;
    };
    expect(fn () => $f->next($run))->toThrow(RunEvidenceMismatch::class)
        ->and($f->requests)->toHaveCount(1)
        ->and($run->refresh()->state)->toBe('failed')
        ->and($run->results()->count())->toBe(0)
        ->and($run->gates()->where('stage', GateStage::StudyDiagnostics)->count())->toBe(0);
});

it('fences reentrant dispatch and stale retries without another R call', function () {
    $f = new LocalStudyRunFixture($this);
    $run = $f->through(GateStage::DataQuality);
    $revision = $run->revision;
    $f->change = function ($result) use ($f, $run) {
        $busy = $run->fresh();
        expect($busy->state)->toBe('executing')
            ->and($busy->items()->whereNotNull('analysis_execution_id')->sole()->analysisExecution->status)->toBe(ExecutionStatus::Running)
            ->and(fn () => $f->next($busy))->toThrow(ConflictHttpException::class);

        return $result;
    };
    $f->next($run);
    expect(fn () => $f->runs->advance($run, $revision))->toThrow(ConflictHttpException::class)
        ->and($f->requests)->toHaveCount(1)
        ->and($run->items()->whereNotNull('analysis_execution_id')->count())->toBe(1);
});

it('discards late completions after cancellation without dispatching a second contrast', function () {
    $f = new LocalStudyRunFixture($this, multiple: true);
    $run = $f->through(GateStage::DataQuality);
    $f->change = function ($result) use ($run) {
        StudyRun::query()->whereKey($run->id)->update([
            'state' => 'cancelled', 'finished_at' => now(), 'revision' => DB::raw('revision + 1'),
        ]);

        return $result;
    };
    expect(fn () => $f->next($run))->toThrow(RunEvidenceMismatch::class)
        ->and($run->refresh()->state)->toBe('cancelled')
        ->and($f->requests)->toHaveCount(1)
        ->and($run->results()->count())->toBe(0)
        ->and($run->gates()->where('stage', 'study_diagnostics')->count())->toBe(0);
});

it('keeps an ambiguous HTTP failure separate from a scientific halt even if the body says completed', function () {
    $f = new LocalStudyRunFixture($this);
    $run = $f->through(GateStage::DataQuality);
    $f->httpStatus = 503;
    expect(fn () => $f->next($run))->toThrow(RuntimeException::class, 'The reserved estimation request did not complete successfully.')
        ->and($run->refresh()->state)->toBe('interrupted')
        ->and($run->results()->count())->toBe(0)
        ->and($run->evidence_snapshot_json['state'])->toBe('interrupted')
        ->and($f->requests)->toHaveCount(1);
});

it('refuses unsupported adjustment before creating any run or dispatching a writer', function (array $ps, string $reason) {
    $f = new LocalStudyRunFixture($this, propensityScore: $ps);
    expect(fn () => $f->start())->toThrow(RunEvidenceMismatch::class, $reason)
        ->and($f->design->study->runs()->count())->toBe(0)
        ->and($f->requests)->toBeEmpty();
})->with([
    'iptw' => [['enabled' => true, 'method' => 'iptw'], 'IPTW is not implemented for study runs'],
    'mixed-case iptw' => [['enabled' => true, 'method' => 'IpTw'], 'IPTW is not implemented for study runs'],
    'trimming' => [['enabled' => true, 'method' => 'trimming'], 'matching or stratification'],
    'unknown' => [['enabled' => true, 'method' => 'other'], 'matching or stratification'],
    'null method' => [['enabled' => true, 'method' => null], 'matching or stratification'],
    'malformed' => [['enabled' => true, 'method' => ['matching']], 'matching or stratification'],
    'disabled' => [['enabled' => false, 'method' => 'matching'], 'matching or stratification'],
]);

it('accepts the exact locked adjustment parameters for every control', function (array $ps, array $parameters) {
    $f = new LocalStudyRunFixture($this, propensityScore: $ps);
    $f->change = function ($result) use ($ps, $parameters) {
        $result['calibration']['control_design']['ps_method'] = $ps['method'] ?? 'matching';
        $result['calibration']['control_design']['ps_parameters'] = $parameters;

        return $result;
    };
    $run = $f->through(GateStage::Publication);
    $item = $run->items()->whereNotNull('analysis_execution_id')->sole();
    expect($item->result_manifest_json['calibration_artifact']['control_design']['ps_parameters'])->toEqual($parameters)
        ->and($run->results()->where('is_primary', true)->count())->toBe(1);
})->with([
    'designer default' => [
        ['enabled' => true, 'matching' => ['ratio' => 1, 'caliper' => .2]],
        ['caliper' => .2, 'maxRatio' => 1],
    ],
    'ratio and caliper' => [
        ['enabled' => true, 'method' => 'matching', 'matching' => ['ratio' => 2, 'caliper' => .17]],
        ['caliper' => .17, 'maxRatio' => 2],
    ],
    'stratification' => [
        ['enabled' => true, 'method' => 'stratification', 'stratification' => ['strata' => 7]],
        ['numberOfStrata' => 7],
    ],
]);
