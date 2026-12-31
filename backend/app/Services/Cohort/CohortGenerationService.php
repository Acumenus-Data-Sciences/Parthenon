<?php

namespace App\Services\Cohort;

use App\Enums\DaimonType;
use App\Enums\ExecutionStatus;
use App\Enums\GateStage;
use App\Models\App\CohortDefinition;
use App\Models\App\CohortGeneration;
use App\Models\App\Source;
use App\Models\App\StudyRunItem;
use App\Services\Studies\Runs\RunEvidenceMismatch;
use App\Support\Hashing\DefinitionHasher;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class CohortGenerationService
{
    public function __construct(
        private readonly CohortSqlCompiler $compiler,
    ) {}

    /**
     * Generate a cohort by compiling and executing the cohort expression SQL.
     *
     * Claims an existing Queued row for the (cohort_def, source) pair if present
     * (created by CohortDefinitionController::generate before dispatch); otherwise
     * creates a fresh Running row. This avoids orphan queued rows when a job is
     * dispatched via the controller — the caller-visible row receives the actual
     * status updates rather than a sibling row.
     */
    public function generate(CohortDefinition $cohortDef, Source $source): CohortGeneration
    {
        $generation = CohortWriteReservation::guard($source->id, [$cohortDef->id], function () use ($cohortDef, $source) {
            $existing = CohortGeneration::where('cohort_definition_id', $cohortDef->id)
                ->where('source_id', $source->id)
                ->where('status', ExecutionStatus::Queued)
                ->where('created_at', '>=', now()->subMinutes(15))
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                $existing->update([
                    'status' => ExecutionStatus::Running,
                    'started_at' => now(),
                ]);

                return $existing;
            }

            return CohortGeneration::create([
                'cohort_definition_id' => $cohortDef->id,
                'source_id' => $source->id,
                'status' => ExecutionStatus::Running,
                'started_at' => now(),
            ]);
        });

        return $this->materialize($cohortDef, $source, $generation);
    }

    public function compile(CohortDefinition $cohortDef, Source $source): string
    {
        $cdm = $source->getTableQualifier(DaimonType::CDM);
        $results = $source->getTableQualifier(DaimonType::Results);
        if (! $cdm || ! $results) {
            throw new \RuntimeException('Source is missing required CDM or Results schema configuration.');
        }

        $expression = $cohortDef->getAttribute('expression_json');
        if (! is_array($expression)) {
            throw new \RuntimeException('A cohort expression is required.');
        }

        return $this->compiler->compile(
            $expression, $cdm, $source->getTableQualifier(DaimonType::Vocabulary) ?? $cdm,
            $results, $cohortDef->id, $source->source_dialect ?? 'postgresql',
        );
    }

    /** Claim only the reserved pending row. Never search the legacy queue. */
    public function generateReserved(CohortDefinition $cohortDef, Source $source, int $generationId, string $sqlDigest): CohortGeneration
    {
        $expression = $cohortDef->getAttribute('expression_json');
        RunEvidenceMismatch::check(is_array($expression), 'cohort expression');
        $claimed = CohortGeneration::query()->whereKey($generationId)
            ->whereIn('id', StudyRunItem::query()->select('cohort_generation_id')
                ->where('stage', GateStage::CohortDiagnostics->value)->where('state', 'running')
                ->where('source_id', $source->id)->where('item_key', 'cohort:'.$cohortDef->id)
                ->where('expected_input_json->sql_digest', $sqlDigest)
                ->whereHas('run', fn ($run) => $run->where('state', 'executing')
                    ->where('stage', GateStage::CohortDiagnostics->value)->whereNull('finished_at')))
            ->where('source_id', $source->id)->where('cohort_definition_id', $cohortDef->id)
            ->where('expression_sha256', app(DefinitionHasher::class)->hashExpression($expression))
            ->where('status', ExecutionStatus::Pending)
            ->update(['status' => ExecutionStatus::Running, 'started_at' => now()]);
        RunEvidenceMismatch::check($claimed === 1, 'cohort generation reservation');

        return $this->materialize($cohortDef, $source, CohortGeneration::findOrFail($generationId), $sqlDigest);
    }

    private function materialize(CohortDefinition $cohortDef, Source $source, CohortGeneration $generation, ?string $sqlDigest = null): CohortGeneration
    {
        try {
            $resultsSchema = $source->getTableQualifier(DaimonType::Results);

            Log::info('Cohort generation started', [
                'cohort_definition_id' => $cohortDef->id,
                'source_id' => $source->id,
                'generation_id' => $generation->id,
            ]);

            $sql = $this->compile($cohortDef, $source);
            if ($sqlDigest !== null) {
                RunEvidenceMismatch::check(hash('sha256', $sql) === $sqlDigest, 'compiled cohort SQL');
                $generation->compiled_sql = $sql;
            }

            // Execute the compiled SQL on the source connection with analytical tuning
            $connectionName = $source->source_connection ?? 'omop';
            $conn = DB::connection($connectionName);

            // Session-level tuning for analytical cohort queries:
            // - Higher work_mem reduces temp file spills during sorts/hashes
            // - More parallel workers for scanning large clinical tables
            $conn->unprepared("SET LOCAL work_mem = '1GB'");
            $conn->unprepared('SET LOCAL max_parallel_workers_per_gather = 4');

            $conn->unprepared($sql);

            // Count distinct persons in the generated cohort
            $count = DB::connection($connectionName)
                ->table("{$resultsSchema}.cohort")
                ->where('cohort_definition_id', $cohortDef->id)
                ->distinct()
                ->count('subject_id');

            $generation->update([
                'status' => ExecutionStatus::Completed,
                'completed_at' => now(),
                'person_count' => $count,
            ]);

            Log::info('Cohort generation completed', [
                'cohort_definition_id' => $cohortDef->id,
                'generation_id' => $generation->id,
                'person_count' => $count,
            ]);
        } catch (\Throwable $e) {
            Log::error('Cohort generation failed', [
                'cohort_definition_id' => $cohortDef->id,
                'generation_id' => $generation->id,
                'error' => $e->getMessage(),
            ]);

            $generation->update([
                'status' => ExecutionStatus::Failed,
                'completed_at' => now(),
                'fail_message' => mb_substr($e->getMessage(), 0, 2000),
            ]);
        }

        return $generation->refresh();
    }

    /**
     * Get the compiled SQL for a cohort expression without executing it.
     *
     * Useful for SQL preview / debugging.
     */
    public function previewSql(CohortDefinition $cohortDef, Source $source): string
    {
        $cdmSchema = $source->getTableQualifier(DaimonType::CDM);
        $vocabSchema = $source->getTableQualifier(DaimonType::Vocabulary) ?? $cdmSchema;
        $dialect = $source->source_dialect ?? 'postgresql';

        if ($cdmSchema === null) {
            throw new \RuntimeException('Source is missing required CDM schema configuration.');
        }

        return $this->compiler->preview(
            expression: $cohortDef->expression_json,
            cdmSchema: $cdmSchema,
            vocabSchema: $vocabSchema,
            dialect: $dialect,
        );
    }

    /**
     * Get cohort members for a generation.
     *
     * @return array{members: list<array<string, mixed>>, total: int}
     */
    public function getMembers(CohortGeneration $generation, int $limit = 100, int $offset = 0): array
    {
        $generation->load('source', 'cohortDefinition');

        $source = $generation->source;
        $resultsSchema = $source->getTableQualifier(DaimonType::Results);
        $connectionName = $source->source_connection ?? 'omop';

        $query = DB::connection($connectionName)
            ->table("{$resultsSchema}.cohort")
            ->where('cohort_definition_id', $generation->cohort_definition_id);

        $total = $query->count();

        $members = $query
            ->select([
                'subject_id',
                'cohort_start_date',
                'cohort_end_date',
            ])
            ->orderBy('subject_id')
            ->orderBy('cohort_start_date')
            ->offset($offset)
            ->limit($limit)
            ->get()
            ->toArray();

        return [
            'members' => array_map(fn ($m) => (array) $m, $members),
            'total' => $total,
        ];
    }

    /**
     * Cancel a running cohort generation.
     */
    public function cancel(CohortGeneration $generation): CohortGeneration
    {
        if ($generation->status === ExecutionStatus::Running) {
            $generation->update([
                'status' => ExecutionStatus::Cancelled,
                'completed_at' => now(),
                'fail_message' => 'Generation cancelled by user.',
            ]);
        }

        return $generation->fresh();
    }
}
