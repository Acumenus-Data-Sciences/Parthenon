<?php

declare(strict_types=1);

use App\Enums\GateStage;
use App\Enums\GateStatus;
use App\Exceptions\GateBlockedException;
use App\Models\App\UserAuditLog;
use App\Services\Studies\Gates\RunGateKey;
use App\Services\Studies\Gates\StudyRunGateService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\Support\StudyRunGateFixture;

uses(DatabaseTransactions::class);

beforeEach(function () {
    $this->service = app(StudyRunGateService::class);
});

it('requires an independent human approval and only carries a matching signed input into a new run', function (GateStage $stage) {
    $fixture = new StudyRunGateFixture($this);
    $run = $fixture->run($stage);
    $key = new RunGateKey($stage);
    $review = $this->service->evaluate($run, $key, 1);
    expect($review->status)->toBe(GateStatus::Pending)
        ->and($this->service->mayProceed($run, $key))->toBeFalse()
        ->and(fn () => $this->service->assertMayRun($run, $key))->toThrow(GateBlockedException::class);

    $approved = $this->service->approve($run, $review->id, $fixture->pi, 2, (string) Str::uuid());
    $this->service->assertMayRun($run, $key);
    expect($review->refresh()->status)->toBe(GateStatus::Pending)
        ->and($approved->status)->toBe(GateStatus::Approved)
        ->and($approved->evidence_json['previous_gate_id'])->toBe($review->id)
        ->and($this->service->evaluate($run, $key, 1)->id)->toBe($review->id)
        ->and($this->service->find($run, $key)->id)->toBe($approved->id)
        ->and($run->refresh()->revision)->toBe(3);

    $other = $fixture->run($stage);
    $copied = $this->service->evaluate($other, $key, 1);
    expect($copied->id)->not->toBe($approved->id)
        ->and($copied->status)->toBe(GateStatus::Approved)
        ->and($copied->decision)->toBe('carry_forward')
        ->and($copied->evidence_json['origin_gate_id'])->toBe($approved->id)
        ->and($copied->evidence_json['origin_run_id'])->toBe($run->id)
        ->and($copied->decided_by)->toBe($fixture->pi->id)
        ->and($this->service->mayProceed($other, $key))->toBeTrue();
    $changed = $fixture->run($stage, ['compiled_sql_digest' => hash('sha256', 'changed')]);
    expect($this->service->evaluate($changed, $key, 1)->status)->toBe(GateStatus::Pending)
        ->and($this->service->evaluate($other, new RunGateKey($stage, 'another'), 2)->status)->toBe(GateStatus::Pending);
})->with([GateStage::Design, GateStage::Phenotype]);

it('keeps federated scopes and carry-forward separate and blocks withdrawn sites', function () {
    $fixture = new StudyRunGateFixture($this, siteCount: 2);
    $run = $fixture->run();
    [$a, $b] = $fixture->sites;
    $atA = new RunGateKey(GateStage::Design, 'default', 'site', $a->id);
    $atB = new RunGateKey(GateStage::Design, 'default', 'site', $b->id);
    $pooled = new RunGateKey(GateStage::Design, 'default', 'pooled');
    $pending = $this->service->evaluate($run, $atA, 1);
    $this->service->approve($run, $pending->id, $fixture->pi, 2, (string) Str::uuid());
    expect($this->service->mayProceed($run, $atA))->toBeTrue()
        ->and($this->service->mayProceed($run, $atB))->toBeFalse()
        ->and($this->service->mayProceed($run, $pooled))->toBeFalse();
    $again = $fixture->run();
    expect($this->service->evaluate($again, $atB, 1)->status)->toBe(GateStatus::Pending)
        ->and($this->service->evaluate($again, $pooled, 2)->status)->toBe(GateStatus::Pending)
        ->and($this->service->evaluate($again, $atA, 3)->decision)->toBe('carry_forward');
    foreach ([new RunGateKey(GateStage::Design), new RunGateKey(GateStage::Design, 'default', 'site', 99999999)] as $wrong) {
        expect(fn () => $this->service->evaluate($again, $wrong, 4))->toThrow(ValidationException::class);
    }
    $b->update(['status' => 'withdrawn']);
    expect($this->service->mayProceed($run, $atA))->toBeFalse()
        ->and(fn () => $this->service->evaluate($run, $atB, 3))->toThrow(ValidationException::class);
});

it('requires the pinned tenant, contract, inputs and phenotype SQL, even on replay', function () {
    $fixture = new StudyRunGateFixture($this);
    $key = new RunGateKey(GateStage::Phenotype);
    foreach ([
        $fixture->run($key->stage, ['compiled_sql_digest' => null]),
        $fixture->run($key->stage, ['phenotype_digest' => 'invalid']),
        $fixture->run($key->stage, ['sources' => []]),
        $fixture->run($key->stage, [], ['execution_contract_sha256' => hash('sha256', 'other')]),
        $fixture->run($key->stage, [], ['input_digest' => hash('sha256', 'other')]),
    ] as $run) {
        expect(fn () => $this->service->evaluate($run, $key, 1))->toThrow(ValidationException::class)
            ->and($run->gates()->count())->toBe(0);
    }
    $wrongTenant = $fixture->run($key->stage, ['tenant_id' => 42]);
    $this->getJson($fixture->url($wrongTenant))->assertNotFound();
    expect(fn () => $this->service->evaluate($wrongTenant, $key, 1))
        ->toThrow(NotFoundHttpException::class);
});

it('allows only a justified scientific S3 or S4 override, never plain approval', function (GateStage $stage) {
    $fixture = new StudyRunGateFixture($this);
    $run = $fixture->run($stage);
    $key = new RunGateKey($stage);
    if ($stage === GateStage::CohortDiagnostics) {
        $fixture->item($run, $key, ['distinct_persons' => 0], [
            'role' => 'target', 'cohort_definition_id' => $fixture->cohorts['target'],
        ]);
    } else {
        $fixture->item($run, $key, ['checks' => [
            ['check_id' => 'a', 'status' => 'completed', 'passed' => false, 'severity' => 'error'],
            ['check_id' => 'b', 'status' => 'completed', 'passed' => false, 'severity' => 'warning'],
        ]], ['check_ids' => ['a', 'b']]);
    }
    $failed = $this->service->evaluate($run, $key, 1);
    expect($failed->status)->toBe(GateStatus::Failed);
    if ($stage === GateStage::DataQuality) {
        expect($failed->metrics_json['severe_failed_checks'])->toBe(1);
    }
    $url = $fixture->url($run)."/{$failed->id}";
    $command = ['command_id' => (string) Str::uuid(), 'expected_revision' => 2];
    $this->actingAs($fixture->statistician)->postJson("$url/approve", $command)->assertUnprocessable();
    $this->postJson("$url/override", $command + ['rationale' => 'short'])->assertUnprocessable();
    $command['rationale'] = 'Documented synthetic protocol exception.';
    $this->postJson("$url/override", $command)->assertOk()->assertJsonPath('data.status', 'overridden');
    expect($this->service->mayProceed($run, $key))->toBeTrue()
        ->and($failed->refresh()->status)->toBe(GateStatus::Failed)
        ->and($this->service->find($run, $key)->override_rationale)->toBe($command['rationale'])
        ->and($run->refresh()->revision)->toBe(3);
})->with([GateStage::CohortDiagnostics, GateStage::DataQuality]);

it('fails closed on operational DQD gaps instead of minting a scientific failure that could be overridden', function () {
    $fixture = new StudyRunGateFixture($this);
    $stage = GateStage::DataQuality;
    $key = new RunGateKey($stage);
    $first = ['check_id' => 'a', 'status' => 'completed', 'passed' => true, 'severity' => 'error'];
    $warning = ['check_id' => 'b', 'status' => 'completed', 'passed' => false, 'severity' => 'warning'];
    $inputs = ['check_ids' => ['a', 'b']];
    foreach ([
        [], [$first], [$first, $first], [$first, ['check_id' => 'other'] + $warning],
        [$first, ['status' => 'not_executed'] + $warning],
        [$first, ['passed' => 'false'] + $warning],
        [$first, ['details' => ['error' => 'could not execute']] + $warning],
        [$first, ['error' => 'could not execute'] + $warning],
    ] as $checks) {
        $run = $fixture->run($stage);
        $fixture->item($run, $key, ['checks' => $checks], $inputs);
        expect(fn () => $this->service->evaluate($run, $key, 1))->toThrow(ValidationException::class)
            ->and($run->gates()->count())->toBe(0)
            ->and($run->refresh()->revision)->toBe(1);
    }
    $valid = $fixture->run($stage);
    $fixture->item($valid, $key, ['checks' => [$warning, $first]], $inputs);
    $pass = $this->service->evaluate($valid, $key, 1);
    expect($pass->status)->toBe(GateStatus::Passed)
        ->and($pass->metrics_json['severe_failed_checks'])->toBe(0)
        ->and($pass->metrics_json)->not->toHaveKey('checks');
});

it('blocks missing, mismatched, malformed or changed completed items and never reuses a prior run', function () {
    $fixture = new StudyRunGateFixture($this);
    $key = new RunGateKey(GateStage::CohortDiagnostics);
    $inputs = ['role' => 'target', 'cohort_definition_id' => $fixture->cohorts['target']];
    $run = $fixture->run($key->stage);
    $item = $fixture->item($run, $key, ['distinct_persons' => 20], $inputs);
    $gate = $this->service->evaluate($run, $key, 1);
    expect($this->service->mayProceed($run, $key))->toBeTrue()
        ->and($this->service->evaluate($run, $key, 1)->id)->toBe($gate->id);
    $item->update(['state' => 'failed']);
    expect($this->service->mayProceed($run, $key))->toBeFalse()
        ->and(fn () => $this->service->evaluate($run, $key, 1))->toThrow(ValidationException::class);

    foreach ([
        [[], [], []],
        [['distinct_persons' => 1], ['role' => 'optional_stratum'], []],
        [['distinct_persons' => 1], ['run_input_digest' => hash('sha256', 'other')], []],
        [['distinct_persons' => 1], [], ['state' => 'failed']],
        [['distinct_persons' => 1], [], ['cohort_generation_id' => null]],
        [['distinct_persons' => 1], [], ['source_release_id' => null]],
        [['distinct_persons' => 1, 'status' => 'pending'], [], []],
        [['distinct_persons' => 1], [], ['result_digest' => hash('sha256', 'other')]],
    ] as [$result, $extra, $changes]) {
        $other = $fixture->run($key->stage);
        expect($this->service->mayProceed($other, $key))->toBeFalse()
            ->and(fn () => $this->service->evaluate($other, $key, 1))->toThrow(ValidationException::class);
        $fixture->item($other, $key, $result, $extra + $inputs, $changes);
        expect(fn () => $this->service->evaluate($other, $key, 1))->toThrow(ValidationException::class);
    }
    expect(UserAuditLog::where('action', 'study.gate.evaluate')->count())->toBe(1);
});

it('uses the locked study limits, keeps estimates out of gate responses, and cannot override S5 or S6', function () {
    $fixture = new StudyRunGateFixture($this, [
        's5' => ['max_ps_auc' => 0.85, 'max_smd_after' => 0.12, 'min_equipoise' => 0.20, 'rationale' => 'Synthetic locked limits.'],
        's6' => ['min_informative_negative_controls' => 30, 'rationale' => 'More informative controls needed.'],
    ]);
    config(['studies.gate_thresholds.study_diagnostics.max_ps_auc' => 0.99]);
    $s5 = new RunGateKey(GateStage::StudyDiagnostics, 'contrast:'.$fixture->link->id);
    $s6 = new RunGateKey(GateStage::EstimationCalibration, $s5->key);
    $good = ['ps_auc' => 0.84, 'max_smd_after' => -0.11, 'equipoise' => 0.20, 'estimates' => [['hazard_ratio' => 1.8]]];
    $failed = $fixture->run($s5->stage);
    $fixture->item($failed, $s5, ['ps_auc' => 0.85] + $good);
    $blocked = $this->service->evaluate($failed, $s5, 1);
    $run = $fixture->run($s5->stage);
    $fixture->item($run, $s5, $good);
    $passed = $this->service->evaluate($run, $s5, 1);
    expect($blocked->status)->toBe(GateStatus::Failed)
        ->and($passed->status)->toBe(GateStatus::Passed)
        ->and($passed->threshold_json['max_ps_auc'])->toBe(0.85);
    $this->getJson($fixture->url($run))->assertOk()->assertJsonMissingPath('data.0.metrics_json.estimates')
        ->assertJsonMissingPath('data.0.evidence_json');
    $run->update(['stage' => $s6->stage->value]);
    $calibration = ['status' => 'completed', 'artifact_digest' => hash('sha256', 'report'), 'informative_negative_controls' => 29];
    $fixture->item($run, $s6, ['calibration' => $calibration], ['diagnostics_gate_id' => $passed->id]);
    $tooFew = $this->service->evaluate($run, $s6, 2);
    expect($tooFew->threshold_json['min_informative_negative_controls'])->toBe(30)
        ->and($tooFew->status)->toBe(GateStatus::Failed);
    foreach ([[$failed, $blocked, 2], [$run, $tooFew, 3]] as [$owner, $gate, $revision]) {
        $url = $fixture->url($owner)."/{$gate->id}";
        $command = [
            'expected_revision' => $revision, 'command_id' => (string) Str::uuid(),
            'rationale' => 'Even the PI cannot bypass this failure.',
        ];
        $this->actingAs($fixture->pi)->postJson("$url/approve", $command)->assertUnprocessable();
        $this->postJson("$url/override", $command)->assertUnprocessable();
        expect($owner->refresh()->revision)->toBe($revision);
    }
});

it('requires a matching S5 decision and an actual calibration reference with 25 controls by default', function () {
    $fixture = new StudyRunGateFixture($this);
    $s5 = new RunGateKey(GateStage::StudyDiagnostics, 'contrast:'.$fixture->link->id);
    $s6 = new RunGateKey(GateStage::EstimationCalibration, $s5->key);
    $diagnostics = ['ps_auc' => 0.70, 'max_smd_after' => 0.05, 'equipoise' => 0.6];
    $calibration = ['status' => 'completed', 'informative_negative_controls' => 25, 'artifact_digest' => hash('sha256', 'report')];
    $first = $fixture->run($s5->stage);
    $fixture->item($first, $s5, $diagnostics);
    $gate = $this->service->evaluate($first, $s5, 1);
    $first->update(['stage' => $s6->stage->value]);
    $fixture->item($first, $s6, ['calibration' => $calibration], ['diagnostics_gate_id' => $gate->id]);
    expect($this->service->evaluate($first, $s6, 2)->status)->toBe(GateStatus::Passed);
    foreach (['another-run', 'missing-artifact', 'failed-s5', 'errored-calibration'] as $case) {
        $run = $fixture->run($s5->stage);
        $fixture->item($run, $s5, $case === 'failed-s5' ? ['ps_auc' => 0.99] + $diagnostics : $diagnostics);
        $current = $this->service->evaluate($run, $s5, 1);
        $run->update(['stage' => $s6->stage->value]);
        $result = match ($case) {
            'missing-artifact' => ['artifact_digest' => null] + $calibration,
            'errored-calibration' => ['status' => 'error'] + $calibration,
            default => $calibration,
        };
        $fixture->item($run, $s6, ['calibration' => $result], [
            'diagnostics_gate_id' => $case === 'another-run' ? $gate->id : $current->id,
        ]);
        expect(fn () => $this->service->evaluate($run, $s6, 2))->toThrow(ValidationException::class)
            ->and($this->service->mayProceed($run, $s6))->toBeFalse();
    }
});

it('requires a new approval for each exact publication revision', function () {
    $fixture = new StudyRunGateFixture($this);
    $key = new RunGateKey(GateStage::Publication);
    foreach ([4, 5] as $revision) {
        $run = $fixture->run($key->stage);
        $s6 = $fixture->calibrate($run);
        $fixture->item($run, $key, [
            'manuscript_revision_id' => $revision, 'manuscript_digest' => hash('sha256', "draft-$revision"),
            'package_digest' => hash('sha256', "package-$revision"),
        ], ['calibration_gate_ids' => [$s6]]);
        $gate = $this->service->evaluate($run, $key, 3);
        expect($gate->status)->toBe(GateStatus::Pending)
            ->and($gate->metrics_json['manuscript_revision_id'])->toBe($revision);
        $this->service->approve($run, $gate->id, $fixture->pi, 4, (string) Str::uuid());
        expect($this->service->mayProceed($run, $key))->toBeTrue();
    }
});

it('blocks a pooled publication without distinct cleared primary calibration at every required site', function () {
    $fixture = new StudyRunGateFixture($this, siteCount: 2);
    $key = new RunGateKey(GateStage::Publication, 'default', 'pooled');
    $result = [
        'manuscript_revision_id' => 8, 'manuscript_digest' => hash('sha256', 'draft'),
        'package_digest' => hash('sha256', 'package'),
    ];
    [$a, $b] = $fixture->sites;
    $partial = $fixture->run();
    $only = $fixture->calibrate($partial, $a->id);
    $fixture->item($partial, $key, $result, ['calibration_gate_ids' => [$only, $only]]);
    expect(fn () => $this->service->evaluate($partial, $key, 3))->toThrow(ValidationException::class)
        ->and($this->service->find($partial, $key))->toBeNull();

    $complete = $fixture->run();
    $first = $fixture->calibrate($complete, $a->id);
    $second = $fixture->calibrate($complete, $b->id);
    $fixture->item($complete, $key, $result, ['calibration_gate_ids' => [$second, $first]]);
    $pending = $this->service->evaluate($complete, $key, 5);
    expect($pending->status)->toBe(GateStatus::Pending)
        ->and($pending->evidence_json['calibration_gate_ids'])->toBe([$second, $first])
        ->and($this->service->mayProceed($complete, $key))->toBeFalse();

    // A previously complete site becomes invalid before the manuscript is signed.
    $complete->items()->where('stage', GateStage::StudyDiagnostics->value)->where('site_id', $b->id)->update(['state' => 'failed']);
    expect(fn () => $this->service->approve($complete, $pending->id, $fixture->pi, 6, (string) Str::uuid()))
        ->toThrow(ValidationException::class)
        ->and($complete->refresh()->revision)->toBe(6);
});

it('pins source inputs for carry-forward and rejects unreserved or non-scientific work', function () {
    $fixture = new StudyRunGateFixture($this);
    $run = $fixture->run();
    $design = new RunGateKey(GateStage::Design);
    $pending = $this->service->evaluate($run, $design, 1);
    $this->service->approve($run, $pending->id, $fixture->pi, 2, (string) Str::uuid());
    $sources = array_values($fixture->sources);
    $sources[0]['vocabulary_version'] = 'new-release';
    $next = $fixture->run(manifest: ['sources' => $sources]);
    expect($this->service->evaluate($next, $design, 1)->status)->toBe(GateStatus::Pending);

    $key = new RunGateKey(GateStage::StudyDiagnostics, 'contrast:'.$fixture->link->id);
    $missing = $fixture->run($key->stage);
    $fixture->item($missing, $key, ['ps_auc' => 0.6, 'max_smd_after' => 0.02, 'equipoise' => 0.6], [], [
        'analysis_execution_id' => null,
    ]);
    expect(fn () => $this->service->evaluate($missing, $key, 1))->toThrow(ValidationException::class)
        ->and($missing->gates()->count())->toBe(0);
});
