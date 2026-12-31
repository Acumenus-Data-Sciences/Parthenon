<?php

declare(strict_types=1);

namespace App\Services\StudyDesign;

use App\Enums\StudyDesignAssetStatus;
use App\Enums\StudyDesignVerificationStatus;
use App\Models\App\CohortDefinition;
use App\Models\App\EstimationAnalysis;
use App\Models\App\Study;
use App\Models\App\StudyAnalysis;
use App\Models\App\StudyDesignAsset;
use App\Models\App\StudyDesignVersion;
use App\Support\AnalysisTypeMap;
use App\Support\Hashing\DefinitionHasher;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

final class StudyExecutionContract
{
    private const FIELD = StudyExecutionContractValidator::FIELD;

    public function __construct(
        private readonly StudyExecutionContractValidator $validator,
        private readonly DefinitionHasher $hasher,
    ) {}

    /**
     * Bind the reviewed keys to verified assets in this version. Never infer
     * either primary from PICO ordering, a result star or an execution date.
     *
     * @param  Collection<int, StudyDesignAsset>  $assets
     * @return array<string, mixed>|null
     */
    public function prepare(Study $study, StudyDesignVersion $version, Collection $assets): ?array
    {
        $spec = $version->getAttribute('normalized_spec_json') ?? [];
        $plan = $spec['validation_plan'] ?? [];
        $links = $study->analyses()->where('analysis_type', EstimationAnalysis::class)->get()->keyBy('id');
        $analyses = $assets->filter(fn (StudyDesignAsset $asset): bool => in_array($asset->asset_type, ['analysis_plan', 'imported_study_analysis'], true)
            && ($this->isEstimation($asset->materialized_type)
                || ($asset->materialized_type === StudyAnalysis::class && $links->has((int) $asset->materialized_id))
                || $this->isEstimation($asset->draft_payload_json['analysis_type'] ?? null))
        );
        $declared = collect($spec['analysis_plan'] ?? [])->contains(
            fn (mixed $entry): bool => $this->isEstimation(data_get($entry, 'analysis_type'))
        );

        if ($analyses->isEmpty() && ! $declared && (! is_array($plan) || ! array_key_exists('execution_contract', $plan))) {
            return null;
        }

        $input = $plan['execution_contract'] ?? null;
        if ($version->locked_at !== null && is_array($input)) {
            // Rebuild these server-owned bindings from the referenced records.
            unset($input['bindings']);
        }

        $contract = $this->validator->validate($input);
        $bindings = $this->bindAnalyses($links->load('analysis'), $analyses);
        $this->validator->validateHypotheses($contract, array_column($bindings, 'outcome_cohort_ids', 'study_analysis_id'));

        $contract['bindings'] = [
            'study_id' => $study->id,
            'study_design_version_id' => $version->id,
            'analyses' => $bindings,
            'cohorts' => $this->bindCohorts($study, $assets, $bindings),
            'sites' => $this->bindSites($study, $contract['required_site_ids']),
        ];

        return $contract;
    }

    /** @param  array<string, mixed>  $contract */
    public function digest(array $contract): string
    {
        return $this->hasher->hashExpression($contract);
    }

    /**
     * Mandatory entry point for future run creation. Read the stored version
     * again so a stale model cannot attest to a different study or design.
     *
     * @return array<string, mixed>
     */
    public function requireForRun(Study $study, StudyDesignVersion $version): array
    {
        $stored = StudyDesignVersion::query()
            ->whereHas('session', fn ($query) => $query->where('study_id', $study->id))
            ->whereKey($version->id)->first();

        if (! $stored || $stored->status !== 'locked' || $stored->locked_at === null) {
            throw ValidationException::withMessages([self::FIELD => 'Choose a locked design version belonging to this study.']);
        }

        $contract = data_get($stored->normalized_spec_json, 'validation_plan.execution_contract');
        $digest = $stored->provenance_json['execution_contract_sha256'] ?? null;
        if (! is_array($contract) || ! is_string($digest)) {
            throw ValidationException::withMessages([self::FIELD => 'This locked version has no reviewed execution contract. Lock a new version to start an inferential run.']);
        }
        if (! hash_equals($digest, $this->digest($contract))) {
            throw ValidationException::withMessages([self::FIELD => 'The locked execution contract does not match its recorded digest.']);
        }

        $assets = StudyDesignAsset::query()->where('session_id', $stored->session_id)->where('version_id', $stored->id)->get();
        $current = $this->prepare($study, $stored, $assets);
        if ($current === null || ! hash_equals($digest, $this->digest($current))) {
            throw ValidationException::withMessages([self::FIELD => 'The analysis, cohort or site bindings have changed. Review and lock a new version.']);
        }

        return $contract;
    }

    private function isEstimation(mixed $type): bool
    {
        return is_string($type) && AnalysisTypeMap::slug($type) === 'estimation';
    }

    /**
     * @param  Collection<int, StudyAnalysis>  $links
     * @param  Collection<int, StudyDesignAsset>  $assets
     * @return list<array<string, mixed>>
     */
    private function bindAnalyses(Collection $links, Collection $assets): array
    {
        $byAnalysis = $links->groupBy('analysis_id');
        $bindings = [];
        $field = self::FIELD.'.contrasts';
        foreach ($assets as $asset) {
            // The controller imports a StudyAnalysis link. Materialization and
            // the import service can instead point at the underlying analysis.
            $byLink = $asset->materialized_type === StudyAnalysis::class;
            $analysisId = $byLink ? ($asset->draft_payload_json['analysis_id'] ?? null) : $asset->materialized_id;
            $matches = $byAnalysis->get((int) $analysisId, collect());
            $importedId = $byLink ? $asset->materialized_id : ($asset->draft_payload_json['study_analysis_id'] ?? null);
            if ($importedId !== null) {
                $matches = $matches->whereStrict('id', $importedId);
            }
            $link = $matches->first();
            if (! $this->verified($asset)
                || ($byLink && $importedId === null)
                || (! $byLink && ! $this->isEstimation($asset->materialized_type))
                || $matches->count() !== 1 || ! $link instanceof StudyAnalysis
                || ! $link->analysis instanceof EstimationAnalysis || isset($bindings[$link->id])) {
                throw ValidationException::withMessages([$field => 'Each estimation must have one verified, unambiguous study-analysis link in this version.']);
            }

            $design = $link->analysis->getAttribute('design_json');
            $target = $design['targetCohortId'] ?? null;
            $comparator = $design['comparatorCohortId'] ?? null;
            $outcomes = $design['outcomeCohortIds'] ?? [];
            if (! is_int($target) || ! is_int($comparator) || $target === $comparator
                || ! is_array($outcomes) || ! array_is_list($outcomes) || $outcomes === []
                || array_filter($outcomes, 'is_int') !== $outcomes || count(array_unique($outcomes)) !== count($outcomes)) {
                throw ValidationException::withMessages([$field => 'Every estimation must specify distinct target and comparator cohorts and unambiguous outcome IDs.']);
            }

            $designHash = $this->hasher->hashExpression($design);
            $reviewed = $asset->draft_payload_json['design_json'] ?? null;
            if ((! $byLink || $reviewed !== null) && (! is_array($reviewed) || $this->hasher->hashExpression($reviewed) !== $designHash)) {
                throw ValidationException::withMessages([$field => 'The estimation design differs from its verified asset. Review the changed design before locking.']);
            }
            $bindings[$link->id] = [
                'study_analysis_id' => $link->id,
                'analysis_id' => $link->analysis_id,
                'design_json' => $design,
                'design_sha256' => $designHash,
                'target_cohort_id' => $target,
                'comparator_cohort_id' => $comparator,
                'outcome_cohort_ids' => $outcomes,
            ];
        }
        ksort($bindings);

        return array_values($bindings);
    }

    private function verified(StudyDesignAsset $asset): bool
    {
        return $asset->verification_status === StudyDesignVerificationStatus::VERIFIED
            && in_array($asset->status, [StudyDesignAssetStatus::ACCEPTED, StudyDesignAssetStatus::MATERIALIZED], true);
    }

    private function cohortRole(string $role): string
    {
        return match (strtolower(trim($role))) {
            'population', 'exposure', 'intervention' => 'target',
            default => strtolower(trim($role)),
        };
    }

    /**
     * @param  Collection<int, StudyDesignAsset>  $assets
     * @param  list<array<string, mixed>>  $analyses
     * @return list<array<string, mixed>>
     */
    private function bindCohorts(Study $study, Collection $assets, array $analyses): array
    {
        $verified = $assets->filter(fn (StudyDesignAsset $asset): bool => in_array($asset->asset_type, ['cohort_draft', 'imported_study_cohort'], true)
            && $asset->materialized_type === CohortDefinition::class && $this->verified($asset)
        )->groupBy(fn (StudyDesignAsset $asset): string => $this->cohortRole((string) $asset->role).':'.$asset->materialized_id);
        $cohorts = $study->cohorts()->with('cohortDefinition')->get()
            ->groupBy(fn ($cohort): string => $this->cohortRole($cohort->role).':'.$cohort->cohort_definition_id);
        $bindings = [];
        foreach ($analyses as $analysis) {
            $roles = [
                'target' => [$analysis['target_cohort_id']],
                'comparator' => [$analysis['comparator_cohort_id']],
                'outcome' => $analysis['outcome_cohort_ids'],
            ];
            foreach ($roles as $role => $ids) {
                foreach ($ids as $id) {
                    $key = $role.':'.$id;
                    $definition = $cohorts->get($key)?->first()?->cohortDefinition;
                    $asset = $verified->get($key)?->first();
                    if (! $definition || $definition->isDeprecated() || ! $asset) {
                        throw ValidationException::withMessages([self::FIELD.'.contrasts' => "The $role cohort must be linked to the study and verified for this version in its declared role."]);
                    }
                    $live = $definition->getAttribute('expression_json');
                    $expression = $asset->draft_payload_json['expression_json'] ?? null;
                    $hash = is_array($live) ? $this->hasher->hashExpression($live) : null;
                    if (! is_array($expression) || $this->hasher->hashExpression($expression) !== $hash) {
                        throw ValidationException::withMessages([self::FIELD.'.contrasts' => "The $role cohort definition differs from its verified asset. Review it before locking."]);
                    }
                    $bindings[$key] = [
                        'role' => $role,
                        'cohort_definition_id' => $id,
                        'definition_sha256' => $hash,
                    ];
                }
            }
        }
        ksort($bindings);

        return array_values($bindings);
    }

    /**
     * @param  list<int>  $requiredIds
     * @return list<array{site_id: int, source_id: int, status: string}>
     */
    private function bindSites(Study $study, array $requiredIds): array
    {
        $sites = $study->sites()->whereIn('id', $requiredIds)->orderBy('id')->get();
        if ($sites->count() !== count($requiredIds)) {
            throw ValidationException::withMessages([self::FIELD.'.required_site_ids' => 'Every required site must belong to this study.']);
        }

        $bindings = [];
        foreach ($sites as $site) {
            if (in_array($site->status, ['withdrawn', 'declined'], true)) {
                throw ValidationException::withMessages([self::FIELD.'.required_site_ids' => 'A withdrawn or declined site cannot be required for this design.']);
            }
            $bindings[] = ['site_id' => $site->id, 'source_id' => $site->source_id, 'status' => $site->status];
        }

        return $bindings;
    }
}
