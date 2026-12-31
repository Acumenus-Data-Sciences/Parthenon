<?php

declare(strict_types=1);

namespace App\Models\App;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property int $source_id
 * @property string $status
 * @property list<string>|null $resource_types
 * @property list<int>|null $patient_ids
 * @property list<array{resource_type: string, url: string, count?: int}>|null $files
 * @property Carbon|null $since
 * @property Carbon|null $started_at
 * @property Carbon|null $finished_at
 * @property Carbon|null $expires_at
 * @property Carbon|null $cancelled_at
 * @property int|null $cancelled_by
 * @property string|null $error_message
 * @property int $user_id
 */
class FhirExportJob extends Model
{
    use HasUuids;

    public const STATUS_PENDING = 'pending';

    public const STATUS_PROCESSING = 'processing';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_FAILED = 'failed';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_EXPIRED = 'expired';

    protected $table = 'fhir_export_jobs';

    protected $fillable = [
        'source_id',
        'status',
        'resource_types',
        'since',
        'patient_ids',
        'files',
        'started_at',
        'finished_at',
        'expires_at',
        'cancelled_at',
        'cancelled_by',
        'error_message',
        'user_id',
    ];

    protected function casts(): array
    {
        return [
            'resource_types' => 'array',
            'patient_ids' => 'array',
            'files' => 'array',
            'since' => 'datetime',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'expires_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function isActive(): bool
    {
        return in_array($this->status, [self::STATUS_PENDING, self::STATUS_PROCESSING], true);
    }
}
