<?php

declare(strict_types=1);

namespace App\Services\Studies\Runs;

use App\Contracts\TenantResolverInterface;
use App\Enums\LibraryStatus;
use App\Enums\StudyDesignAssetStatus;
use App\Enums\StudyDesignVerificationStatus;
use App\Models\App\CohortDefinition;
use App\Models\App\ConceptSet;
use App\Models\App\Source;
use App\Models\App\Study;
use App\Models\App\StudyDesignVersion;
use App\Models\App\StudyRun;
use App\Models\User;
use App\Services\Analysis\HadesBridgeService;
use App\Services\Cohort\CohortGenerationService;
use App\Services\StudyDesign\StudyExecutionContract;
use App\Support\Hashing\DefinitionHasher;

/** Rebuildable local preflight. No secrets, run IDs or computation outputs in the approval digest. */
final readonly class LocalStudyRunManifest
{
    public function __construct(
        private StudyExecutionContract $contracts,
        private CohortGenerationService $generator,
        private RunQualityEvidence $quality,
        private TenantResolverInterface $tenants,
        private DefinitionHasher $hash,
    ) {}

    public function source(int $id, User $actor): Source
    {
        $source = Source::query()->visibleToUser($actor)->with('daimons')->findOrFail($id);
        $source->source_connection ??= 'omop';
        RunEvidenceMismatch::check($source->db_host || is_array(config("database.connections.{$source->source_connection}")), 'source connection');

        return $source;
    }

    /** @return array<string, mixed> */
    public function build(Study $study, StudyDesignVersion $version, Source $source): array
    {
        $contract = $this->contracts->requireForRun($study, $version);
        RunEvidenceMismatch::check($contract['site_mode'] === 'single_source', 'single-source design');
        foreach ($contract['bindings']['analyses'] as $analysis) {
            RunEstimationEvidence::requireAdjustment($analysis['design_json']);
        }
        $links = $study->analyses()->orderBy('id')->pluck('id')->all();
        RunEvidenceMismatch::check($links !== [] && $links === array_column($contract['bindings']['analyses'], 'study_analysis_id'),
            'every study analysis must be a locked estimation contrast');
        $release = $source->releases()->orderByDesc('id')->first();
        RunEvidenceMismatch::check($release !== null && trim((string) $release->release_key) !== ''
            && trim((string) $release->vocabulary_version) !== '', 'source release and vocabulary');
        $location = array_intersect_key(HadesBridgeService::buildSourceSpec($source),
            array_flip(['dbms', 'server', 'port', 'cdm_schema', 'vocab_schema', 'results_schema', 'cohort_table']));
        $cohorts = $this->cohorts($contract, $version, $source);
        $sets = $this->conceptSets($study, $version, array_column($cohorts, 'cohort_definition_id'));

        return [
            'local_version' => 1, 'tenant_id' => $this->tenants->currentId(),
            'study_id' => $study->id, 'study_design_version_id' => $version->id,
            'package_manifest_sha256' => $version->provenance_json['package_manifest_sha256'] ?? null,
            'design_digest' => $this->hash->hashExpression($version->getAttribute('normalized_spec_json')),
            'execution_contract_sha256' => $this->contracts->digest($contract),
            'execution_contract' => $contract,
            'sources' => [[
                'site_id' => null, 'source_id' => $source->id, 'source_release_id' => $release->id,
                'release_key' => $release->release_key, 'vocabulary_version' => $release->vocabulary_version,
                'location_digest' => $this->hash->hashExpression($location),
            ]],
            'cohorts' => $cohorts, 'concept_sets' => $sets,
            'phenotype_digest' => $this->hash->hashExpression([$cohorts, $sets]),
            'compiled_sql_digest' => $this->hash->hashExpression(array_column($cohorts, 'sql_digest', 'cohort_definition_id')),
            'checks' => $this->quality->plan($source),
        ];
    }

    public function verify(StudyRun $run): Source
    {
        $actor = $run->actor()->firstOrFail();
        $source = $this->source($run->manifest_json['sources'][0]['source_id'], $actor);
        $live = $this->build($run->study()->firstOrFail(), $run->designVersion()->firstOrFail(), $source);
        RunEvidenceMismatch::check($run->input_digest === $this->hash->hashExpression($live)
            && $run->input_digest === $this->hash->hashExpression($run->manifest_json)
            && $run->execution_contract_sha256 === $live['execution_contract_sha256'], 'current study inputs');

        return $source;
    }

    /**
     * The cohort digest covers embedded concepts. The import controller
     * records linked library sets on StudyCohort without separate assets.
     * Freeze both these links and any materialized design assets for S2.
     *
     * @param  list<int>  $cohortIds
     * @return list<array<string, mixed>>
     */
    private function conceptSets(Study $study, StudyDesignVersion $version, array $cohortIds): array
    {
        $links = [];
        foreach ($study->cohorts()->whereIn('cohort_definition_id', $cohortIds)->orderBy('id')->get() as $cohort) {
            $references = $cohort->concept_set_ids ?? [];
            RunEvidenceMismatch::check(is_array($references) && array_is_list($references), 'concept set references');
            foreach ($references as $id) {
                RunEvidenceMismatch::check(is_int($id) || (is_string($id) && ctype_digit($id)), 'concept set link');
                $links[(int) $id][] = $cohort->id;
            }
        }
        $assets = $version->assets()->where('session_id', $version->session_id)
            ->where('materialized_type', ConceptSet::class)->orderBy('id')->get()->groupBy('materialized_id');
        $ids = array_unique([...array_keys($links), ...$assets->keys()->all()]);
        $sets = ConceptSet::query()->with(['items' => fn ($q) => $q->orderBy('id')])
            ->whereKey($ids)->orderBy('id')->get();
        RunEvidenceMismatch::check($sets->count() === count($ids), 'existing concept set links');
        $pinned = [];
        foreach ($sets as $set) {
            RunEvidenceMismatch::check($set->status !== LibraryStatus::ARCHIVED, 'available concept set');
            $definition = $set->getAttribute('expression_json');
            RunEvidenceMismatch::check(is_array($definition) || $definition === null, 'concept set expression');
            $expression = $this->hash->hashExpression($definition);
            $reviewed = [];
            foreach ($assets->get($set->id, []) as $asset) {
                RunEvidenceMismatch::check(in_array($asset->status, [StudyDesignAssetStatus::ACCEPTED, StudyDesignAssetStatus::MATERIALIZED], true)
                    && $asset->verification_status === StudyDesignVerificationStatus::VERIFIED, 'reviewed concept set');
                if ($asset->asset_type === 'imported_concept_set') {
                    RunEvidenceMismatch::check(is_array($asset->draft_payload_json['expression_json'] ?? null)
                        && $expression === $this->hash->hashExpression($asset->draft_payload_json['expression_json']), 'imported concept set');
                }
                $reviewed[] = ['asset_id' => $asset->id, 'role' => $asset->role, 'payload_sha256' => $this->hash->hashExpression($asset->draft_payload_json)];
            }
            $pinned[] = [
                'concept_set_id' => $set->id, 'reviewed_assets' => $reviewed,
                'study_cohort_ids' => $links[$set->id] ?? [], 'expression_sha256' => $expression,
                'items_sha256' => $this->hash->hashExpression($set->items->map->only([
                    'concept_id', 'is_excluded', 'include_descendants', 'include_mapped',
                ])->all()),
            ];
        }

        return $pinned;
    }

    /**
     * One physical generation per definition, even if two links share it.
     *
     * @param  array<string, mixed>  $contract
     * @return list<array<string, mixed>>
     */
    private function cohorts(array $contract, StudyDesignVersion $version, Source $source): array
    {
        $plan = [];
        foreach ($contract['bindings']['cohorts'] as $binding) {
            $id = $binding['cohort_definition_id'];
            $plan[$id] ??= $binding;
            $plan[$id]['roles'][] = $binding['role'];
        }
        foreach ($version->assets()->where('materialized_type', CohortDefinition::class)->where('role', 'subgroup')->get() as $asset) {
            if (! in_array($asset->status, [StudyDesignAssetStatus::ACCEPTED, StudyDesignAssetStatus::MATERIALIZED], true)) {
                continue;
            }
            $id = $asset->materialized_id;
            RunEvidenceMismatch::check($asset->verification_status === StudyDesignVerificationStatus::VERIFIED
                && is_int($id) && ! isset($plan[$id]) && is_array($asset->draft_payload_json['expression_json'] ?? null), 'verified stratum');
            $plan[$id] = [
                'role' => 'optional_stratum', 'cohort_definition_id' => $id,
                'definition_sha256' => $this->hash->hashExpression($asset->draft_payload_json['expression_json']),
                'empty_reason' => trim((string) ($asset->draft_payload_json['empty_reason'] ?? '')),
            ];
        }
        foreach ($contract['bindings']['analyses'] as $analysis) {
            $controls = $analysis['design_json']['negativeControlOutcomes'] ?? [];
            RunEvidenceMismatch::check(is_array($controls) && array_is_list($controls), 'negative control list');
            $seen = [];
            foreach ($controls as $id) {
                RunEvidenceMismatch::check(is_int($id) && $id > 0 && ! isset($seen[$id])
                    && (! isset($plan[$id]) || $plan[$id]['role'] === 'negative_control'), 'distinct negative control cohort');
                $seen[$id] = true;
                $plan[$id] = ['role' => 'negative_control', 'cohort_definition_id' => $id];
            }
        }
        ksort($plan);
        $definitions = CohortDefinition::query()->whereKey(array_keys($plan))->get()->keyBy('id');
        foreach ($plan as $id => $input) {
            $definition = $definitions->get($id);
            RunEvidenceMismatch::check($definition !== null && ! $definition->isDeprecated()
                && is_array($definition->expression_json), 'available cohort definition');
            $hash = $this->hash->hashExpression($definition->expression_json);
            RunEvidenceMismatch::check(($input['definition_sha256'] ?? $hash) === $hash, 'cohort expression');
            $plan[$id]['definition_sha256'] = $hash;
            $plan[$id]['sql_digest'] = hash('sha256', $this->generator->compile($definition, $source));
        }

        return array_values($plan);
    }
}
