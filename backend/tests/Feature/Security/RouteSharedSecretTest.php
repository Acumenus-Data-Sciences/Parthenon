<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;

/*
| The three service-to-service routes that carry no session are protected by
| a shared secret checked in the controller. They must reject a request when
| the secret is wrong, missing, or not configured at all.
*/

uses(RefreshDatabase::class);

$poseidonPayload = ['dagster_run_id' => 'run-does-not-exist', 'status' => 'success'];

it('rejects the Poseidon webhook when no secret is configured', function () use ($poseidonPayload) {
    config(['services.poseidon.webhook_secret' => null]);

    $this->postJson('/api/v1/poseidon/webhooks/run-status', $poseidonPayload)->assertStatus(401);
    $this->postJson('/api/v1/poseidon/webhooks/run-status', $poseidonPayload, ['X-Poseidon-Secret' => ''])
        ->assertStatus(401);
});

it('rejects the Poseidon webhook with a wrong secret and accepts the right one', function () use ($poseidonPayload) {
    config(['services.poseidon.webhook_secret' => 'expected-secret']);

    $this->postJson('/api/v1/poseidon/webhooks/run-status', $poseidonPayload, ['X-Poseidon-Secret' => 'wrong'])
        ->assertStatus(401);

    // Past the secret check: the run does not exist, so 404 rather than 401.
    $this->postJson('/api/v1/poseidon/webhooks/run-status', $poseidonPayload, ['X-Poseidon-Secret' => 'expected-secret'])
        ->assertStatus(404);
});

it('rejects the Jupyter audit hook when no key is configured', function () {
    config(['services.jupyter.hub_api_key' => '']);

    $this->postJson('/api/v1/jupyter/audit', ['event' => 'login'])->assertStatus(401);
    $this->postJson('/api/v1/jupyter/audit', ['event' => 'login'], ['X-Hub-Api-Key' => ''])->assertStatus(401);
});

it('rejects the Jupyter audit hook with a wrong key', function () {
    config(['services.jupyter.hub_api_key' => 'expected-key']);

    $this->postJson('/api/v1/jupyter/audit', ['event' => 'login'], ['X-Hub-Api-Key' => 'wrong'])->assertStatus(401);
});

it('rejects a managed Shiny launch with an invalid token', function () {
    $this->postJson('/api/v1/shiny/launch-context', ['launch_token' => 'not-a-real-token'])->assertStatus(401);
});
