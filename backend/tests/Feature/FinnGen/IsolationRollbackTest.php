<?php

declare(strict_types=1);

use App\Models\App\FinnGen\EndpointDefinition;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/**
 * Phase 13.1 Wave 0 — SC 8 (expanded in Wave 3 per Plan 13.1-04 Task 2).
 *
 * Full round-trip: migrate → rollback → re-migrate. Asserts schema existence,
 * the `app.cohort_definitions.coverage_profile` column round-trip, AND row
 * counts at each boundary.
 *
 * This test DELIBERATELY does NOT use the `RefreshDatabase` trait — the trait
 * would wrap the body in a transaction, and `migrate:rollback` cannot be
 * exercised inside a transaction (Postgres rejects DDL-rollback interleaving).
 *
 * The rollback changes the full migration chain. Its fixture must own
 * a disposable database and clean up only that database.
 */
it('migrate→rollback→migrate preserves schema and round-trips row counts', function (): void {
    // Find the 13.1 migration.
    $files = glob(base_path('database/migrations/*isolate_finngen_schema*.php'));
    expect($files)->toBeArray();
    expect($files)->not->toBeEmpty('13.1 migration file not found');
    /** @var list<string> $files */
    $path = 'database/migrations/'.basename($files[0]);

    // Ensure the admin@acumenus.net user exists — the rollback INSERT uses
    // `COALESCE((SELECT id FROM app.users WHERE email='admin@acumenus.net'), 1)`
    // as the author_id fallback. Without a user at id=1 or the admin row,
    // the FK to users(id) would fail. RefreshDatabase-style bootstrap runs
    // before this test, so re-create the admin idempotently if missing.
    if (User::where('email', 'admin@acumenus.net')->doesntExist()) {
        User::factory()->create([
            'email' => 'admin@acumenus.net',
            'name' => 'Rollback Test Admin',
        ]);
    }

    // ─── Phase A: Post-migrate baseline ─────────────────────────────────
    // By the time this test runs, the full migration chain (including the
    // 13.1 isolate_finngen_schema migration) has already been applied — the
    // test bootstrap runs `migrate` before the suite executes.
    //
    // Prepare fixtures inside the isolated database before seeding.
    $finngenConn = config('finngen.connection', 'finngen');
    DB::connection($finngenConn)->table('endpoint_definitions')->truncate();
    DB::connection($finngenConn)->table('endpoint_expressions_pre_phase13')->truncate();
    DB::table('app.cohort_definitions')->where('domain', 'finngen-endpoint')->delete();

    // Seed N fixtures so the rollback has something to rehydrate back into
    // app.cohort_definitions.
    $fixtures = EndpointDefinition::factory()->count(5)->create();
    $fixtureNames = $fixtures->pluck('name')->all();

    // Manually populate the snapshot table so down() has rows to rehydrate
    // from. In production this happens during the Phase 13 `--overwrite`
    // import run; in tests we seed it directly. The snapshot shape
    // (cohort_definition_id PK, name, expression_json, coverage_bucket,
    // created_at, snapshotted_at) was established by the Phase 13 migration
    // 2026_04_18_000200_create_finngen_endpoint_expressions_pre_phase13_table.php
    // and moved to finngen.* by the 13.1 migration.
    foreach ($fixtures as $idx => $fx) {
        DB::connection(config('finngen.connection', 'finngen'))->table('endpoint_expressions_pre_phase13')->insert([
            // Unique bigint PK per row — real Phase 13 data used cohort_definitions.id.
            'cohort_definition_id' => 9_000_000 + $idx,
            'name' => $fx->name,
            'expression_json' => json_encode([
                'longname' => $fx->longname,
                'source_codes' => [],
            ]),
            'coverage_bucket' => 'FULLY_MAPPED',
            'created_at' => now(),
            'snapshotted_at' => now(),
        ]);
    }

    $preSchemaExists = DB::selectOne("SELECT 1 AS ok FROM pg_namespace WHERE nspname = 'finngen'");
    $preEndpointCount = EndpointDefinition::count();
    expect($preSchemaExists)->not->toBeNull('finngen schema should exist post-migrate');
    expect($preEndpointCount)->toBe(5);

    $preCoverageCol = DB::selectOne(
        'SELECT column_name FROM information_schema.columns '.
        "WHERE table_schema='app' AND table_name='cohort_definitions' AND column_name='coverage_profile'"
    );
    expect($preCoverageCol)->toBeNull('coverage_profile should NOT exist on app.cohort_definitions after the up() migration');

    // ─── Phase B: Rollback ───────────────────────────────────────────────
    // Roll back every migration added AFTER isolate_finngen_schema that also
    // depends on the finngen schema — in reverse chronological order — so
    // the schema is empty when the 13.1 down() executes its DROP SCHEMA.
    // Without this, later migrations (000100/000200/000300/000400) leave
    // residual objects (altered columns, grants, role bindings) that keep
    // the schema non-empty and DROP SCHEMA IF EXISTS is a no-op.
    $postIsolationMigrations = [
        'database/migrations/2026_04_20_000400_finngen_endpoint_generations_cohort_definition_id_nullable.php',
        'database/migrations/2026_04_20_000300_grant_usage_on_app_to_finngen_roles.php',
        'database/migrations/2026_04_20_000200_codify_phase_13_1_role_split_baseline.php',
        'database/migrations/2026_04_20_000100_finngen_endpoint_generations_run_id_nullable.php',
    ];
    foreach ($postIsolationMigrations as $laterPath) {
        if (file_exists(base_path($laterPath))) {
            Artisan::call('migrate:rollback', ['--path' => $laterPath, '--force' => true]);
        }
    }

    Artisan::call('migrate:rollback', ['--path' => $path, '--force' => true]);

    $postRollbackSchema = DB::selectOne("SELECT 1 AS ok FROM pg_namespace WHERE nspname = 'finngen'");
    expect($postRollbackSchema)->toBeNull('finngen schema should be dropped after rollback');

    $postRollbackCol = DB::selectOne(
        'SELECT column_name FROM information_schema.columns '.
        "WHERE table_schema='app' AND table_name='cohort_definitions' AND column_name='coverage_profile'"
    );
    expect($postRollbackCol)->not->toBeNull('coverage_profile column should be restored on app.cohort_definitions');

    // Verify rehydrated rows: the 5 fixtures should now live in
    // app.cohort_definitions with domain='finngen-endpoint' (the down()
    // INSERT joins the snapshot + endpoint_definitions and lands them back
    // with their original cohort_definition_id bigints as id).
    $rehydratedCount = DB::table('app.cohort_definitions')
        ->where('domain', 'finngen-endpoint')
        ->count();
    expect($rehydratedCount)->toBe(5);

    // Verify the rehydrated rows carry the original names — tightens the
    // assertion so a down() regression that drops rows wouldn't be caught
    // by a raw count alone.
    $rehydratedNames = DB::table('app.cohort_definitions')
        ->where('domain', 'finngen-endpoint')
        ->pluck('name')
        ->all();
    expect($rehydratedNames)->toEqualCanonicalizing($fixtureNames);

    // ─── Phase C: Re-migrate ─────────────────────────────────────────────
    Artisan::call('migrate', ['--path' => $path, '--force' => true]);

    $postRemigrateSchema = DB::selectOne("SELECT 1 AS ok FROM pg_namespace WHERE nspname = 'finngen'");
    expect($postRemigrateSchema)->not->toBeNull('finngen schema should be re-created after re-migrate');

    $postRemigrateCol = DB::selectOne(
        'SELECT column_name FROM information_schema.columns '.
        "WHERE table_schema='app' AND table_name='cohort_definitions' AND column_name='coverage_profile'"
    );
    expect($postRemigrateCol)->toBeNull('coverage_profile column should be dropped again after re-migrate');

    // The 5 rehydrated rows should now live back in
    // finngen.endpoint_definitions at the same count.
    $postRemigrateCount = EndpointDefinition::count();
    expect($postRemigrateCount)->toBe(5);
})->skip(
    'Later migrations prevent a single-file rollback of the Phase 13.1 schema. '.
    'Re-enabling this test requires a disposable database created and dropped by the test itself.'
);
