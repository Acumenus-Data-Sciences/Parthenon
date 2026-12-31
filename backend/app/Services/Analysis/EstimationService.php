<?php

namespace App\Services\Analysis;

use App\Enums\DaimonType;
use App\Enums\ExecutionStatus;
use App\Models\App\AnalysisExecution;
use App\Models\App\CohortDefinition;
use App\Models\App\EstimationAnalysis;
use App\Models\App\ExecutionLog;
use App\Models\App\Source;
use App\Models\App\StudyRunItem;
use App\Services\RService;
use App\Services\SqlRenderer\SqlRendererService;
use App\Services\Studies\Runs\RunEvidenceMismatch;
use App\Support\EstimationResultNormalizer;
use Illuminate\Support\Facades\Log;

class EstimationService
{
    public function __construct(
        private readonly RService $rService,
        private readonly SqlRendererService $sqlRenderer,
    ) {}

    /**
     * Compute using only the frozen design. The run service owns persistence,
     * blinding and correction across contrasts, never the legacy normalizer.
     *
     * @return array<string, mixed>
     */
    public function executeReserved(StudyRunItem $item, Source $source): array
    {
        $input = $item->expected_input_json;
        RunEvidenceMismatch::check($item->source_id === $source->id && $item->state === 'running'
            && $item->analysis_execution_id !== null && $item->analysis_type === EstimationAnalysis::class,
            'local estimation reservation');

        return $this->rService->runEstimation($this->specification($source, $input['analysis']['design_json'], []) + [
            'study_run' => [
                'execution_ref' => $item->input_digest,
                'min_informative_negative_controls' => $input['min_informative_negative_controls'],
            ],
        ]);
    }

    /**
     * @param  array<string, mixed>  $design
     * @param  array<int|string, string>  $outcomeNames
     * @return array<string, mixed>
     */
    private function specification(Source $source, array $design, array $outcomeNames): array
    {
        return [
            'source' => HadesBridgeService::buildSourceSpec($source),
            'cohorts' => [
                'target_cohort_id' => $design['targetCohortId'],
                'comparator_cohort_id' => $design['comparatorCohortId'],
                'outcome_cohort_ids' => $design['outcomeCohortIds'],
                'outcome_names' => $outcomeNames,
            ],
            'model' => $design['model'] ?? [],
            'propensity_score' => $design['propensityScore'] ?? [],
            'covariate_settings' => $design['covariateSettings'] ?? [],
            'negative_control_outcomes' => $design['negativeControlOutcomes'] ?? [],
        ];
    }

    /**
     * Execute a population-level estimation analysis.
     */
    public function execute(
        EstimationAnalysis $analysis,
        Source $source,
        AnalysisExecution $execution,
    ): void {
        RunEvidenceMismatch::check(! $execution->studyRunItem()->exists(), 'standalone execution');
        $execution->update([
            'status' => ExecutionStatus::Running,
            'started_at' => now(),
        ]);

        $this->log($execution, 'info', 'Estimation execution started', [
            'analysis_id' => $analysis->id,
            'source_id' => $source->id,
        ]);

        try {
            $design = $analysis->getAttribute('design_json');

            // Parse design_json
            $targetCohortId = $design['targetCohortId'] ?? null;
            $comparatorCohortId = $design['comparatorCohortId'] ?? null;
            $outcomeCohortIds = $design['outcomeCohortIds'] ?? [];

            if ($targetCohortId === null || $comparatorCohortId === null || empty($outcomeCohortIds)) {
                throw new \RuntimeException(
                    'Estimation design requires targetCohortId, comparatorCohortId, and at least one outcomeCohortId.'
                );
            }

            // Resolve schemas from source daimons
            $source->load('daimons');
            $cdmSchema = $source->getTableQualifier(DaimonType::CDM);
            $vocabSchema = $source->getTableQualifier(DaimonType::Vocabulary) ?? $cdmSchema;
            $resultsSchema = $source->getTableQualifier(DaimonType::Results);

            if ($cdmSchema === null || $resultsSchema === null) {
                throw new \RuntimeException(
                    'Source is missing required CDM or Results schema configuration.'
                );
            }

            // Resolve outcome names from cohort definitions
            $outcomeNames = [];
            $cohortNames = CohortDefinition::whereIn('id', $outcomeCohortIds)
                ->pluck('name', 'id');
            foreach ($outcomeCohortIds as $oid) {
                $outcomeNames[(string) $oid] = $cohortNames[$oid] ?? "Outcome {$oid}";
            }

            // Build the spec for R sidecar call
            $spec = $this->specification($source, $design, $outcomeNames);

            $this->log($execution, 'info', 'Calling R sidecar for CohortMethod estimation', [
                'target_cohort_id' => $targetCohortId,
                'comparator_cohort_id' => $comparatorCohortId,
                'outcome_count' => count($outcomeCohortIds),
            ]);

            // Call R sidecar
            $result = $this->rService->runEstimation($spec);

            // The R statistical sidecar reported the analysis package is unavailable.
            // Do NOT mark this Completed — a "completed" execution with no estimates
            // misrepresents an empty run as a successful research result and inflates
            // success counts. Fail explicitly while preserving the validated design.
            if ($this->isNotImplemented($result)) {
                $this->log($execution, 'warning', 'R CohortMethod package unavailable; marking execution failed (design validated, no estimates produced)');

                $execution->update([
                    'status' => ExecutionStatus::Failed,
                    'completed_at' => now(),
                    'fail_message' => 'Population-level effect estimation could not produce results: the R statistical execution environment (CohortMethod) is not available in this deployment. Your study design was validated and saved, but no estimates were generated. Contact your administrator to enable the R analytics sidecar.',
                    'result_json' => [
                        'status' => 'r_not_implemented',
                        'message' => 'R CohortMethod package not configured. The study design was validated; no estimates were produced.',
                        'design_validated' => true,
                        'design_summary' => [
                            'target_cohort_id' => $targetCohortId,
                            'comparator_cohort_id' => $comparatorCohortId,
                            'outcome_cohort_ids' => $outcomeCohortIds,
                            'model_type' => $spec['model']['type'] ?? 'cox',
                            'propensity_score_enabled' => $spec['propensity_score']['enabled'] ?? false,
                            'covariate_count' => count(array_filter($spec['covariate_settings'], fn ($v) => $v === true)),
                        ],
                    ],
                ]);

                $this->log($execution, 'info', 'Estimation execution marked failed (R sidecar unavailable)');

                return;
            }

            // Store actual R results
            $execution->update([
                'status' => ExecutionStatus::Completed,
                'completed_at' => now(),
                'result_json' => EstimationResultNormalizer::normalize($result),
            ]);

            $this->log($execution, 'info', 'Estimation execution completed');

            Log::info('Estimation execution completed', [
                'analysis_id' => $analysis->id,
                'execution_id' => $execution->id,
            ]);
        } catch (\Throwable $e) {
            $this->log($execution, 'error', 'Estimation execution failed', [
                'error' => $e->getMessage(),
            ]);

            $execution->update([
                'status' => ExecutionStatus::Failed,
                'completed_at' => now(),
                'fail_message' => mb_substr($e->getMessage(), 0, 2000),
            ]);

            Log::error('Estimation execution failed', [
                'analysis_id' => $analysis->id,
                'execution_id' => $execution->id,
                'error' => $e->getMessage(),
            ]);

            throw $e;
        }
    }

    /**
     * Determine if the R sidecar response indicates a 501 not-implemented status.
     *
     * @param  array<string, mixed>  $result
     */
    private function isNotImplemented(array $result): bool
    {
        // The R stub returns a message indicating not implemented
        if (isset($result['status']) && $result['status'] === 'not_implemented') {
            return true;
        }

        // Also check for the legacy stub message pattern
        if (isset($result['message']) && str_contains((string) $result['message'], 'Not yet implemented')) {
            return true;
        }

        return false;
    }

    /**
     * Log a message to the execution logs.
     *
     * @param  array<string, mixed>  $context
     */
    private function log(
        AnalysisExecution $execution,
        string $level,
        string $message,
        array $context = [],
    ): void {
        ExecutionLog::create([
            'execution_id' => $execution->id,
            'level' => $level,
            'message' => $message,
            'context' => ! empty($context) ? $context : null,
        ]);
    }
}
