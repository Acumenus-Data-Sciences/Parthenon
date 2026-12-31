<?php

declare(strict_types=1);

use App\Services\StudyDesign\StudyExecutionContractValidator;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function () {
    $this->validator = new StudyExecutionContractValidator;
    $this->contract = [
        'version' => 1,
        'primaries_reviewed' => true,
        'primary_contrast_key' => 'standard',
        'primary_outcome_key' => 'stroke',
        'contrasts' => [
            ['key' => 'alternate', 'study_analysis_id' => 8],
            ['key' => 'standard', 'study_analysis_id' => 9],
        ],
        'outcomes' => [
            ['key' => 'admission', 'cohort_definition_id' => 21],
            ['key' => 'stroke', 'cohort_definition_id' => 22],
        ],
        'secondary_hypotheses' => [
            ['contrast_key' => 'alternate', 'outcome_key' => 'admission'],
            ['contrast_key' => 'standard', 'outcome_key' => 'admission'],
        ],
        'site_mode' => 'single_source',
        'required_site_ids' => [],
        'cross_site_rule' => 'all_required_sites',
    ];
    $this->links = [8 => [21], 9 => [21, 22]];
});

it('requires a complete reviewed hypothesis set and supplies the agreed defaults independent of order', function () {
    $contract = $this->validator->validate($this->contract);
    $this->validator->validateHypotheses($contract, $this->links);
    expect($contract['primary_contrast_key'])->toBe('standard')
        ->and($contract['primary_outcome_key'])->toBe('stroke')
        ->and($contract['s5'])->toBe(['max_ps_auc' => 0.8, 'max_smd_after' => 0.1, 'min_equipoise' => 0.3])
        ->and($contract['s6']['min_informative_negative_controls'])->toBe(25);
    $contract['contrasts'] = array_reverse($contract['contrasts']);
    $contract['outcomes'] = array_reverse($contract['outcomes']);
    $this->validator->validateHypotheses($this->validator->validate($contract), $this->links);
});

it('accepts documented overrides and explicitly enumerated sites', function () {
    $contract = $this->validator->validate(array_replace($this->contract, [
        's5' => ['max_ps_auc' => 0.75, 'rationale' => 'Stricter synthetic design'],
        's6' => ['min_informative_negative_controls' => 32, 'rationale' => 'Larger control panel'],
        'site_mode' => 'federated',
        'required_site_ids' => [21, 42],
    ]));

    expect($contract['s5']['max_ps_auc'])->toBe(0.75)
        ->and($contract['s5']['min_equipoise'])->toBe(0.3)
        ->and($contract['s6']['min_informative_negative_controls'])->toBe(32)
        ->and($contract['required_site_ids'])->toBe([21, 42]);
});

it('accepts limits just below both ceilings and at the inclusive equipoise floor with a ten-character explanation', function () {
    $draft = $this->contract;
    $draft['s5'] = ['max_ps_auc' => 0.8999, 'max_smd_after' => 0.2499, 'min_equipoise' => 0.10, 'rationale' => '  Study rule  '];
    $contract = $this->validator->validate($draft);
    expect($contract['s5']['max_ps_auc'])->toBe(0.8999)
        ->and($contract['s5']['max_smd_after'])->toBe(0.2499)
        ->and($contract['s5']['min_equipoise'])->toBe(0.10)
        ->and($contract['s5']['rationale'])->toBe('Study rule');
});

it('identifies the exact invalid contract field', function (string $path, mixed $value, string $error) {
    $draft = $this->contract;
    data_set($draft, $path, $value);
    try {
        $this->validator->validateHypotheses($this->validator->validate($draft), $this->links);
        $this->fail("Accepted invalid $path");
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKey(StudyExecutionContractValidator::FIELD.($error === '' ? '' : '.'.$error));
    }
})->with([
    'unknown format' => ['version', 2, 'version'],
    'inferred from position' => ['primaries_reviewed', false, 'primaries_reviewed'],
    'unreviewed string' => ['primaries_reviewed', 'true', 'primaries_reviewed'],
    'ambiguous primary contrast' => ['primary_contrast_key', ['standard', 'alternate'], 'primary_contrast_key'],
    'undefined primary outcome' => ['primary_outcome_key', 'missing', 'primary_outcome_key'],
    'contrast without primary outcome' => ['primary_contrast_key', 'alternate', 'primary_outcome_key'],
    'duplicate names' => ['contrasts.1.key', 'Alternate', 'contrasts.1.key'],
    'oversize key' => ['contrasts.1.key', str_repeat('a', 129), 'contrasts.1.key'],
    'forged snapshot' => ['bindings', ['study_id' => 1], ''],
    'duplicate link' => ['contrasts.1.study_analysis_id', 8, 'contrasts.1.study_analysis_id'],
    'duplicate cohort' => ['outcomes.1.cohort_definition_id', 21, 'outcomes.1.cohort_definition_id'],
    'duplicate outcome name' => ['outcomes.1.key', 'admission', 'outcomes.1.key'],
    'duplicate primary designation' => ['contrasts.0.primary', true, 'contrasts.0'],
    'foreign link' => ['contrasts.1.study_analysis_id', 99, 'contrasts.1.study_analysis_id'],
    'wrong outcome definition' => ['outcomes.0.cohort_definition_id', 88, 'outcomes'],
    'unlisted secondary' => ['secondary_hypotheses', [], 'secondary_hypotheses'],
    'primary also secondary' => ['secondary_hypotheses.1.outcome_key', 'stroke', 'secondary_hypotheses.1'],
    'repeated secondary' => ['secondary_hypotheses.1.contrast_key', 'alternate', 'secondary_hypotheses.1'],
    'wrong outcome for contrast' => ['secondary_hypotheses.0.outcome_key', 'stroke', 'secondary_hypotheses.0'],
    'no federated sites' => ['site_mode', 'federated', 'required_site_ids'],
    'ambiguous local scope' => ['required_site_ids', [21], 'required_site_ids'],
    'duplicate site' => ['required_site_ids', [21, 21], 'required_site_ids.1'],
    'optional primary at some sites' => ['cross_site_rule', 'any_site', 'cross_site_rule'],
    'undocumented limit' => ['s5.max_smd_after', 0.05, 's5.rationale'],
    'undocumented minimum' => ['s6.min_informative_negative_controls', 10, 's6.rationale'],
    'blank rationale' => ['s5', ['min_equipoise' => 0.4, 'rationale' => '  '], 's5.rationale'],
    'padded short rationale' => ['s5', ['min_equipoise' => 0.4, 'rationale' => '     x     '], 's5.rationale'],
    'short rationale' => ['s6', ['min_informative_negative_controls' => 5, 'rationale' => '123456789'], 's6.rationale'],
    'disabled separation limit' => ['s5', ['max_ps_auc' => 1, 'rationale' => 'Synthetic design'], 's5.max_ps_auc'],
    'disabled equipoise limit' => ['s5', ['min_equipoise' => 0, 'rationale' => 'Synthetic design'], 's5.min_equipoise'],
    'AUC at exclusive ceiling' => ['s5', ['max_ps_auc' => 0.90, 'rationale' => 'Synthetic design'], 's5.max_ps_auc'],
    'SMD at exclusive ceiling' => ['s5', ['max_smd_after' => 0.25, 'rationale' => 'Synthetic design'], 's5.max_smd_after'],
    'SMD above ceiling' => ['s5', ['max_smd_after' => 0.2501, 'rationale' => 'Synthetic design'], 's5.max_smd_after'],
    'equipoise below inclusive floor' => ['s5', ['min_equipoise' => 0.0999, 'rationale' => 'Synthetic design'], 's5.min_equipoise'],
    'excessive AUC' => ['s5.max_ps_auc', 1.01, 's5.max_ps_auc'],
    'zero balance limit' => ['s5.max_smd_after', 0, 's5.max_smd_after'],
    'negative equipoise' => ['s5.min_equipoise', -0.01, 's5.min_equipoise'],
    'nonfinite value' => ['s5.max_smd_after', INF, 's5.max_smd_after'],
    'missing controls' => ['s6.min_informative_negative_controls', 0, 's6.min_informative_negative_controls'],
    'fractional minimum' => ['s6.min_informative_negative_controls', 4.5, 's6.min_informative_negative_controls'],
]);

it('never infers missing designations from the first entry', function (string $field) {
    $draft = $this->contract;
    unset($draft[$field]);

    expect(fn () => $this->validator->validate($draft))->toThrow(ValidationException::class);
})->with(['primary_contrast_key', 'primary_outcome_key', 'primaries_reviewed', 'required_site_ids', 'secondary_hypotheses']);
