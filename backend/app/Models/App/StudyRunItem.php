<?php

declare(strict_types=1);

namespace App\Models\App;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StudyRunItem extends Model
{
    protected $fillable = [
        'study_run_id',
        'study_id',
        'stage',
        'item_key',
        'scope',
        'site_id',
        'source_id',
        'source_release_id',
        'study_analysis_id',
        'analysis_type',
        'analysis_id',
        'input_digest',
        'expected_input_json',
        'state',
        'revision',
        'cohort_generation_id',
        'dqd_run_id',
        'analysis_execution_id',
        'study_execution_id',
        'result_digest',
        'result_manifest_json',
        'started_at',
        'finished_at',
    ];

    protected function casts(): array
    {
        return [
            'expected_input_json' => 'array',
            'result_manifest_json' => 'array',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<StudyRun, $this> */
    public function run(): BelongsTo
    {
        return $this->belongsTo(StudyRun::class, 'study_run_id');
    }

    /** @return BelongsTo<StudySite, $this> */
    public function site(): BelongsTo
    {
        return $this->belongsTo(StudySite::class, 'site_id');
    }

    /** @return BelongsTo<AnalysisExecution, $this> */
    public function analysisExecution(): BelongsTo
    {
        return $this->belongsTo(AnalysisExecution::class);
    }

    /** @return BelongsTo<StudyExecution, $this> */
    public function studyExecution(): BelongsTo
    {
        return $this->belongsTo(StudyExecution::class);
    }

    /** @return BelongsTo<CohortGeneration, $this> */
    public function cohortGeneration(): BelongsTo
    {
        return $this->belongsTo(CohortGeneration::class);
    }

    /** @return HasMany<StudyResult, $this> */
    public function results(): HasMany
    {
        return $this->hasMany(StudyResult::class);
    }
}
