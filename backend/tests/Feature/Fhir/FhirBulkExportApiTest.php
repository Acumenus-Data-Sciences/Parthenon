<?php

declare(strict_types=1);

namespace Tests\Feature\Fhir;

use App\Jobs\Fhir\RunFhirExportJob;
use App\Models\App\FhirExportJob;
use App\Models\App\Source;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FhirBulkExportApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    public function test_start_export_requires_authentication(): void
    {
        $this->postJson('/api/v1/fhir/$export', [])
            ->assertStatus(401);
    }

    public function test_start_export_validates_source_and_resource_types(): void
    {
        Bus::fake();
        $user = $this->userWithRole('researcher');

        $this->actingAs($user)
            ->postJson('/api/v1/fhir/$export', [
                'source_id' => 999999,
                'resource_types' => ['Patient', 'UnsupportedResource'],
                'patient_ids' => [1, 1, 0],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors([
                'source_id',
                'resource_types.1',
                'patient_ids.1',
                'patient_ids.2',
            ]);

        Bus::assertNotDispatched(RunFhirExportJob::class);
    }

    public function test_start_export_denies_sources_hidden_from_user_role(): void
    {
        Bus::fake();
        $user = $this->userWithRole('researcher');
        $source = Source::factory()->create([
            'restricted_to_roles' => ['admin'],
        ]);

        $this->actingAs($user)
            ->postJson('/api/v1/fhir/$export', [
                'source_id' => $source->id,
                'resource_types' => ['Patient'],
            ])
            ->assertStatus(403);

        Bus::assertNotDispatched(RunFhirExportJob::class);
    }

    public function test_start_export_creates_owned_job_for_visible_source(): void
    {
        Bus::fake();
        $user = $this->userWithRole('researcher');
        $source = Source::factory()->create();

        $response = $this->actingAs($user)
            ->postJson('/api/v1/fhir/$export', [
                'source_id' => $source->id,
                'resource_types' => ['Patient'],
                'patient_ids' => [123],
            ])
            ->assertStatus(202);

        $job = FhirExportJob::findOrFail($response->json('id'));

        $this->assertSame($source->id, $job->source_id);
        $this->assertSame($user->id, $job->user_id);
        $this->assertSame(['Patient'], $job->resource_types);
        $this->assertSame([123], $job->patient_ids);

        $response->assertHeader('Content-Location', "/api/v1/fhir/\$export/{$job->id}");
        Bus::assertDispatched(RunFhirExportJob::class);
    }

    public function test_export_status_is_owner_or_super_admin_only(): void
    {
        $owner = $this->userWithRole('researcher');
        $stranger = $this->userWithRole('researcher');
        $superAdmin = $this->userWithRole('super-admin');
        $job = $this->createExportJob($owner);

        $this->actingAs($stranger)
            ->getJson("/api/v1/fhir/\$export/{$job->id}")
            ->assertStatus(403);

        $this->actingAs($owner)
            ->getJson("/api/v1/fhir/\$export/{$job->id}")
            ->assertStatus(200)
            ->assertJsonPath('id', $job->id);

        $this->actingAs($superAdmin)
            ->getJson("/api/v1/fhir/\$export/{$job->id}")
            ->assertStatus(200)
            ->assertJsonPath('id', $job->id);
    }

    public function test_download_returns_only_listed_export_file_for_owner(): void
    {
        Storage::fake('local');
        $owner = $this->userWithRole('researcher');
        $job = $this->createExportJob($owner);
        $path = "fhir-exports/{$job->id}/Patient.ndjson";
        $body = '{"resourceType":"Patient","id":"1"}'."\n";

        $job->update([
            'files' => [[
                'resource_type' => 'Patient',
                'url' => $path,
                'count' => 1,
            ]],
        ]);
        Storage::disk('local')->put($path, $body);

        $response = $this->actingAs($owner)
            ->get("/api/v1/fhir/\$export/{$job->id}/download/Patient")
            ->assertStatus(200);

        $this->assertSame($body, $response->streamedContent());
    }

    public function test_download_rejects_unlisted_export_files(): void
    {
        Storage::fake('local');
        $owner = $this->userWithRole('researcher');
        $job = $this->createExportJob($owner);
        $path = "fhir-exports/{$job->id}/Observation.ndjson";

        $job->update([
            'files' => [[
                'resource_type' => 'Patient',
                'url' => "fhir-exports/{$job->id}/Patient.ndjson",
                'count' => 1,
            ]],
        ]);
        Storage::disk('local')->put($path, '{"resourceType":"Observation"}'."\n");

        $this->actingAs($owner)
            ->get("/api/v1/fhir/\$export/{$job->id}/download/Observation")
            ->assertStatus(404);
    }

    public function test_bulk_export_requires_the_export_permission(): void
    {
        Bus::fake();
        $viewer = $this->userWithRole('viewer');
        $source = Source::factory()->create();

        $this->actingAs($viewer)
            ->postJson('/api/v1/fhir/$export', ['source_id' => $source->id])
            ->assertStatus(403);

        Bus::assertNotDispatched(RunFhirExportJob::class);
        $this->assertSame(0, FhirExportJob::count());
    }

    public function test_admin_role_can_start_an_export(): void
    {
        Bus::fake();
        $admin = $this->userWithRole('admin');
        $source = Source::factory()->create();

        $this->actingAs($admin)
            ->postJson('/api/v1/fhir/$export', ['source_id' => $source->id])
            ->assertStatus(202);
    }

    public function test_start_and_download_are_audited(): void
    {
        Bus::fake();
        Storage::fake('local');
        $owner = $this->userWithRole('researcher');
        $source = Source::factory()->create();

        $id = $this->actingAs($owner)
            ->postJson('/api/v1/fhir/$export', ['source_id' => $source->id, 'resource_types' => ['Patient']])
            ->assertStatus(202)
            ->json('id');

        $this->assertAudited('fhir.export.start', $id, $owner);

        $path = "fhir-exports/{$id}/Patient.ndjson";
        Storage::disk('local')->put($path, "{}\n");
        FhirExportJob::findOrFail($id)->update([
            'status' => 'completed',
            'finished_at' => now(),
            'expires_at' => now()->addDays(7),
            'files' => [['resource_type' => 'Patient', 'url' => $path, 'count' => 1]],
        ]);

        $this->actingAs($owner)
            ->get("/api/v1/fhir/\$export/{$id}/download/Patient")
            ->assertStatus(200);

        $this->assertAudited('fhir.export.download', $id, $owner);
    }

    public function test_denied_access_to_another_users_export_is_audited(): void
    {
        $owner = $this->userWithRole('researcher');
        $stranger = $this->userWithRole('researcher');
        $job = $this->createExportJob($owner);

        $this->actingAs($stranger)
            ->getJson("/api/v1/fhir/\$export/{$job->id}")
            ->assertStatus(403);

        $this->assertDatabaseHas('user_audit_logs', [
            'action' => 'fhir.export.access_denied',
            'user_id' => $stranger->id,
        ]);
    }

    public function test_cancel_marks_a_running_export_cancelled(): void
    {
        $owner = $this->userWithRole('researcher');
        $job = $this->createExportJob($owner);
        $job->update(['status' => 'processing']);

        $this->actingAs($owner)
            ->deleteJson("/api/v1/fhir/\$export/{$job->id}")
            ->assertStatus(202)
            ->assertJsonPath('status', 'cancelled');

        $fresh = $job->fresh();
        $this->assertSame('cancelled', $fresh->status);
        $this->assertSame($owner->id, $fresh->cancelled_by);
        $this->assertNotNull($fresh->cancelled_at);
        $this->assertAudited('fhir.export.cancel', $job->id, $owner);
    }

    public function test_cancel_is_owner_or_super_admin_only(): void
    {
        $owner = $this->userWithRole('researcher');
        $stranger = $this->userWithRole('researcher');
        $job = $this->createExportJob($owner);
        $job->update(['status' => 'processing']);

        $this->actingAs($stranger)
            ->deleteJson("/api/v1/fhir/\$export/{$job->id}")
            ->assertStatus(403);

        $this->assertSame('processing', $job->fresh()->status);
    }

    public function test_deleting_a_completed_export_removes_its_files(): void
    {
        Storage::fake('local');
        $owner = $this->userWithRole('researcher');
        $job = $this->createExportJob($owner);
        $path = "fhir-exports/{$job->id}/Patient.ndjson";
        Storage::disk('local')->put($path, "{}\n");
        $job->update(['files' => [['resource_type' => 'Patient', 'url' => $path, 'count' => 1]]]);

        $this->actingAs($owner)
            ->deleteJson("/api/v1/fhir/\$export/{$job->id}")
            ->assertStatus(202)
            ->assertJsonPath('status', 'expired');

        Storage::disk('local')->assertMissing($path);

        $this->actingAs($owner)
            ->get("/api/v1/fhir/\$export/{$job->id}/download/Patient")
            ->assertStatus(410);
    }

    public function test_download_is_refused_after_the_retention_window(): void
    {
        Storage::fake('local');
        $owner = $this->userWithRole('researcher');
        $job = $this->createExportJob($owner);
        $path = "fhir-exports/{$job->id}/Patient.ndjson";
        Storage::disk('local')->put($path, "{}\n");
        $job->update([
            'finished_at' => now()->subDays(8),
            'expires_at' => now()->subDay(),
            'files' => [['resource_type' => 'Patient', 'url' => $path, 'count' => 1]],
        ]);

        $this->actingAs($owner)
            ->get("/api/v1/fhir/\$export/{$job->id}/download/Patient")
            ->assertStatus(410);
    }

    public function test_prune_command_expires_only_exports_past_retention(): void
    {
        Storage::fake('local');
        $owner = $this->userWithRole('researcher');

        $stale = $this->createExportJob($owner);
        $stale->update(['finished_at' => now()->subDays(8), 'expires_at' => now()->subDay()]);
        $legacy = $this->createExportJob($owner);
        $legacy->update(['finished_at' => now()->subDays(30), 'expires_at' => null]);
        $fresh = $this->createExportJob($owner);
        $fresh->update(['finished_at' => now(), 'expires_at' => now()->addDays(7)]);

        foreach ([$stale, $legacy, $fresh] as $job) {
            Storage::disk('local')->put("fhir-exports/{$job->id}/Patient.ndjson", "{}\n");
        }

        $this->artisan('fhir:prune-exports', ['--dry-run' => true])->assertSuccessful();
        Storage::disk('local')->assertExists("fhir-exports/{$stale->id}/Patient.ndjson");

        $this->artisan('fhir:prune-exports')->assertSuccessful();

        $this->assertSame('expired', $stale->fresh()->status);
        $this->assertSame('expired', $legacy->fresh()->status);
        $this->assertSame('completed', $fresh->fresh()->status);
        Storage::disk('local')->assertMissing("fhir-exports/{$stale->id}/Patient.ndjson");
        Storage::disk('local')->assertMissing("fhir-exports/{$legacy->id}/Patient.ndjson");
        Storage::disk('local')->assertExists("fhir-exports/{$fresh->id}/Patient.ndjson");
    }

    private function assertAudited(string $action, string $jobId, User $actor): void
    {
        $this->assertDatabaseHas('user_audit_logs', [
            'action' => $action,
            'user_id' => $actor->id,
        ]);
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    private function createExportJob(User $user): FhirExportJob
    {
        $source = Source::factory()->create();

        return FhirExportJob::create([
            'source_id' => $source->id,
            'status' => 'completed',
            'resource_types' => ['Patient'],
            'user_id' => $user->id,
        ]);
    }
}
