<?php

namespace App\Models\App;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Study extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'title',
        'short_title',
        'slug',
        'study_type',
        'study_design',
        'phase',
        'priority',
        'description',
        'scientific_rationale',
        'hypothesis',
        'primary_objective',
        'secondary_objectives',
        'study_start_date',
        'study_end_date',
        'target_enrollment_sites',
        'actual_enrollment_sites',
        'protocol_version',
        'protocol_finalized_at',
        'funding_source',
        'clinicaltrials_gov_id',
        'tags',
        'settings',
        'metadata',
        'status',
        'created_by',
        'principal_investigator_id',
        'lead_data_scientist_id',
        'lead_statistician_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'secondary_objectives' => 'array',
            'tags' => 'array',
            'settings' => 'array',
            'metadata' => 'array',
            'study_start_date' => 'date',
            'study_end_date' => 'date',
            'protocol_finalized_at' => 'datetime',
        ];
    }

    protected static function boot(): void
    {
        parent::boot();

        static::creating(function (Study $study) {
            if (empty($study->slug) && ! empty($study->title)) {
                $base = Str::slug($study->title);
                $slug = $base;
                $counter = 1;
                while (static::withTrashed()->where('slug', $slug)->exists()) {
                    $slug = "{$base}-{$counter}";
                    $counter++;
                }
                $study->slug = $slug;
            }
        });
    }

    /**
     * Use slug for route model binding.
     */
    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /**
     * Append 'name' to JSON for backward compatibility.
     *
     * @var list<string>
     */
    protected $appends = ['name'];

    /**
     * Backward-compat: allow accessing title as 'name'.
     */
    public function getNameAttribute(): string
    {
        return $this->title ?? '';
    }

    // ── Relationships ────────────────────────────────────────────────────

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function createdByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function principalInvestigator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'principal_investigator_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function leadDataScientist(): BelongsTo
    {
        return $this->belongsTo(User::class, 'lead_data_scientist_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function leadStatistician(): BelongsTo
    {
        return $this->belongsTo(User::class, 'lead_statistician_id');
    }

    /**
     * @return HasMany<StudyAnalysis, $this>
     */
    public function analyses(): HasMany
    {
        return $this->hasMany(StudyAnalysis::class);
    }

    /**
     * @return HasMany<StudyDesignSession, $this>
     */
    public function designSessions(): HasMany
    {
        return $this->hasMany(StudyDesignSession::class);
    }

    /**
     * @return HasMany<StudySite, $this>
     */
    public function sites(): HasMany
    {
        return $this->hasMany(StudySite::class);
    }

    /**
     * @return HasMany<StudyTeamMember, $this>
     */
    public function teamMembers(): HasMany
    {
        return $this->hasMany(StudyTeamMember::class);
    }

    /**
     * @return HasMany<StudyCohort, $this>
     */
    public function cohorts(): HasMany
    {
        return $this->hasMany(StudyCohort::class);
    }

    /**
     * @return HasMany<StudyExecution, $this>
     */
    public function executions(): HasMany
    {
        return $this->hasMany(StudyExecution::class);
    }

    /**
     * @return HasMany<StudyResult, $this>
     */
    public function results(): HasMany
    {
        return $this->hasMany(StudyResult::class)->whereNull('study_results.study_run_id');
    }

    /**
     * @return HasMany<StudyGate, $this>
     */
    public function gates(): HasMany
    {
        return $this->hasMany(StudyGate::class)->whereNull('study_gates.study_run_id');
    }

    /** @return HasMany<StudyRun, $this> */
    public function runs(): HasMany
    {
        return $this->hasMany(StudyRun::class);
    }

    /**
     * @return HasMany<StudyPackage, $this>
     */
    public function packages(): HasMany
    {
        return $this->hasMany(StudyPackage::class);
    }

    /**
     * @return HasMany<StudySynthesis, $this>
     */
    public function syntheses(): HasMany
    {
        return $this->hasMany(StudySynthesis::class);
    }

    /**
     * @return HasMany<StudyArtifact, $this>
     */
    public function artifacts(): HasMany
    {
        return $this->hasMany(StudyArtifact::class);
    }

    /**
     * @return HasMany<StudyMilestone, $this>
     */
    public function milestones(): HasMany
    {
        return $this->hasMany(StudyMilestone::class);
    }

    /**
     * @return HasMany<StudyComment, $this>
     */
    public function comments(): HasMany
    {
        return $this->hasMany(StudyComment::class);
    }

    /**
     * @return HasMany<StudyActivityLog, $this>
     */
    public function activityLog(): HasMany
    {
        return $this->hasMany(StudyActivityLog::class);
    }

    // ── Scopes ───────────────────────────────────────────────────────────

    /**
     * @param  Builder<Study>  $query
     * @return Builder<Study>
     */
    public function scopeSearch($query, string $term)
    {
        return $query->where(function ($q) use ($term) {
            $q->where('title', 'ilike', "%{$term}%")
                ->orWhere('short_title', 'ilike', "%{$term}%")
                ->orWhere('description', 'ilike', "%{$term}%");
        });
    }

    /**
     * Limit to studies accessible by a given user. A user is considered
     * a collaborator if they are the creator, principal investigator,
     * lead data scientist, lead statistician, or an explicit team member
     * recorded in `study_team_members`.
     *
     * Used by PublicationDraftPolicy and other authorization helpers that
     * need to distinguish "study collaborators" from arbitrary readers.
     *
     * @param  Builder<Study>  $query
     * @return Builder<Study>
     */
    public function scopeAccessibleBy($query, int $userId)
    {
        return $query->where(function ($q) use ($userId) {
            $q->where('created_by', $userId)
                ->orWhere('principal_investigator_id', $userId)
                ->orWhere('lead_data_scientist_id', $userId)
                ->orWhere('lead_statistician_id', $userId)
                ->orWhereExists(function ($sub) use ($userId) {
                    $sub->select(\DB::raw(1))
                        ->from('study_team_members')
                        ->whereColumn('study_team_members.study_id', 'studies.id')
                        ->where('study_team_members.user_id', $userId);
                });
        });
    }
}
