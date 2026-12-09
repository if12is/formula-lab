<?php

namespace Tests\Feature\Architecture;

use App\Http\Middleware\SecurityHeaders;
use App\Models\DecisionOverride;
use App\Models\StartingPoint;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Contracts\Routing\Registrar;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\RateLimiter;
use ReflectionClass;
use ReflectionMethod;
use Tests\TestCase;

/**
 * U-06: security rules that fail the build when a change breaks them (orchestration/context/security-review-owasp.md).
 * A new model must not open mass assignment; a new state-changing browser route keeps CSRF; an upload route, the assistant and the Sanad inbound API keep a throttle.
 */
class SecurityArchitectureTest extends TestCase
{
    /** Mass-assignment keys no fillable list may carry, with the model that has an agreed exception. */
    private const PRIVILEGED_FILLABLE = ['is_admin', 'is_superuser', 'role', 'roles', 'permissions', 'remember_token', 'email_verified_at'];

    /** @var array<class-string<Model>, list<string>> The agreed exceptions. `users.role` is NOT one (U-01): only the account actions set it, never mass assignment from a request. */
    private const PRIVILEGED_FILLABLE_EXCEPTIONS = [
        // The role the signer held, copied into an append-only audit row: it grants nothing.
        DecisionOverride::class => ['role'],
        // SP-1: the functional role of an ingredient (e.g. preservative), loaded from the sourced data file by the sync action: no request reaches it.
        StartingPoint::class => ['role'],
    ];

    /**
     * U-01: the routes that need no account, by name or by URI prefix, and why. Everything else must carry the `auth` middleware.
     *
     * @var array<string, string>
     */
    private const PUBLIC_ROUTES = [
        'login' => 'the sign-in door',
        'login.attempt' => 'the sign-in door',
        'two-factor.challenge' => 'second step of sign-in (U-08): the account is pending in the session, not yet signed in',
        'two-factor.verify' => 'second step of sign-in (U-08), throttled per account and address',
        'two-factor.cancel' => 'abandons the pending second step (U-08)',
        'landing.show' => 'the public landing page (W-05)',
        'settings.theme' => 'theme cookie: no data, the sign-in screen uses it',
        'settings.nav-layout' => 'layout cookie: no data',
        'settings.locale' => 'language cookie: no data, the sign-in screen uses it',
        'settings.display-currency' => 'display currency cookie: no data',
        'health.live' => 'probe (V-04)',
        'health.ready' => 'probe (V-04)',
    ];

    /** @var array<string, string> URI prefixes of machine endpoints that authenticate by their own means. */
    private const OWN_AUTH_PREFIXES = [
        'api/sanad/v1/' => 'Sanad device token (ability checked by sanad.device)',
        'api/sync/' => 'the signed licence (sync.licence)',
        '__mock/' => 'mock Sanad, only registered in local and testing',
        'up' => 'the framework liveness route',
    ];

    /** URI prefixes of state-changing routes that do not use the browser session, and why. */
    private const NO_CSRF_PREFIXES = [
        'api/sanad/v1/' => 'Sanad device API: bearer token, no cookie, no session',
        'api/sync/' => 'desktop sync API (V-07): signed licence in the Authorization header, no cookie, no session',
        '__mock/' => 'mock Sanad, only registered in local and testing',
    ];

    /** @return list<string> Absolute paths of PHP files under app/. */
    private function appFiles(): array
    {
        $files = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path(), \FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }
        sort($files);

        return $files;
    }

    /** @return list<class-string<Model>> */
    private function models(): array
    {
        $models = [];
        foreach (glob(app_path('Models/*.php')) ?: [] as $path) {
            $class = 'App\\Models\\'.basename($path, '.php');
            $reflection = new ReflectionClass($class);
            if ($reflection->isInstantiable() && $reflection->isSubclassOf(Model::class)) {
                $models[] = $class;
            }
        }

        return $models;
    }

    public function test_the_scan_finds_models_and_routes(): void
    {
        $this->assertGreaterThan(50, count($this->models()));
        $this->assertGreaterThan(100, count(app(Router::class)->getRoutes()->getRoutes()));
    }

    public function test_no_model_opens_mass_assignment(): void
    {
        foreach ($this->models() as $class) {
            $model = new $class;
            $this->assertNotSame([], $model->getGuarded(), "{$class} has \$guarded = [] (every attribute mass assignable): declare \$fillable instead.");
            $source = (string) file_get_contents((new ReflectionClass($class))->getFileName());
            $this->assertDoesNotMatchRegularExpression('/\$guarded\s*=\s*\[\s*\]/', $source, "{$class} declares an empty \$guarded.");
        }
    }

    public function test_no_code_unguards_models_or_force_fills_from_a_request(): void
    {
        foreach ($this->appFiles() as $path) {
            $source = (string) file_get_contents($path);
            $relative = substr($path, strlen(app_path()) + 1);
            $this->assertDoesNotMatchRegularExpression('/\bunguard\s*\(|Model::unguarded\s*\(/', $source, "{$relative} unguards models.");
            $this->assertDoesNotMatchRegularExpression('/forceFill\s*\(\s*\$request\b|->fill\s*\(\s*\$request->(all|input)\s*\(/', $source, "{$relative} fills a model straight from the request.");
        }
    }

    public function test_no_fillable_list_carries_a_privilege_column_except_the_agreed_ones(): void
    {
        foreach ($this->models() as $class) {
            $allowed = self::PRIVILEGED_FILLABLE_EXCEPTIONS[$class] ?? [];
            $found = array_diff(array_intersect((new $class)->getFillable(), self::PRIVILEGED_FILLABLE), $allowed);
            $this->assertSame([], array_values($found), "{$class} lets a request set a privilege column through mass assignment.");
        }
    }

    public function test_every_state_changing_browser_route_goes_through_csrf_validation(): void
    {
        $router = app(Router::class);
        $checked = 0;
        foreach ($router->getRoutes()->getRoutes() as $route) {
            if (array_diff($route->methods(), ['GET', 'HEAD']) === [] || $this->exempt($route)) {
                continue;
            }
            $checked++;
            $guards = array_filter(
                $this->expandedMiddleware($route),
                fn (string $middleware): bool => is_a($middleware, ValidateCsrfToken::class, true) || is_a($middleware, PreventRequestForgery::class, true),
            );
            $this->assertNotEmpty($guards, 'No CSRF validation on '.implode('|', $route->methods()).' /'.$route->uri());
        }

        $this->assertGreaterThan(50, $checked);
    }

    /**
     * The route's middleware with the groups (web, api, assistant.session) replaced by their members. Groups live on the HTTP kernel.
     *
     * @return list<string>
     */
    private function expandedMiddleware(Route $route): array
    {
        $groups = app(Kernel::class)->getMiddlewareGroups();
        $expand = function (array $names) use (&$expand, $groups): array {
            $result = [];
            foreach ($names as $name) {
                if (is_string($name) && isset($groups[$name])) {
                    array_push($result, ...$expand($groups[$name]));
                } elseif (is_string($name)) {
                    $result[] = $name;
                }
            }

            return $result;
        };

        return $expand(app(Router::class)->gatherRouteMiddleware($route));
    }

    private function exempt(Route $route): bool
    {
        foreach (array_keys(self::NO_CSRF_PREFIXES) as $prefix) {
            if (str_starts_with($route->uri(), $prefix)) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> The middleware names exactly as the route files declare them (`auth`, `area:formulas`), not resolved to classes. */
    private function declaredMiddleware(Route $route): array
    {
        return array_values(array_map('strval', $route->gatherMiddleware()));
    }

    /** @return list<string> */
    private function middlewareOf(Route $route): array
    {
        return array_map('strval', app(Router::class)->gatherRouteMiddleware($route));
    }

    /** Whether the route's controller takes a FormRequest whose rules accept a file or image. */
    private function acceptsUploads(Route $route): bool
    {
        $action = $route->getActionName();
        if (! str_contains($action, '@')) {
            return false;
        }
        [$controller, $method] = explode('@', $action);
        if (! method_exists($controller, $method)) {
            return false;
        }
        foreach ((new ReflectionMethod($controller, $method))->getParameters() as $parameter) {
            $type = $parameter->getType();
            if ($type instanceof \ReflectionNamedType && ! $type->isBuiltin() && is_subclass_of($type->getName(), FormRequest::class)) {
                $source = (string) file_get_contents((new ReflectionClass($type->getName()))->getFileName());
                if (preg_match('/\'(file|image)\'\s*(,|\]|=>)/', $source) === 1) {
                    return true;
                }
            }
        }

        return false;
    }

    public function test_every_route_needs_an_account_unless_it_is_a_named_public_door_or_authenticates_by_its_own_means(): void
    {
        $checked = 0;
        foreach (app(Router::class)->getRoutes()->getRoutes() as $route) {
            $name = (string) $route->getName();
            if (array_key_exists($name, self::PUBLIC_ROUTES)) {
                continue;
            }
            foreach (array_keys(self::OWN_AUTH_PREFIXES) as $prefix) {
                if ($route->uri() === rtrim($prefix, '/') || str_starts_with($route->uri(), $prefix)) {
                    continue 2;
                }
            }
            $checked++;
            $this->assertContains('auth', $this->declaredMiddleware($route), 'No auth middleware on '.implode('|', $route->methods()).' /'.$route->uri().' ('.$name.')');
        }

        $this->assertGreaterThan(150, $checked);
    }

    public function test_the_public_door_list_names_only_routes_that_exist(): void
    {
        foreach (array_keys(self::PUBLIC_ROUTES) as $name) {
            $this->assertNotNull(app(Router::class)->getRoutes()->getByName($name), "{$name} is listed as public but no route has that name.");
        }
    }

    public function test_every_signed_in_route_checks_the_account_is_still_active_and_every_machine_route_has_its_own_guard(): void
    {
        foreach (app(Router::class)->getRoutes()->getRoutes() as $route) {
            $middleware = $this->declaredMiddleware($route);
            if (in_array('auth', $middleware, true)) {
                $this->assertContains('active', $middleware, 'auth without the active-account check on /'.$route->uri());
            }
            if (str_starts_with($route->uri(), 'api/sanad/v1/')) {
                $this->assertNotEmpty(array_filter($middleware, fn (string $name): bool => str_starts_with($name, 'sanad.device:')), '/'.$route->uri());
            }
            if (str_starts_with($route->uri(), 'api/sync/')) {
                $this->assertContains('sync.licence', $middleware, '/'.$route->uri());
            }
        }
    }

    public function test_every_route_group_with_an_area_uses_an_area_that_config_defines(): void
    {
        $found = 0;
        foreach (app(Router::class)->getRoutes()->getRoutes() as $route) {
            foreach ($this->declaredMiddleware($route) as $name) {
                if (str_starts_with($name, 'area:')) {
                    $found++;
                    $this->assertArrayHasKey(substr($name, 5), config('rbac.areas'), $name.' on /'.$route->uri());
                }
            }
        }

        $this->assertGreaterThan(100, $found);
    }

    public function test_every_upload_route_is_rate_limited(): void
    {
        $found = [];
        foreach (app(Router::class)->getRoutes()->getRoutes() as $route) {
            if ($this->acceptsUploads($route)) {
                $found[] = $route->uri();
                $this->assertTrue(
                    in_array('throttle:uploads', $this->middlewareOf($route), true),
                    'Upload route without throttle:uploads: '.implode('|', $route->methods()).' /'.$route->uri(),
                );
            }
        }

        // COA, pack image and EDA document at the time of writing: the scan must keep seeing them.
        $this->assertGreaterThanOrEqual(3, count($found), 'The upload scan found: '.implode(', ', $found));
    }

    public function test_the_assistant_and_sanad_inbound_routes_keep_their_throttle(): void
    {
        $assistant = $sanad = 0;
        foreach (app(Router::class)->getRoutes()->getRoutes() as $route) {
            if (str_starts_with($route->uri(), 'api/assistant/')) {
                $assistant++;
                $this->assertContains('throttle:assistant', $this->middlewareOf($route), '/'.$route->uri());
            }
            if (str_starts_with($route->uri(), 'api/sanad/v1/')) {
                $sanad++;
                $this->assertContains('throttle:sanad', $this->middlewareOf($route), '/'.$route->uri());
            }
        }

        $this->assertGreaterThanOrEqual(4, $assistant);
        $this->assertGreaterThanOrEqual(3, $sanad);
    }

    public function test_the_desktop_sync_routes_keep_their_throttle_in_front_of_the_licence_check(): void
    {
        $sync = 0;
        foreach (app(Router::class)->getRoutes()->getRoutes() as $route) {
            if (str_starts_with($route->uri(), 'api/sync/')) {
                $sync++;
                $middleware = $this->middlewareOf($route);
                $this->assertContains('throttle:sync', $middleware, '/'.$route->uri());
                $this->assertLessThan(array_search('sync.licence', $middleware, true), array_search('throttle:sync', $middleware, true), '/'.$route->uri().': throttle runs after the licence check');
            }
        }

        $this->assertGreaterThanOrEqual(2, $sync);
    }

    public function test_every_outbound_http_call_goes_through_the_ssrf_guard(): void
    {
        $seen = 0;
        foreach ($this->appFiles() as $path) {
            $relative = str_replace('\\', '/', substr($path, strlen(app_path()) + 1));
            $source = (string) file_get_contents($path);
            if (preg_match('/\bHttp::(withHeaders|withToken|baseUrl|timeout|acceptJson|asJson|withUserAgent|withOptions|retry|get|post|put|patch|delete|send|pool)\b|curl_init\s*\(|file_get_contents\s*\(\s*[\'"]https?:/', $source) !== 1) {
                continue;
            }
            $seen++;
            $this->assertMatchesRegularExpression('/OutboundUrlGuard|GuardedHttp/', $source, "{$relative} calls an outbound URL without App\\Support\\Security\\OutboundUrlGuard or GuardedHttp.");
        }

        $this->assertGreaterThanOrEqual(2, $seen);
    }

    public function test_the_private_disk_is_not_served_by_the_framework_route(): void
    {
        $this->assertFalse((bool) config('filesystems.disks.local.serve'));
        foreach (app(Router::class)->getRoutes()->getRoutes() as $route) {
            $this->assertStringStartsNotWith('storage/', $route->uri(), 'A route serves the storage disk: /'.$route->uri());
        }
    }

    public function test_the_named_limiters_are_registered(): void
    {
        foreach (['uploads', 'assistant', 'sanad', 'sync'] as $name) {
            $this->assertNotNull(RateLimiter::limiter($name), "Rate limiter {$name} is not registered.");
        }
    }

    public function test_the_security_header_middleware_is_global(): void
    {
        $this->assertContains(SecurityHeaders::class, app(Kernel::class)->getGlobalMiddleware());
    }

    public function test_the_route_registrar_is_the_router(): void
    {
        $this->assertInstanceOf(Router::class, app(Registrar::class));
    }
}
