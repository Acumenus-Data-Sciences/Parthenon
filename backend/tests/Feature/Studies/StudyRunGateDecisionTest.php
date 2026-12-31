<?php

declare(strict_types=1);

use App\Audit\AuditDispatcher;
use App\Audit\AuditEvent;
use App\Audit\AuditSinkRegistry;
use App\Audit\Sinks\DatabaseAuditSink;
use App\Contracts\TenantResolverInterface;
use App\Enums\GateStage;
use App\Enums\GateStatus;
use App\Models\App\Study;
use App\Models\App\UserAuditLog;
use App\Models\User;
use App\Services\Studies\Gates\RunGateKey;
use App\Services\Studies\Gates\StudyRunGateService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\Feature\Audit\StubSignedAuditSink;
use Tests\Support\StudyRunGateFixture;

uses(DatabaseTransactions::class);

beforeEach(function () {
    $this->fixture = new StudyRunGateFixture($this);
    $this->run = $this->fixture->run();
    $this->key = new RunGateKey(GateStage::Design);
    $this->service = app(StudyRunGateService::class);
    $this->gate = $this->service->evaluate($this->run, $this->key, 1);
    $this->url = $this->fixture->url($this->run);
    $this->approve = "$this->url/{$this->gate->id}/approve";
    $this->command = ['expected_revision' => 2, 'command_id' => (string) Str::uuid()];
});

it('allows only the named PI or lead statistician with edit permission to approve a pending review', function (string $role) {
    $actor = $this->fixture->{$role};
    $this->actingAs($actor);
    $this->getJson($this->url)->assertOk()->assertJsonPath('revision', 2)
        ->assertJsonPath('data.0.status', 'pending')->assertJsonMissingPath('data.0.evidence_json');
    $response = $this->postJson($this->approve, $this->command)->assertOk()
        ->assertJsonPath('revision', 3)->assertJsonPath('data.status', 'approved')
        ->assertJsonPath('data.revision', 2)->assertJsonPath('data.decided_by', $actor->id)
        ->assertJsonPath('data.previous_gate_id', $this->gate->id);
    $this->postJson($this->approve, $this->command)->assertOk()->assertExactJson($response->json());
    $this->getJson($this->url)->assertOk()->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.current', true)->assertJsonPath('data.1.current', false)
        ->assertJsonPath('data.1.status', 'pending');
    expect($this->run->gates()->count())->toBe(2)
        ->and($this->service->find($this->run, $this->key)->evidence_json['actor_role'])
        ->toBe($role === 'pi' ? 'principal_investigator' : 'lead_statistician')
        ->and(UserAuditLog::where('action', 'study.gate.approve')->count())->toBe(1);
})->with(['pi', 'statistician']);

it('does not give the design creator, plain admin, arbitrary editor or a PI without permission a decision', function () {
    $admin = User::factory()->create()->givePermissionTo('studies.edit');
    $admin->assignRole(Role::findOrCreate('admin', 'web'));
    $editor = User::factory()->create()->givePermissionTo(['studies.view', 'studies.edit']);
    $this->actingAs($editor)->getJson($this->url)->assertNotFound();
    $this->fixture->pi->revokePermissionTo('studies.edit');
    foreach ([$this->fixture->creator, $admin, $editor, $this->fixture->pi] as $actor) {
        $this->actingAs($actor)->postJson($this->approve, $this->command)->assertForbidden();
    }
    expect($this->run->refresh()->revision)->toBe(2)->and($this->run->gates()->count())->toBe(1);
});

it('requires study membership for a plain admin even with an explicit view grant', function () {
    $admin = User::factory()->create()->givePermissionTo('studies.view');
    $admin->assignRole(Role::findOrCreate('admin', 'web'));
    $this->actingAs($admin)->getJson($this->url)->assertNotFound();
    $this->fixture->study->update(['lead_data_scientist_id' => $admin->id]);
    $this->getJson($this->url)->assertOk();

    $super = User::factory()->create()->givePermissionTo('studies.view');
    $super->assignRole(Role::findOrCreate('super-admin', 'web'));
    $this->actingAs($super)->getJson($this->url)->assertOk();
});

it('requires audited break-glass rationale and keeps it out of audit metadata', function () {
    $super = User::factory()->create()->givePermissionTo('studies.edit');
    $super->assignRole(Role::findOrCreate('super-admin', 'web'));
    $this->actingAs($super);
    foreach ([null, '  ', 'short', str_repeat('x', 2001)] as $invalid) {
        $this->postJson($this->approve, $this->command + ['rationale' => $invalid])
            ->assertUnprocessable()->assertJsonValidationErrors('rationale');
    }
    $rationale = 'Emergency review of the synthetic protocol.';
    $this->postJson($this->approve, $this->command + ['rationale' => $rationale])
        ->assertOk()->assertJsonPath('data.decision', 'break_glass')
        ->assertJsonPath('data.override_rationale', $rationale);
    $approved = $this->service->find($this->run, $this->key);
    $log = UserAuditLog::where('action', 'study.gate.break_glass.approve')->sole();
    expect($log->user_id)->toBe($super->id)
        ->and($log->metadata)->toEqual([
            'study_id' => $this->run->study_id, 'run_id' => $this->run->id, 'gate_id' => $approved->id,
            'revision' => 2, 'action' => 'break_glass.approve', 'correlation_id' => $approved->evidence_json['correlation_id'],
        ])->and(json_encode($log->metadata))->not->toContain($rationale);
});

it('rejects stale run and gate revisions and reuse of a command for another reviewer or payload', function () {
    $this->actingAs($this->fixture->pi);
    $this->postJson($this->approve, [])->assertUnprocessable()->assertJsonValidationErrors(['command_id', 'expected_revision']);
    $this->postJson($this->approve, ['expected_revision' => 1] + $this->command)->assertConflict();
    $this->postJson($this->approve, $this->command)->assertOk();
    $this->postJson($this->approve, $this->command + ['rationale' => 'Changed command after approval.'])->assertConflict();
    $this->actingAs($this->fixture->statistician);
    $this->postJson($this->approve, $this->command)->assertConflict();
    foreach ([2, 3] as $revision) {
        $this->postJson($this->approve, ['expected_revision' => $revision, 'command_id' => (string) Str::uuid()])->assertConflict();
    }
    expect($this->run->refresh()->revision)->toBe(3)->and($this->run->gates()->count())->toBe(2);
});

it('authenticates before UUID validation and rejects a malformed run ID without querying for that ID', function () {
    $malformed = str_replace($this->run->id, '1', $this->url);
    Auth::forgetGuards();
    foreach ([$this->url, $malformed] as $url) {
        $this->getJson($url)->assertUnauthorized();
        $this->postJson("$url/1/approve", $this->command)->assertUnauthorized();
        $this->postJson("$url/1/override", $this->command)->assertUnauthorized();
    }
    $this->actingAs($this->fixture->pi)->getJson($malformed)->assertNotFound();
});

it('refuses cross-study, cross-run and legacy gate IDs even for a PI of both studies', function () {
    $this->actingAs($this->fixture->pi);
    $other = Study::factory()->create(['principal_investigator_id' => $this->fixture->pi->id]);
    $wrong = "/api/v1/studies/{$other->slug}/runs/{$this->run->id}/gates";
    $this->getJson($wrong)->assertNotFound();
    $this->postJson("$wrong/{$this->gate->id}/approve", $this->command)->assertNotFound();

    $anotherRun = $this->fixture->run();
    $foreign = $this->service->evaluate($anotherRun, $this->key, 1);
    $legacy = $this->fixture->study->gates()->create(['stage' => GateStage::Design, 'gate_key' => 'default']);
    foreach ([$foreign, $legacy] as $gate) {
        $this->postJson("$this->url/{$gate->id}/approve", $this->command)->assertNotFound();
    }
    $this->postJson("$this->url/evaluate", ['status' => 'passed'])->assertMethodNotAllowed();
    expect($this->run->refresh()->revision)->toBe(2);
});

it('rolls back both revisions when the mandatory sink fails and allows the same command on retry', function () {
    $this->actingAs($this->fixture->pi);
    $registry = new AuditSinkRegistry;
    $external = new StubSignedAuditSink;
    $registry->register($external);
    $database = new class extends DatabaseAuditSink
    {
        public bool $fail = true;

        public function write(AuditEvent $event): bool
        {
            // Fail after the INSERT so the test proves all three writes roll back.
            return parent::write($event) && ! $this->fail;
        }
    };
    $registry->register($database);
    $audit = new AuditDispatcher($registry, app(TenantResolverInterface::class));
    $this->app->instance(AuditDispatcher::class, $audit);
    $this->postJson($this->approve, $this->command)->assertStatus(503);

    expect($this->run->refresh()->revision)->toBe(2)
        ->and($this->run->gates()->count())->toBe(1)
        ->and($this->gate->refresh()->status)->toBe(GateStatus::Pending)
        ->and(UserAuditLog::where('action', 'study.gate.approve')->count())->toBe(0)
        ->and($external->written)->toBeEmpty();

    $database->fail = false;
    $this->postJson($this->approve, $this->command)->assertOk();
    expect($this->run->refresh()->revision)->toBe(3)
        ->and(UserAuditLog::where('action', 'study.gate.approve')->count())->toBe(1)
        ->and($external->written)->toHaveCount(1);
});

it('does not let disabled gating or a terminal run authorize a new decision', function () {
    $this->actingAs($this->fixture->pi);
    config(['studies.gating_enabled' => false]);
    $this->postJson($this->approve, $this->command)->assertConflict();
    expect($this->service->mayProceed($this->run, $this->key))->toBeFalse();
    config(['studies.gating_enabled' => true]);
    foreach (['completed', 'cancelled', 'failed', 'unknown'] as $state) {
        $this->run->update(['state' => $state]);
        $this->postJson($this->approve, $this->command)->assertConflict();
    }
    expect($this->run->refresh()->revision)->toBe(2);
});

it('has no implicit S1 approval from design lock and refuses a changed analysis on review', function () {
    $this->actingAs($this->fixture->statistician);
    $this->fixture->link->analysis->update(['design_json' => ['changed' => true]]);
    $this->postJson($this->approve, $this->command)->assertUnprocessable();
    expect($this->service->mayProceed($this->run, $this->key))->toBeFalse()
        ->and($this->run->refresh()->revision)->toBe(2);
});
