<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Exceptions\RoleDoesNotExist;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Seed `profiles.export`, the permission required for bulk FHIR $export
 * (start, status, download, cancel).
 *
 * Granted to researcher, data-steward, admin and super-admin. `viewer` and
 * `mapping-reviewer` are intentionally excluded: they keep single-resource
 * FHIR reads but can no longer write patient-level data to disk in bulk.
 * Admin is included because the export page lives in the administration area.
 *
 * Pattern mirrors 2026_04_25_000200_seed_prs_permissions.php: idempotent, and
 * RoleDoesNotExist is tolerated so fresh environments pick the assignment up
 * from RolePermissionSeeder instead.
 */
return new class extends Migration
{
    private const ROLES = ['researcher', 'data-steward', 'admin', 'super-admin'];

    public function up(): void
    {
        $export = Permission::firstOrCreate(
            ['name' => 'profiles.export', 'guard_name' => 'web'],
        );

        foreach (self::ROLES as $role) {
            try {
                Role::findByName($role, 'web')->givePermissionTo($export);
            } catch (RoleDoesNotExist) {
                // Assigned later by RolePermissionSeeder on a fresh bootstrap.
            }
        }
    }

    public function down(): void
    {
        Permission::where('name', 'profiles.export')
            ->where('guard_name', 'web')
            ->delete();
    }
};
