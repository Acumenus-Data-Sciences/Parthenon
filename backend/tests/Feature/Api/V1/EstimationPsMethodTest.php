<?php

declare(strict_types=1);

use App\Enums\ExecutionStatus;
use App\Jobs\Analysis\RunEstimationJob;
use App\Models\App\AnalysisExecution;
use App\Models\App\EstimationAnalysis;
use App\Models\App\Source;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->researcher = User::factory()->create();
    $this->researcher->assignRole('researcher');
});

/**
 * @param  array<string, mixed>  $propensityScore
 * @return array<string, mixed>
 */
function estimationPayload(array $propensityScore): array
{
    return [
        'name' => 'Target vs comparator',
        'design_json' => [
            'targetCohortId' => 1,
            'comparatorCohortId' => 2,
            'outcomeCohortIds' => [3],
            'propensityScore' => $propensityScore,
        ],
    ];
}

it('refuses to save an estimation that asks for IPTW', function (string $verb) {
    $existing = EstimationAnalysis::create([
        ...estimationPayload(['enabled' => true, 'method' => 'matching']),
        'author_id' => $this->researcher->id,
    ]);
    $url = $verb === 'post' ? '/api/v1/estimations' : "/api/v1/estimations/{$existing->id}";

    $this->actingAs($this->researcher)
        ->json($verb, $url, estimationPayload(['enabled' => true, 'method' => 'iptw']))
        ->assertStatus(422)
        ->assertJsonPath('errors', [
            'design_json.propensityScore.method' => ['IPTW is not implemented. Choose propensity-score matching or stratification.'],
        ]);

    expect($existing->fresh()->design_json['propensityScore']['method'])->toBe('matching');
})->with(['post', 'put']);

it('still saves matching and stratification', function (string $method) {
    $this->actingAs($this->researcher)
        ->postJson('/api/v1/estimations', estimationPayload(['enabled' => true, 'method' => $method]))
        ->assertStatus(201);
})->with(['matching', 'stratification']);

it('refuses to run an analysis saved with IPTW before the option was withdrawn', function (string $method) {
    Queue::fake();
    $source = Source::factory()->create();
    $legacy = EstimationAnalysis::create([
        ...estimationPayload(['enabled' => true, 'method' => $method]),
        'author_id' => $this->researcher->id,
    ]);

    $this->actingAs($this->researcher)
        ->postJson("/api/v1/estimations/{$legacy->id}/execute", ['source_id' => $source->id])
        ->assertStatus(422)
        ->assertJsonPath('message', 'IPTW is not implemented. Choose propensity-score matching or stratification.');

    Queue::assertNotPushed(RunEstimationJob::class);
    expect(AnalysisExecution::count())->toBe(0);
})->with(['iptw', 'IPTW']);

it('runs supported designs, including one whose disabled propensity score still names IPTW', function (array $propensityScore) {
    Queue::fake();
    $source = Source::factory()->create();
    $analysis = EstimationAnalysis::create([
        ...estimationPayload($propensityScore),
        'author_id' => $this->researcher->id,
    ]);

    $this->actingAs($this->researcher)
        ->postJson("/api/v1/estimations/{$analysis->id}/execute", ['source_id' => $source->id])
        ->assertStatus(202)
        ->assertJsonPath('data.status', ExecutionStatus::Queued->value);

    Queue::assertPushed(RunEstimationJob::class);
})->with([
    'matching' => [['enabled' => true, 'method' => 'matching']],
    'default method' => [['enabled' => true]],
    'disabled' => [['enabled' => false, 'method' => 'iptw']],
]);
