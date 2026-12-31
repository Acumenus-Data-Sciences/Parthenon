<?php

declare(strict_types=1);

use App\Audit\AuditDispatcher;
use App\Audit\AuditEvent;
use App\Audit\AuditSinkRegistry;
use App\Audit\Exceptions\AuditWriteException;
use App\Audit\Sinks\DatabaseAuditSink;
use App\Contracts\TenantResolverInterface;
use App\Models\App\UserAuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Audit\StubSignedAuditSink;

uses(DatabaseTransactions::class);

beforeEach(function () {
    $this->actorId = User::factory()->create()->id;
    $this->tenant = app(TenantResolverInterface::class)->currentId();
    $this->registry = new AuditSinkRegistry;
    $this->external = new StubSignedAuditSink;
    $this->registry->register($this->external);
    $this->audit = new AuditDispatcher($this->registry, app(TenantResolverInterface::class));
});

it('persists the initiator on the writer connection and delivers other sinks only after commit', function () {
    $this->actingAs(User::factory()->create());
    $this->registry->register(new DatabaseAuditSink);
    DB::transaction(function () {
        $this->audit->recordInTransaction(DB::connection(), 'test.worker', $this->actorId, $this->tenant, ['revision' => 3]);
        $row = UserAuditLog::where('action', 'test.worker')->sole();
        expect($row->user_id)->toBe($this->actorId)
            ->and($row->tenant_id)->toBe($this->tenant)
            ->and($row->metadata)->toBe(['revision' => 3])
            ->and($this->external->written)->toBeEmpty();
    });
    expect($this->external->written)->toHaveCount(1)
        ->and($this->external->written[0]->actorUserId)->toBe($this->actorId)
        ->and($this->external->written[0]->eventId)->toBe(UserAuditLog::where('action', 'test.worker')->value('event_id'));
});

it('rolls back the database audit and discards external callbacks on outer rollback', function () {
    $this->registry->register(new DatabaseAuditSink);
    expect(fn () => DB::transaction(function () {
        DB::transaction(fn () => $this->audit->recordInTransaction(
            DB::connection(), 'test.rollback', $this->actorId, $this->tenant, [],
        ));
        expect($this->external->written)->toBeEmpty();

        throw new LogicException('Rollback this synthetic decision.');
    }))->toThrow(LogicException::class);

    DB::transaction(fn () => null);
    expect(UserAuditLog::where('action', 'test.rollback')->exists())->toBeFalse()
        ->and($this->external->written)->toBeEmpty();
});

it('rejects an absent, unreliable or ambiguous database sink and the wrong tenant or connection', function (string $case) {
    if ($case !== 'absent') {
        $this->registry->register(new class($case) extends DatabaseAuditSink
        {
            public function __construct(private readonly string $case) {}

            public function isAvailable(): bool
            {
                return $this->case !== 'unavailable';
            }

            public function isSynchronous(): bool
            {
                return $this->case !== 'async';
            }

            public function write(AuditEvent $event): bool
            {
                return match ($this->case) {
                    'throws' => throw new RuntimeException('synthetic sink failure'),
                    'false' => false,
                    'no-write' => true,
                    default => parent::write($event),
                };
            }
        });
    }
    if ($case === 'duplicate') {
        $this->registry->register(new DatabaseAuditSink);
    }

    $tenant = $case === 'tenant' ? $this->tenant + 1 : $this->tenant;
    $connection = $case === 'connection' ? clone DB::connection() : DB::connection();
    expect(fn () => DB::transaction(fn () => $this->audit->recordInTransaction(
        $connection, 'test.rejected', $this->actorId, $tenant, [],
    )))->toThrow(AuditWriteException::class)
        ->and($this->external->written)->toBeEmpty()
        ->and(UserAuditLog::where('action', 'test.rejected')->exists())->toBeFalse();
})->with(['absent', 'duplicate', 'unavailable', 'async', 'false', 'throws', 'no-write', 'tenant', 'connection']);

it('does not retry a committed decision or skip later sinks when an external sink throws', function () {
    $this->registry->register(new DatabaseAuditSink);
    $this->registry->register(new class extends StubSignedAuditSink
    {
        public function write(AuditEvent $event): bool
        {
            throw new RuntimeException('synthetic downstream failure');
        }
    });
    $last = new StubSignedAuditSink;
    $this->registry->register($last);
    DB::transaction(fn () => $this->audit->recordInTransaction(
        DB::connection(), 'test.durable', $this->actorId, $this->tenant, [],
    ));
    expect(UserAuditLog::where('action', 'test.durable')->count())->toBe(1)
        ->and($last->written)->toHaveCount(1);
});
