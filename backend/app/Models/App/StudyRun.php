<?php

declare(strict_types=1);

namespace App\Models\App;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StudyRun extends Model
{
    use HasUuids;

    protected $fillable = [
        'study_id',
        'study_design_session_id',
        'study_design_version_id',
        'actor_id',
        'idempotency_key',
        'input_digest',
        'execution_contract_sha256',
        'manifest_json',
        'state',
        'stage',
        'revision',
        'evidence_snapshot_json',
        'started_at',
        'finished_at',
    ];

    protected function casts(): array
    {
        return [
            'manifest_json' => 'array',
            'evidence_snapshot_json' => 'array',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Study, $this> */
    public function study(): BelongsTo
    {
        return $this->belongsTo(Study::class);
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    /** @return BelongsTo<StudyDesignVersion, $this> */
    public function designVersion(): BelongsTo
    {
        return $this->belongsTo(StudyDesignVersion::class, 'study_design_version_id');
    }

    /** @return HasMany<StudyRunItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(StudyRunItem::class);
    }

    /** @return HasMany<StudyGate, $this> */
    public function gates(): HasMany
    {
        return $this->hasMany(StudyGate::class);
    }

    /** @return HasMany<StudyResult, $this> */
    public function results(): HasMany
    {
        return $this->hasMany(StudyResult::class);
    }
}
