<?php

namespace Tests\Feature\Architecture;

use App\Http\Middleware\SecurityHeaders;
use App\Models\DecisionOverride;
use App\Models\User;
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

    /** @var array<class-string<Model>, list<string>> U-01 (owner decision): `users.role` is set by the sign-in work; no registration route exists yet. */
    private const PRIVILEGED_FILLABLE_EXCEPTIONS = [
        User::class => ['role'],
        // The role the signer held, copied into an append-only audit row: it grants nothing.
        DecisionOverride::class => ['role'],
    ];

    /** URI prefixes of state-changing routes that do not use the browser session, and why. */
    private const NO_CSRF_PREFIXES = [
        'api/sanad/v1/' => 'Sanad device API: bearer token, no cookie, no session',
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

    /** @var array<string, string> Files that call out without the guard yet, with the reason; an entry is removed when the file is fixed. */
    private const UNGUARDED_OUTBOUND = [
        'Support/Monitoring/WebhookErrorReporter.php' => 'V-04 file (error webhook); add OutboundUrlGuard::assert($url, "error_webhook") when V-04 is merged (security-review A10)',
    ];

    public function test_every_outbound_http_call_goes_through_the_ssrf_guard(): void
    {
        $seen = 0;
        foreach ($this->appFiles() as $path) {
            $relative = str_replace('\\', '/', substr($path, strlen(app_path()) + 1));
            $source = (string) file_get_contents($path);
            if (preg_match('/\bHttp::(withHeaders|withToken|baseUrl|timeout|acceptJson|asJson|get|post|put|patch|delete|send|pool)\b|curl_init\s*\(|file_get_contents\s*\(\s*[\'"]https?:/', $source) !== 1) {
                continue;
            }
            $seen++;
            if (isset(self::UNGUARDED_OUTBOUND[$relative])) {
                continue;
            }
            $this->assertStringContainsString('OutboundUrlGuard', $source, "{$relative} calls an outbound URL without App\\Support\\Security\\OutboundUrlGuard.");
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
        foreach (['uploads', 'assistant', 'sanad'] as $name) {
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
