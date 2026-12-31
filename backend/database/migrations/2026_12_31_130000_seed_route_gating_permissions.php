<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Exceptions\RoleDoesNotExist;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Permissions for the routes that until now only required a login
 * (HIGHSEC §2.1, completion plan M1.2). Role grants follow the owner's
 * decisions of 2026-12-31:
 *
 * - viewer reads the new areas, researcher reads and writes them;
 * - data-steward gets Commons and Abby, and keeps read access to studies,
 *   concept sets, GIS and patient records;
 * - admin gets Commons only and no research or patient-record reads;
 * - generated SQL may be run by researcher and data-steward only.
 *
 * Idempotent. RoleDoesNotExist is tolerated so a fresh environment takes the
 * grants from RolePermissionSeeder instead.
 */
return new class extends Migration
{
    /** Permissions this migration introduces. */
    private const NEW_PERMISSIONS = [
        'commons.view', 'commons.post',
        'heor.view', 'heor.create', 'heor.run',
        'investigations.view', 'investigations.create',
        'publish.view', 'publish.create', 'publish.export',
        'abby.view', 'abby.use',
        'text-to-sql.generate', 'text-to-sql.execute',
        'care-bundles.create',
    ];

    /** @var array<string, list<string>> */
    private const GRANTS = [
        'viewer' => [
            'commons.view', 'heor.view', 'investigations.view', 'publish.view', 'abby.view',
            'text-to-sql.generate',
        ],
        'researcher' => [
            'commons.view', 'commons.post',
            'heor.view', 'heor.create', 'heor.run',
            'investigations.view', 'investigations.create',
            'publish.view', 'publish.create', 'publish.export',
            'abby.view', 'abby.use',
            'text-to-sql.generate', 'text-to-sql.execute',
            'care-bundles.create',
            'jobs.cancel',
        ],
        'data-steward' => [
            'commons.view', 'commons.post',
            'abby.view', 'abby.use',
            'text-to-sql.generate', 'text-to-sql.execute',
            'care-bundles.create',
            'studies.view', 'concept-sets.view', 'gis.view', 'profiles.view',
        ],
        'admin' => ['commons.view', 'commons.post'],
        'super-admin' => self::NEW_PERMISSIONS,
    ];

    public function up(): void
    {
        foreach (self::NEW_PERMISSIONS as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        foreach (self::GRANTS as $roleName => $permissions) {
            try {
                Role::findByName($roleName, 'web')->givePermissionTo($permissions);
            } catch (RoleDoesNotExist) {
                // Assigned later by RolePermissionSeeder on a fresh bootstrap.
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        foreach (self::GRANTS as $roleName => $permissions) {
            try {
                Role::findByName($roleName, 'web')->revokePermissionTo($permissions);
            } catch (RoleDoesNotExist) {
                // Nothing to revoke.
            }
        }

        Permission::whereIn('name', self::NEW_PERMISSIONS)->where('guard_name', 'web')->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
