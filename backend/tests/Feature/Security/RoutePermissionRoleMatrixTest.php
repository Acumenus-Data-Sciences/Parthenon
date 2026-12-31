<?php

declare(strict_types=1);

use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Exceptions\PermissionDoesNotExist;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Models\Role;

/*
|--------------------------------------------------------------------------
| Role access to the routes gated in M1.2 (owner decisions, 2026-12-31)
|--------------------------------------------------------------------------
| Reads the permission a route requires from its middleware and asks whether
| a seeded role holds it. No request is sent, so no controller runs.
*/

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

function permissionRequiredBy(string $method, string $uri): string
{
    foreach (Route::getRoutes() as $route) {
        if ($route->uri() !== $uri || ! in_array($method, $route->methods(), true)) {
            continue;
        }

        foreach (app('router')->gatherRouteMiddleware($route) as $middleware) {
            if (is_string($middleware) && str_starts_with($middleware, PermissionMiddleware::class.':')) {
                return substr($middleware, strlen(PermissionMiddleware::class) + 1);
            }
        }
    }

    throw new RuntimeException("No permission middleware on {$method} {$uri}");
}

function roleMay(string $role, string $method, string $uri): bool
{
    return Role::findByName($role, 'web')->hasPermissionTo(permissionRequiredBy($method, $uri), 'web');
}

it('applies the decided role access to a gated route', function (string $role, string $method, string $uri, bool $allowed) {
    expect(roleMay($role, $method, $uri))->toBe($allowed);
})->with([
    // admin manages users and systems, and reads no research or patient data
    'admin cannot list cohorts' => ['admin', 'GET', 'api/v1/cohort-definitions', false],
    'admin cannot list concept sets' => ['admin', 'GET', 'api/v1/concept-sets', false],
    'admin cannot read study results' => ['admin', 'GET', 'api/v1/studies/{study}/results', false],
    'admin cannot search vocabulary' => ['admin', 'GET', 'api/v1/vocabulary/search', false],
    'admin cannot read FHIR patients' => ['admin', 'GET', 'api/v1/fhir/Patient', false],
    'admin can manage sources' => ['admin', 'POST', 'api/v1/sources', true],
    'admin can use Commons' => ['admin', 'POST', 'api/v1/commons/channels/{slug}/messages', true],
    'admin cannot use Abby' => ['admin', 'POST', 'api/v1/abby/chat', false],

    // data-steward keeps read access to studies, concept sets, GIS and patient records
    'data-steward can read study results' => ['data-steward', 'GET', 'api/v1/studies/{study}/results', true],
    'data-steward can list concept sets' => ['data-steward', 'GET', 'api/v1/concept-sets', true],
    'data-steward can read GIS' => ['data-steward', 'GET', 'api/v1/gis/stats', true],
    'data-steward can read FHIR patients' => ['data-steward', 'GET', 'api/v1/fhir/Patient', true],
    'data-steward cannot edit a study' => ['data-steward', 'POST', 'api/v1/studies/{study}/cohorts', false],
    'data-steward cannot create concept sets' => ['data-steward', 'POST', 'api/v1/concept-sets', false],
    'data-steward can use Commons' => ['data-steward', 'POST', 'api/v1/commons/channels/{slug}/messages', true],
    'data-steward can use Abby' => ['data-steward', 'POST', 'api/v1/abby/chat', true],
    'data-steward cannot read HEOR' => ['data-steward', 'GET', 'api/v1/heor/analyses', false],

    // viewer reads the new areas, researcher reads and writes them
    'viewer can read Commons' => ['viewer', 'GET', 'api/v1/commons/channels', true],
    'viewer cannot post to Commons' => ['viewer', 'POST', 'api/v1/commons/channels/{slug}/messages', false],
    'viewer can read HEOR' => ['viewer', 'GET', 'api/v1/heor/analyses', true],
    'viewer cannot create HEOR analyses' => ['viewer', 'POST', 'api/v1/heor/analyses', false],
    'viewer can read investigations' => ['viewer', 'GET', 'api/v1/investigations', true],
    'viewer cannot create investigations' => ['viewer', 'POST', 'api/v1/investigations', false],
    'viewer can read publication drafts' => ['viewer', 'GET', 'api/v1/publish/drafts', true],
    'viewer cannot export publications' => ['viewer', 'POST', 'api/v1/publish/export', false],
    'viewer can read Abby conversations' => ['viewer', 'GET', 'api/v1/abby/conversations', true],
    'viewer cannot chat with Abby' => ['viewer', 'POST', 'api/v1/abby/chat', false],
    'researcher can post to Commons' => ['researcher', 'POST', 'api/v1/commons/channels/{slug}/messages', true],
    'researcher can run HEOR' => ['researcher', 'POST', 'api/v1/heor/analyses/{analysis}/run', true],
    'researcher can create investigations' => ['researcher', 'POST', 'api/v1/investigations', true],
    'researcher can export publications' => ['researcher', 'POST', 'api/v1/publish/export', true],
    'researcher can chat with Abby' => ['researcher', 'POST', 'api/v1/abby/chat', true],
    'researcher cannot manage sources' => ['researcher', 'POST', 'api/v1/sources', false],

    // generated SQL: viewers may see it, only researcher and data-steward may run it
    'viewer can generate SQL' => ['viewer', 'POST', 'api/v1/text-to-sql/generate', true],
    'viewer cannot run SQL' => ['viewer', 'POST', 'api/v1/text-to-sql/execute', false],
    'viewer cannot download SQL results' => ['viewer', 'GET', 'api/v1/text-to-sql/execute/{executionId}/download', false],
    'researcher can run SQL' => ['researcher', 'POST', 'api/v1/text-to-sql/execute', true],
    'data-steward can run SQL' => ['data-steward', 'POST', 'api/v1/text-to-sql/execute', true],
    'admin cannot run SQL' => ['admin', 'POST', 'api/v1/text-to-sql/execute', false],

    // mapping-reviewer keeps vocabulary and loses everything else touched here
    'mapping-reviewer can search vocabulary' => ['mapping-reviewer', 'GET', 'api/v1/vocabulary/search', true],
    'mapping-reviewer cannot list cohorts' => ['mapping-reviewer', 'GET', 'api/v1/cohort-definitions', false],
    'mapping-reviewer cannot read Commons' => ['mapping-reviewer', 'GET', 'api/v1/commons/channels', false],
]);

it('gives super-admin every permission a gated route requires', function () {
    $superAdmin = Role::findByName('super-admin', 'web');
    $missing = [];

    foreach (Route::getRoutes() as $route) {
        foreach (app('router')->gatherRouteMiddleware($route) as $middleware) {
            if (! is_string($middleware) || ! str_starts_with($middleware, PermissionMiddleware::class.':')) {
                continue;
            }

            foreach (explode('|', substr($middleware, strlen(PermissionMiddleware::class) + 1)) as $permission) {
                try {
                    if (! $superAdmin->hasPermissionTo($permission, 'web')) {
                        $missing[$permission] = true;
                    }
                } catch (PermissionDoesNotExist) {
                    $missing[$permission] = true;
                }
            }
        }
    }

    expect(array_keys($missing))->toBe([]);
});
