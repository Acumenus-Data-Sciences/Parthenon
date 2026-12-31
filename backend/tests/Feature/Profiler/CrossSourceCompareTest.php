<?php

declare(strict_types=1);

use App\Models\App\FieldProfile;
use App\Models\App\IngestionProject;
use App\Models\App\Source;
use App\Models\App\SourceProfile;
use App\Models\User;
use App\Services\Profiler\ScanComparisonService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

/**
 * @param  list<array{0: string, 1: string, 2: string}>  $fields
 */
function makeScanProfile(int $sourceId, array $fields): SourceProfile
{
    $profile = SourceProfile::create([
        'source_id' => $sourceId,
        'file_name' => 'scan.csv',
        'file_format' => 'csv',
        'row_count' => 100,
        'column_count' => count($fields),
    ]);

    foreach ($fields as $index => $field) {
        FieldProfile::create([
            'source_profile_id' => $profile->id,
            'table_name' => $field[0],
            'column_name' => $field[1],
            'column_index' => $index,
            'inferred_type' => $field[2],
            'non_null_count' => 100,
            'null_count' => 0,
            'null_percentage' => 0,
            'distinct_count' => 100,
            'distinct_percentage' => 100,
        ]);
    }

    return $profile;
}

it('requires authentication to compare profiles', function () {
    $this->getJson('/api/v1/scan-profiles/compare?current=1&baseline=2')
        ->assertStatus(401);
});

it('requires profiler.view permission', function () {
    $this->actingAs(User::factory()->create())
        ->getJson('/api/v1/scan-profiles/compare?current=1&baseline=2')
        ->assertStatus(403);
});

it('validates that both profile ids exist', function () {
    $user = User::factory()->create();
    $user->assignRole('researcher');

    $this->actingAs($user)
        ->getJson('/api/v1/scan-profiles/compare?current=999999&baseline=999998')
        ->assertStatus(422)
        ->assertJsonValidationErrors(['current', 'baseline']);
});

it('compares two profiles from different sources and labels each side', function () {
    $user = User::factory()->create();
    $user->assignRole('researcher');

    $sourceA = Source::factory()->create(['source_name' => 'Source A']);
    $sourceB = Source::factory()->create(['source_name' => 'Source B']);

    $baseline = makeScanProfile($sourceA->id, [['person', 'id', 'integer'], ['person', 'name', 'varchar']]);
    $current = makeScanProfile($sourceB->id, [['person', 'id', 'integer'], ['person', 'email', 'varchar']]);

    $this->actingAs($user)
        ->getJson("/api/v1/scan-profiles/compare?current={$current->id}&baseline={$baseline->id}")
        ->assertStatus(200)
        ->assertJsonStructure([
            'data' => ['summary', 'regressions', 'improvements', 'schema_changes'],
            'current_label',
            'baseline_label',
        ])
        ->assertJsonPath('current_label', 'Source B')
        ->assertJsonPath('baseline_label', 'Source A');
});

it('compares a project to a source using only aggregate changes from the recorded values', function () {
    $user = User::factory()->create();
    $user->assignRole('researcher');
    $source = Source::factory()->create(['source_name' => 'Reference source']);
    $project = IngestionProject::create(['name' => 'New extract', 'created_by' => $user->id]);
    $fields = [['ehr.visit', 'visit_code', 'varchar']];
    $baseline = makeScanProfile($source->id, $fields);
    $current = makeScanProfile($source->id, $fields);
    $baseline->update(['total_rows' => 100, 'overall_grade' => 'A']);
    $current->update([
        'source_id' => null, 'ingestion_project_id' => $project->id,
        'total_rows' => 200, 'overall_grade' => 'B',
    ]);
    $baseline->fields()->firstOrFail()->update([
        'sample_values' => ['old-category' => 30, 'shared-category' => 70],
        'distinct_count' => 10,
    ]);
    $current->fields()->firstOrFail()->update([
        'top_values' => [
            ['value' => 'shared-category', 'frequency' => 80],
            ['value' => 'new-category', 'frequency' => 120],
        ],
        'null_percentage' => 8.5, 'distinct_count' => 7,
    ]);

    $response = $this->actingAs($user)
        ->getJson("/api/v1/scan-profiles/compare?current={$current->id}&baseline={$baseline->id}")
        ->assertOk()
        ->assertJsonPath('baseline_label', 'Reference source')
        ->assertJsonPath('current_label', 'New extract')
        ->assertJsonPath('data.summary.grade_change.current', 'B')
        ->assertJsonPath('data.summary.row_count_delta.delta_pct', 100)
        ->assertJsonPath('data.summary.regressions', 2)
        ->assertJsonPath('data.regressions.0.delta', 8.5)
        ->assertJsonPath('data.regressions.1.delta', -3)
        ->assertJsonPath('data.summary.compared_distributions', 1)
        ->assertJsonPath('data.summary.vocabulary_changes', 1)
        ->assertJsonPath('data.vocabulary_changes.0', [
            'table' => 'ehr.visit', 'column' => 'visit_code',
            'baseline' => 2, 'current' => 2, 'added' => 1, 'removed' => 1,
        ])
        ->assertJsonPath('data.summary.distribution_changes', 1)
        ->assertJsonPath('data.distribution_changes.0', [
            'table' => 'ehr.visit', 'column' => 'visit_code',
            'baseline_top_pct' => 70, 'current_top_pct' => 60, 'total_variation_pct' => 60,
        ]);

    expect($response->getContent())->not->toContain('old-category', 'shared-category', 'new-category');
});

it('distinguishes frequency shifts from changes in row counts and handles zero-based category keys', function () {
    $source = Source::factory()->create();
    $fields = [['visit', 'scaled', 'varchar'], ['visit', 'changed', 'integer']];
    $before = makeScanProfile($source->id, $fields);
    $after = makeScanProfile($source->id, $fields);
    $before->fields()->where('column_name', 'scaled')->firstOrFail()->update(['sample_values' => ['a' => 2, 'b' => 3]]);
    $after->fields()->where('column_name', 'scaled')->firstOrFail()->update(['sample_values' => ['b' => 30, 'a' => 20]]);
    foreach ([[$before, [80, 20]], [$after, [20, 80]]] as [$profile, $counts]) {
        $profile->fields()->where('column_name', 'changed')->firstOrFail()
            ->update(['sample_values' => $counts, 'distinct_count' => 2]);
    }

    $diff = app(ScanComparisonService::class)->compare($after, $before);
    expect($diff['summary']['compared_distributions'])->toBe(2)
        ->and($diff['vocabulary_changes'])->toBeEmpty()
        ->and($diff['distribution_changes'])->toHaveCount(1)
        ->and($diff['distribution_changes'][0]['column'])->toBe('changed')
        ->and($diff['distribution_changes'][0]['total_variation_pct'])->toBe(60.0);
});

it('distinguishes an unknown row count from a measured drop to zero', function () {
    $source = Source::factory()->create();
    $known = makeScanProfile($source->id, []);
    $other = makeScanProfile($source->id, []);
    $other->update(['total_rows' => null, 'row_count' => null]);
    $service = app(ScanComparisonService::class);

    expect($service->compare($other, $known)['summary']['row_count_delta'])
        ->toBe(['baseline' => 100, 'current' => null, 'delta_pct' => null])
        ->and($service->compare($known, $other)['summary']['row_count_delta'])
        ->toBe(['baseline' => null, 'current' => 100, 'delta_pct' => null]);

    $other->update(['total_rows' => 0]);
    expect($service->compare($other, $known)['summary']['row_count_delta'])
        ->toBe(['baseline' => 100, 'current' => 0, 'delta_pct' => -100.0]);
});

it('skips flagged, missing, malformed and incompatible samples while retaining the schema diff', function () {
    $source = Source::factory()->create();
    $fields = [
        ['person', 'redacted', 'varchar'], ['person', 'missing', 'varchar'],
        ['person', 'bad', 'varchar'], ['person', 'type', 'varchar'],
        ['person', 'samples', 'varchar'], ['person', 'empty', 'varchar'],
    ];
    $before = makeScanProfile($source->id, $fields);
    $after = makeScanProfile($source->id, $fields);
    $before->update(['total_rows' => 0]);
    foreach ($before->fields as $field) {
        $field->update(['sample_values' => ['synthetic' => 100]]);
    }
    $after->fields()->where('column_name', 'redacted')->firstOrFail()->update([
        'is_potential_pii' => true, 'sample_values' => ['never-expose' => 100],
    ]);
    $after->fields()->where('column_name', 'bad')->firstOrFail()->update(['sample_values' => ['bad' => -1]]);
    $after->fields()->where('column_name', 'type')->firstOrFail()->update([
        'inferred_type' => 'integer', 'sample_values' => ['10' => 100],
    ]);
    $after->fields()->where('column_name', 'samples')->firstOrFail()->update(['sample_values' => [23, 46]]);
    $after->fields()->where('column_name', 'empty')->firstOrFail()->update(['sample_values' => ['none' => 0]]);

    $diff = app(ScanComparisonService::class)->compare($after, $before);
    expect($diff['summary']['compared_distributions'])->toBe(0)
        ->and($diff['summary']['row_count_delta']['delta_pct'])->toBeNull()
        ->and($diff['schema_changes'][0]['change'])->toBe('type_changed')
        ->and($diff['vocabulary_changes'])->toBeEmpty()
        ->and($diff['distribution_changes'])->toBeEmpty();
});
