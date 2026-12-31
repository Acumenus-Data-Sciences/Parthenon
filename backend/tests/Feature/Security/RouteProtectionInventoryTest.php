<?php

declare(strict_types=1);

use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Auth\Middleware\Authorize;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Middleware\RoleOrPermissionMiddleware;

/*
|--------------------------------------------------------------------------
| Route protection inventory (HIGHSEC §2)
|--------------------------------------------------------------------------
|
| RouteRbacBatteryTest proves that routes which declare a permission enforce
| it. It cannot see a route that declares none. This file closes that gap by
| classifying every registered API route:
|
|   public        no auth middleware     must be in PUBLIC_API_ROUTES below
|   ungated       auth, no permission    must be in the shrinking baseline
|   gated         auth + permission/role covered by RouteRbacBatteryTest
|
| Adding an unauthenticated route, or an authenticated route without a
| permission: or role: middleware, fails CI. The baseline records the routes
| that predate this guard; it may only shrink.
|
*/

/**
 * Every API route reachable without a session, and why that is acceptable.
 * Routes guarded by a shared secret say so; the secret check lives in the
 * controller and is tested in RouteSharedSecretTest.
 */
const PUBLIC_API_ROUTES = [
    'GET api/health' => 'Liveness probe; no data.',
    'GET api/v1/health' => 'Liveness probe; no data.',
    'GET api/{fallbackPlaceholder}' => 'JSON 404 fallback.',
    'POST api/v1/auth/login' => 'Authentication entry point (throttled).',
    'POST api/v1/auth/register' => 'Access request; enumeration-safe.',
    'POST api/v1/auth/forgot-password' => 'Password reset request (throttled).',
    'GET api/v1/auth/providers' => 'Login-page provider discovery; flag state only.',
    'GET api/v1/auth/oidc/redirect' => 'OIDC flow start (throttled).',
    'GET api/v1/auth/oidc/callback' => 'OIDC flow callback (throttled).',
    'POST api/v1/auth/oidc/exchange' => 'OIDC code exchange (throttled).',
    'GET api/v1/cohort-definitions/shared/{token}' => 'Time-limited share link; definition metadata only, no PHI.',
    'GET api/v1/system/feature-flags' => 'Deployment capability flags; no data.',
    'GET api/v1/fhir/metadata' => 'FHIR CapabilityStatement; required public by the FHIR spec.',
    'GET api/fhir/jwks.json' => 'Public keys for SMART backend-services client assertions.',
    'GET api/v1/survey-public/{token}' => 'Tokenised survey for a respondent without an account.',
    'POST api/v1/survey-public/{token}/responses' => 'Tokenised survey submission.',
    'POST api/v1/shiny/launch-context' => 'Shared secret: single-use managed Shiny launch token (throttled).',
    'POST api/v1/poseidon/webhooks/run-status' => 'Shared secret: X-Poseidon-Secret, fails closed (throttled).',
    'POST api/v1/jupyter/audit' => 'Shared secret: X-Hub-Api-Key, fails closed.',
];

/**
 * Middleware as the router will actually run it: aliases resolved to class
 * names and `withoutMiddleware()` exclusions applied. Route::gatherMiddleware()
 * alone ignores exclusions and would report an opted-out route as protected.
 *
 * @return list<string>
 */
function resolvedRouteMiddleware(RoutingRoute $route): array
{
    return array_values(array_filter(app('router')->gatherRouteMiddleware($route), 'is_string'));
}

function routeRequiresAuth(RoutingRoute $route): bool
{
    foreach (resolvedRouteMiddleware($route) as $middleware) {
        if (str_starts_with($middleware, Authenticate::class)) {
            return true;
        }
    }

    return false;
}

function routeHasAuthorizationGate(RoutingRoute $route): bool
{
    $gates = [
        PermissionMiddleware::class,
        RoleMiddleware::class,
        RoleOrPermissionMiddleware::class,
        Authorize::class,
    ];

    foreach (resolvedRouteMiddleware($route) as $middleware) {
        foreach ($gates as $gate) {
            if (str_starts_with($middleware, $gate)) {
                return true;
            }
        }
    }

    return false;
}

/**
 * @return array{public: list<string>, ungated: list<string>}
 */
function classifyApiRoutes(): array
{
    $public = [];
    $ungated = [];

    foreach (Route::getRoutes() as $route) {
        if (! str_starts_with($route->uri(), 'api/')) {
            continue;
        }

        foreach ($route->methods() as $method) {
            if ($method === 'HEAD') {
                continue;
            }

            $key = $method.' '.$route->uri();

            if (! routeRequiresAuth($route)) {
                $public[$key] = true;
            } elseif (! routeHasAuthorizationGate($route)) {
                $ungated[$key] = true;
            }
        }
    }

    $public = array_keys($public);
    $ungated = array_keys($ungated);
    sort($public);
    sort($ungated);

    return ['public' => $public, 'ungated' => $ungated];
}

/**
 * @return list<string>
 */
function ungatedRouteBaseline(): array
{
    $path = base_path('tests/Fixtures/Security/ungated-authenticated-routes.json');
    /** @var array{routes: list<string>} $decoded */
    $decoded = json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);

    return $decoded['routes'];
}

it('exposes no unauthenticated API route outside the reviewed public list', function () {
    $public = classifyApiRoutes()['public'];
    $allowed = array_keys(PUBLIC_API_ROUTES);

    $unreviewed = array_values(array_diff($public, $allowed));
    $stale = array_values(array_diff($allowed, $public));

    expect($unreviewed)->toBe(
        [],
        "Unauthenticated API routes not in PUBLIC_API_ROUTES. Add auth:sanctum, or add the route to the list with a reason:\n  ".implode("\n  ", $unreviewed),
    );
    expect($stale)->toBe(
        [],
        "PUBLIC_API_ROUTES lists routes that are no longer public or no longer exist. Remove them:\n  ".implode("\n  ", $stale),
    );
});

it('adds no authenticated API route without a permission or role middleware', function () {
    $ungated = classifyApiRoutes()['ungated'];
    $baseline = ungatedRouteBaseline();

    $new = array_values(array_diff($ungated, $baseline));

    expect($new)->toBe(
        [],
        "New authenticated API routes without permission: or role: middleware (HIGHSEC §2.1). Add the middleware; do not extend the baseline:\n  ".implode("\n  ", $new),
    );
});

it('keeps the ungated-route baseline in step with the routes', function () {
    $ungated = classifyApiRoutes()['ungated'];
    $baseline = ungatedRouteBaseline();

    $resolved = array_values(array_diff($baseline, $ungated));

    expect($resolved)->toBe(
        [],
        "These routes are now gated or gone. Remove them from tests/Fixtures/Security/ungated-authenticated-routes.json so the baseline only shrinks:\n  ".implode("\n  ", $resolved),
    );
});
