<?php

namespace App\Audit;

use App\Audit\Exceptions\AuditWriteException;
use App\Audit\Sinks\DatabaseAuditSink;
use App\Contracts\TenantResolverInterface;
use App\Models\App\UserAuditLog;
use DateTimeImmutable;
use Illuminate\Database\Connection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Public API for application code to record audit events.
 *
 * Builds an AuditEvent from the current auth + tenant context, then
 * fans out via AuditSinkRegistry. Replaces direct UserAuditLog::create
 * calls scattered across controllers/middleware/observers.
 */
class AuditDispatcher
{
    public function __construct(
        private readonly AuditSinkRegistry $registry,
        private readonly TenantResolverInterface $tenants,
    ) {}

    /**
     * Record an audit event.
     *
     * @param  array<string, mixed>  $metadata
     * @return array<string, bool> per-sink success/failure map
     */
    public function record(
        string $action,
        ?Request $request = null,
        array $metadata = [],
        string $outcome = 'success',
        ?string $resourceType = null,
        ?string $resourceId = null,
    ): array {
        $user = Auth::user();
        $actorRole = null;
        if ($user !== null && method_exists($user, 'getRoleNames')) {
            $actorRole = $user->getRoleNames()->first();
        }

        $event = new AuditEvent(
            eventId: (string) Str::ulid(),
            occurredAt: new DateTimeImmutable,
            action: $action,
            actorUserId: $user?->id,
            actorRole: $actorRole,
            tenantId: $this->tenants->currentId(),
            resourceType: $resourceType,
            resourceId: $resourceId,
            ipAddress: $request?->ip(),
            userAgent: $request?->userAgent(),
            route: $request?->path(),
            outcome: $outcome,
            metadata: $metadata,
        );

        return $this->registry->dispatch($event);
    }

    /**
     * For records which must never commit without their application audit.
     * Pass the initiating actor and pinned tenant even in a worker with no
     * authenticated request. An exception must abort the caller's transaction.
     *
     * @param  array<string, mixed>  $metadata
     */
    public function recordInTransaction(
        Connection $connection,
        string $action,
        int $actorUserId,
        int $tenantId,
        array $metadata,
        ?string $actorRole = null,
    ): void {
        $database = [];
        $external = [];
        foreach ($this->registry->sinks() as $sink) {
            if ($sink instanceof DatabaseAuditSink) {
                $database[] = $sink;
            } else {
                $external[] = $sink;
            }
        }

        if ($connection->transactionLevel() < 1 || $connection !== (new UserAuditLog)->getConnection()
            || $this->tenants->currentId() !== $tenantId || count($database) !== 1) {
            throw new AuditWriteException;
        }

        $event = new AuditEvent(
            eventId: (string) Str::ulid(), occurredAt: new DateTimeImmutable, action: $action,
            actorUserId: $actorUserId, actorRole: $actorRole, tenantId: $tenantId, metadata: $metadata,
        );
        try {
            $sink = $database[0];
            $written = $sink->isSynchronous() && $sink->isAvailable() && $sink->write($event)
                && UserAuditLog::query()->where('event_id', $event->eventId)->exists();
        } catch (Throwable) {
            $written = false;
        }
        if (! $written) {
            throw new AuditWriteException;
        }

        foreach ($external as $sink) {
            $connection->afterCommit(static function () use ($sink, $event): void {
                // The decision is durable now. A downstream failure must not
                // turn it into a failed request or skip other configured sinks.
                try {
                    if ($sink->isAvailable() && $sink->write($event)) {
                        return;
                    }
                } catch (Throwable) {
                    // Report only the event identity, never sink payloads.
                }
                Log::error('After-commit audit delivery failed', ['event_id' => $event->eventId, 'sink' => $sink::class]);
            });
        }
    }
}
