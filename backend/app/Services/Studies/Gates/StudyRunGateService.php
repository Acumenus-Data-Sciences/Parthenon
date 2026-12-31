<?php

declare(strict_types=1);

namespace App\Services\Studies\Gates;

use App\Audit\AuditDispatcher;
use App\Enums\GateStage;
use App\Enums\GateStatus;
use App\Exceptions\GateBlockedException;
use App\Models\App\StudyGate;
use App\Models\App\StudyRun;
use App\Models\User;
use App\Support\Hashing\DefinitionHasher;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Append-only decisions. The run revision serializes commands across gates,
 * while the gate revision and previous ID identify the exact decision chain.
 */
final readonly class StudyRunGateService
{
    public function __construct(
        private RunGateEvidence $evidence,
        private DefinitionHasher $hasher,
        private AuditDispatcher $audit,
    ) {}

    public function find(StudyRun $run, RunGateKey $key): ?StudyGate
    {
        $this->evidence->assertTenant($run);

        return $key->history($run)->first();
    }

    /** An individual gate can never confer clearance on another key or site. */
    public function mayProceed(StudyRun $run, RunGateKey $key): bool
    {
        $run = $run->fresh();
        if (! $run || ! config('studies.gating_enabled') || ! $this->active($run)) {
            return false;
        }

        $gate = $this->find($run, $key);
        if (! $gate || ! $gate->status->clears()) {
            return false;
        }

        try {
            $proof = $this->evidence->resolve($run, $key);
        } catch (ValidationException) {
            return false;
        }

        return $this->matches($gate, $proof) && match ($gate->status) {
            GateStatus::Passed => $gate->decision === 'auto' && $proof['status'] === GateStatus::Passed,
            GateStatus::Approved => $key->isReview() && $gate->decided_by !== null
                && in_array($gate->decision, ['human', 'break_glass', 'carry_forward'], true),
            GateStatus::Overridden => $key->canOverride() && $gate->decided_by !== null
                && in_array($gate->decision, ['human', 'break_glass'], true)
                && $proof['status'] === GateStatus::Failed && $this->validRationale($gate->override_rationale),
            default => false,
        };
    }

    public function assertMayRun(StudyRun $run, RunGateKey $key): void
    {
        if (! $this->mayProceed($run, $key)) {
            throw new GateBlockedException($key->stage, 'This run gate has not cleared for the requested scope.');
        }
    }

    /** Internal evaluation only. Callers cannot supply metrics, limits or a verdict. */
    public function evaluate(StudyRun $run, RunGateKey $key, int $expectedRevision): StudyGate
    {
        return DB::transaction(function () use ($run, $key, $expectedRevision) {
            $run = $this->lock($run);
            $proof = $this->evidence->resolve($run, $key);
            $original = $key->history($run)->where('revision', 1)->first();
            if ($original) {
                if (! $this->matches($original, $proof)) {
                    throw new ConflictHttpException('The evidence has changed. Start a new run.');
                }

                return $original;
            }

            $this->requireCurrent($run, $key, $expectedRevision);
            $digest = $this->proofDigest($proof);
            $origin = null;
            if (in_array($key->stage, [GateStage::Design, GateStage::Phenotype], true)) {
                // Reference the original signed row, never a legacy or copied approval.
                $origin = StudyGate::query()->where('study_id', $run->study_id)
                    ->whereNotNull('study_run_id')->where('study_run_id', '<>', $run->id)
                    ->where($key->attributes())->where('status', GateStatus::Approved->value)
                    ->whereIn('decision', ['human', 'break_glass'])->whereNotNull('decided_by')
                    ->where('evidence_json->proof_digest', $digest)->latest('id')->first();
            }

            return $this->append($run, $key, [
                'revision' => 1, 'status' => $origin ? GateStatus::Approved : $proof['status'],
                'metrics_json' => $proof['metrics'], 'threshold_json' => $proof['thresholds'],
                'decision' => $origin ? 'carry_forward' : 'auto', 'decided_by' => $origin?->decided_by,
                'evidence_json' => $proof['references'] + [
                    'proof_digest' => $digest, 'previous_gate_id' => null,
                    'origin_gate_id' => $origin?->id, 'origin_run_id' => $origin?->study_run_id,
                ],
            ], $run->actor_id, $origin ? 'carry_forward' : 'evaluate');
        });
    }

    public function approve(StudyRun $run, int $gateId, User $user, int $expectedRevision, string $commandId, ?string $rationale = null): StudyGate
    {
        return $this->decide($run, $gateId, $user, $expectedRevision, $commandId, $rationale, GateStatus::Approved);
    }

    public function override(StudyRun $run, int $gateId, User $user, int $expectedRevision, string $commandId, string $rationale): StudyGate
    {
        return $this->decide($run, $gateId, $user, $expectedRevision, $commandId, $rationale, GateStatus::Overridden);
    }

    private function decide(StudyRun $run, int $gateId, User $user, int $expectedRevision, string $commandId, ?string $rationale, GateStatus $decision): StudyGate
    {
        return DB::transaction(function () use ($run, $gateId, $user, $expectedRevision, $commandId, $rationale, $decision) {
            $run = $this->lock($run);
            $study = $run->study()->sharedLock()->firstOrFail();
            $actor = User::query()->findOrFail($user->id);
            $role = match (true) {
                $actor->hasRole('super-admin') => 'super-admin',
                $actor->id === $study->principal_investigator_id => 'principal_investigator',
                $actor->id === $study->lead_statistician_id => 'lead_statistician',
                default => null,
            };
            abort_unless($role !== null && $actor->can('studies.edit'), 403);
            $emergency = $role === 'super-admin';

            $override = $decision === GateStatus::Overridden;
            $rationale = $rationale === null ? null : trim($rationale);
            if (($emergency || $override || $rationale !== null) && ! $this->validRationale($rationale)) {
                throw ValidationException::withMessages(['rationale' => 'Provide a rationale of 10 to 2,000 characters.']);
            }
            if (! Str::isUuid($commandId)) {
                throw ValidationException::withMessages(['command_id' => 'Provide a UUID for this decision.']);
            }

            $commandId = strtolower($commandId);
            $intent = $this->hasher->hashExpression([$actor->id, $gateId, $expectedRevision, $decision->value, $rationale]);
            $replay = $run->gates()->where('evidence_json->command_id', $commandId)->first();
            if ($replay) {
                if (($replay->evidence_json['command_digest'] ?? null) !== $intent) {
                    throw new ConflictHttpException('This command ID was already used for another decision.');
                }

                return $replay;
            }

            $previous = $run->gates()->where('study_id', $study->id)->findOrFail($gateId);
            $key = RunGateKey::fromGate($previous);
            $this->requireCurrent($run, $key, $expectedRevision);
            if ($this->find($run, $key)?->id !== $gateId) {
                throw new ConflictHttpException('Refresh the current gate before deciding.');
            }

            $eligible = $override
                ? $key->canOverride() && $previous->status === GateStatus::Failed
                : $key->isReview() && $previous->status === GateStatus::Pending;
            if (! $eligible || $previous->decision !== 'auto') {
                throw ValidationException::withMessages(['gate' => 'This action is not available for the current gate.']);
            }
            $proof = $this->evidence->resolve($run, $key);
            if ($proof['status'] !== $previous->status || ! $this->matches($previous, $proof)) {
                throw new ConflictHttpException('This gate does not match its current evidence.');
            }

            $action = $override ? 'override' : 'approve';

            return $this->append($run, $key, [
                'revision' => $previous->revision + 1, 'status' => $decision,
                'metrics_json' => $previous->metrics_json, 'threshold_json' => $previous->threshold_json,
                'decision' => $emergency ? 'break_glass' : 'human',
                'decided_by' => $actor->id, 'override_rationale' => $rationale,
                'evidence_json' => $proof['references'] + [
                    'proof_digest' => $this->proofDigest($proof), 'previous_gate_id' => $previous->id,
                    'command_id' => $commandId, 'command_digest' => $intent, 'actor_role' => $role,
                ],
            ], $actor->id, $emergency ? 'break_glass.'.$action : $action);
        });
    }

    private function validRationale(?string $rationale): bool
    {
        return $rationale !== null && mb_strlen($rationale) >= 10 && mb_strlen($rationale) <= 2000;
    }

    private function lock(StudyRun $run): StudyRun
    {
        $locked = StudyRun::query()->where('study_id', $run->study_id)->lockForUpdate()->findOrFail($run->id);
        $this->evidence->assertTenant($locked);
        if (! config('studies.gating_enabled')) {
            throw new ConflictHttpException('Study run decisions require gating to be enabled.');
        }

        return $locked;
    }

    private function active(StudyRun $run): bool
    {
        return $run->finished_at === null && in_array($run->state, ['created', 'running', 'awaiting_review', 'halted'], true);
    }

    private function requireCurrent(StudyRun $run, RunGateKey $key, int $revision): void
    {
        if ($run->revision !== $revision || $run->stage !== $key->stage->value || ! $this->active($run)) {
            throw new ConflictHttpException('The run has changed or ended. Refresh before deciding.');
        }
    }

    /** @param array<string, mixed> $proof */
    private function proofDigest(array $proof): string
    {
        // Presentation text can change without changing scientific evidence.
        unset($proof['metrics']['reasons']);

        return $this->hasher->hashExpression([$proof['references'], $proof['thresholds'], $proof['metrics']]);
    }

    /** @param array<string, mixed> $proof */
    private function matches(StudyGate $gate, array $proof): bool
    {
        return ($gate->evidence_json['proof_digest'] ?? null) === $this->proofDigest($proof);
    }

    /** @param array<string, mixed> $attributes */
    private function append(StudyRun $run, RunGateKey $key, array $attributes, int $actorId, string $action): StudyGate
    {
        $correlation = (string) Str::ulid();
        $run->revision++;
        if (! $run->save()) {
            throw new RuntimeException('The run revision could not be persisted.');
        }
        $attributes['evidence_json'] += [
            'run_revision' => $run->revision, 'actor_id' => $actorId, 'correlation_id' => $correlation,
        ];
        $gate = $run->gates()->create($key->attributes() + $attributes + [
            'study_id' => $run->study_id, 'decided_at' => now(),
        ]);
        if (! $gate->exists) {
            throw new RuntimeException('The gate revision could not be persisted.');
        }
        $this->audit->recordInTransaction($gate->getConnection(), 'study.gate.'.$action, $actorId,
            $run->manifest_json['tenant_id'], [
                'study_id' => $run->study_id, 'run_id' => $run->id, 'gate_id' => $gate->id,
                'revision' => $gate->revision, 'action' => $action, 'correlation_id' => $correlation,
            ], $attributes['evidence_json']['actor_role'] ?? null);

        return $gate;
    }
}
