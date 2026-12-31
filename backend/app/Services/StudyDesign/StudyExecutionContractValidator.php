<?php

declare(strict_types=1);

namespace App\Services\StudyDesign;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Wire format for normalized_spec_json.validation_plan.execution_contract.
 * A single pair of keys selects the primary hypothesis. Position has no meaning.
 */
final class StudyExecutionContractValidator
{
    public const FIELD = 'normalized_spec_json.validation_plan.execution_contract';

    private const S5 = [
        'max_ps_auc' => 0.80,
        'max_smd_after' => 0.10,
        'min_equipoise' => 0.30,
    ];

    private const S6 = ['min_informative_negative_controls' => 25];

    // Outer bounds for study-specific S5 limits, owner decision 2026-12-31.
    private const PS_AUC_EXCLUSIVE_CEILING = 0.90;

    private const ADJUSTED_SMD_EXCLUSIVE_CEILING = 0.25;

    private const EQUIPOISE_INCLUSIVE_FLOOR = 0.10;

    private const MIN_RATIONALE_LENGTH = 10;

    /** @return array<string, mixed> */
    public function validate(mixed $contract): array
    {
        $field = self::FIELD;
        if (! is_array($contract) || $contract === []) {
            throw ValidationException::withMessages([$field => 'Declare and review the execution contract before locking this estimation design.']);
        }

        $key = ['bail', 'required', 'string', 'max:128', 'regex:/^[A-Za-z][A-Za-z0-9_-]*$/D'];
        $id = ['required', 'integer', 'min:1', 'distinct:strict', static function (string $name, mixed $value, \Closure $fail): void {
            if (! is_int($value)) {
                $fail('Use a positive integer ID.');
            }
        }];
        $limit = static function (string $name, mixed $value, \Closure $fail): void {
            if ((! is_int($value) && ! is_float($value)) || ! is_finite((float) $value)) {
                $fail('Use a finite number.');
            }
        };

        foreach (['s5', 's6'] as $stage) {
            if (is_string($contract[$stage]['rationale'] ?? null)) {
                $contract[$stage]['rationale'] = trim($contract[$stage]['rationale']);
            }
        }
        $rationale = 'sometimes|required|string|min:'.self::MIN_RATIONALE_LENGTH;

        Validator::make(['normalized_spec_json' => ['validation_plan' => ['execution_contract' => $contract]]], [
            $field => 'array:version,primaries_reviewed,primary_contrast_key,primary_outcome_key,contrasts,outcomes,secondary_hypotheses,s5,s6,site_mode,required_site_ids,cross_site_rule',
            "$field.version" => ['required', static function (string $name, mixed $value, \Closure $fail): void {
                if ($value !== 1) {
                    $fail('The supported execution contract version is 1.');
                }
            }],
            "$field.primaries_reviewed" => ['required', static function (string $name, mixed $value, \Closure $fail): void {
                if ($value !== true) {
                    $fail('Explicitly review the primary contrast and primary outcome.');
                }
            }],
            "$field.primary_contrast_key" => $key,
            "$field.primary_outcome_key" => $key,
            "$field.contrasts" => 'required|array|list|min:1',
            "$field.contrasts.*" => 'array:key,study_analysis_id',
            "$field.contrasts.*.key" => [...$key, 'distinct:ignore_case'],
            "$field.contrasts.*.study_analysis_id" => $id,
            "$field.outcomes" => 'required|array|list|min:1',
            "$field.outcomes.*" => 'array:key,cohort_definition_id',
            "$field.outcomes.*.key" => [...$key, 'distinct:ignore_case'],
            "$field.outcomes.*.cohort_definition_id" => $id,
            "$field.secondary_hypotheses" => 'present|array|list',
            "$field.secondary_hypotheses.*" => 'array:contrast_key,outcome_key',
            "$field.secondary_hypotheses.*.contrast_key" => $key,
            "$field.secondary_hypotheses.*.outcome_key" => $key,
            "$field.site_mode" => 'required|string|in:single_source,federated',
            "$field.required_site_ids" => 'present|array|list',
            "$field.required_site_ids.*" => $id,
            "$field.cross_site_rule" => 'required|string|in:all_required_sites',
            "$field.s5" => 'sometimes|array:max_ps_auc,max_smd_after,min_equipoise,rationale',
            "$field.s5.max_ps_auc" => ['bail', 'sometimes', $limit, 'numeric', 'gt:0', 'lt:'.self::PS_AUC_EXCLUSIVE_CEILING],
            "$field.s5.max_smd_after" => ['bail', 'sometimes', $limit, 'numeric', 'gt:0', 'lt:'.self::ADJUSTED_SMD_EXCLUSIVE_CEILING],
            "$field.s5.min_equipoise" => ['bail', 'sometimes', $limit, 'numeric', 'min:'.self::EQUIPOISE_INCLUSIVE_FLOOR, 'max:1'],
            "$field.s5.rationale" => $rationale,
            "$field.s6" => 'sometimes|array:min_informative_negative_controls,rationale',
            "$field.s6.min_informative_negative_controls" => ['sometimes', 'integer', 'min:1', static function (string $name, mixed $value, \Closure $fail): void {
                if (! is_int($value)) {
                    $fail('Use an integer minimum.');
                }
            }],
            "$field.s6.rationale" => $rationale,
        ])->validate();

        $errors = [];
        foreach (['contrast', 'outcome'] as $kind) {
            $name = 'primary_'.$kind.'_key';
            if (! in_array($contract[$name], array_column($contract[$kind.'s'], 'key'), true)) {
                $errors["$field.$name"] = "Select one declared primary $kind.";
            }
        }

        if (($contract['site_mode'] === 'federated') !== ($contract['required_site_ids'] !== [])) {
            $errors["$field.required_site_ids"] = 'List every required study site for a federated run. A single-source run uses an empty list.';
        }

        foreach (['s5' => self::S5, 's6' => self::S6] as $stage => $defaults) {
            $contract[$stage] = ($contract[$stage] ?? []) + $defaults;
            foreach ($defaults as $setting => $default) {
                if ($contract[$stage][$setting] != $default && ! isset($contract[$stage]['rationale'])) {
                    $errors["$field.$stage.rationale"] = 'Explain the change to the default thresholds at design lock.';
                }
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $contract;
    }

    /**
     * Each planned contrast/outcome pair occurs exactly once, as the primary
     * pair or in the explicit secondary family. Ignore display order.
     *
     * @param  array<string, mixed>  $contract
     * @param  array<int, list<int>>  $expected  Outcome cohort definition IDs keyed by study-analysis ID.
     */
    public function validateHypotheses(array $contract, array $expected): void
    {
        $field = self::FIELD;
        $remaining = [];
        $outcomes = array_column($contract['outcomes'], 'key', 'cohort_definition_id');
        $used = [];
        foreach ($contract['contrasts'] as $index => $contrast) {
            $link = $contrast['study_analysis_id'];
            if (! isset($expected[$link])) {
                throw ValidationException::withMessages(["$field.contrasts.$index.study_analysis_id" => 'Choose an estimation link verified for this design version.']);
            }
            foreach ($expected[$link] as $id) {
                if (! isset($outcomes[$id])) {
                    throw ValidationException::withMessages(["$field.outcomes" => 'Declare every outcome cohort used by the estimation designs.']);
                }
                $used[$id] = true;
                $remaining[$contrast['key'].':'.$outcomes[$id]] = true;
            }
            unset($expected[$link]);
        }
        if ($expected !== []) {
            throw ValidationException::withMessages(["$field.contrasts" => 'Every estimation link in this design version needs a contrast.']);
        }
        if (array_diff_key($outcomes, $used) !== []) {
            throw ValidationException::withMessages(["$field.outcomes" => 'An outcome does not belong to the selected estimation designs.']);
        }

        $primary = $contract['primary_contrast_key'].':'.$contract['primary_outcome_key'];
        if (! isset($remaining[$primary])) {
            throw ValidationException::withMessages(["$field.primary_outcome_key" => 'The primary outcome must belong to the primary contrast.']);
        }
        unset($remaining[$primary]);
        foreach ($contract['secondary_hypotheses'] as $index => $pair) {
            $key = $pair['contrast_key'].':'.$pair['outcome_key'];
            if (! isset($remaining[$key])) {
                throw ValidationException::withMessages(["$field.secondary_hypotheses.$index" => 'Choose a planned, unique secondary hypothesis distinct from the primary.']);
            }
            unset($remaining[$key]);
        }
        if ($remaining !== []) {
            throw ValidationException::withMessages(["$field.secondary_hypotheses" => 'Enumerate every remaining contrast and outcome pair.']);
        }
    }
}
