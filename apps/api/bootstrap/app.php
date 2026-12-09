<?php

use App\Exceptions\Domain\SanadLinkException;
use App\Exceptions\Domain\TenantIsolationException;
use App\Http\Middleware\ApplyFieldVisibility;
use App\Http\Middleware\AssignRequestId;
use App\Http\Middleware\AuthenticateMockSanad;
use App\Http\Middleware\AuthenticateSanadDevice;
use App\Http\Middleware\AuthenticateSyncLicence;
use App\Http\Middleware\EnforceLicensedPlan;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsureAreaAccess;
use App\Http\Middleware\EnsureAssistantEnabled;
use App\Http\Middleware\EnsureIdempotency;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\RequireTermsAcceptance;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use App\Support\Access\ForbiddenResponse;
use App\Support\Monitoring\ErrorReporter;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull;
use Illuminate\Foundation\Http\Middleware\TrimStrings;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            // V-04: liveness and readiness probes, outside the web middleware group (no session, no cookies, no terms gate).
            Route::group([], __DIR__.'/../routes/health.php');

            // Mock of Sanad for local development and e2e (G-10): no session, no CSRF, never in production.
            if (app()->environment('local', 'testing')) {
                Route::group([], __DIR__.'/../routes/mock-sanad.php');
            }
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // V-04: first on every request (web, api, probes): the request id every log line of the request carries.
        $middleware->prepend(AssignRequestId::class);

        // U-06: security headers (CSP with a per-request nonce, nosniff, referrer policy, frame-ancestors) on every response.
        $middleware->append(SecurityHeaders::class);

        // V-07: a sync payload is hashed (idempotency key, version token), so it must reach the service byte for byte: no trimming, no '' to null.
        TrimStrings::skipWhen(fn (Request $request): bool => $request->is('api/sync/*'));
        ConvertEmptyStringsToNull::skipWhen(fn (Request $request): bool => $request->is('api/sync/*'));

        $middleware->alias([
            'sanad.device' => AuthenticateSanadDevice::class,
            'idempotent' => EnsureIdempotency::class,
            'sanad.mock' => AuthenticateMockSanad::class,
            'sync.licence' => AuthenticateSyncLicence::class,
            'assistant.enabled' => EnsureAssistantEnabled::class,
            // U-01: `area:<name>` (config/rbac.php) and the check that a signed-in account is still active.
            'area' => EnsureAreaAccess::class,
            'active' => EnsureAccountIsActive::class,
        ]);

        // U-01: a visitor without an account is sent to the sign-in screen; an account that is already signed in is sent home from it.
        $middleware->redirectGuestsTo(fn (Request $request): string => route('login'));
        $middleware->redirectUsersTo(fn (Request $request): string => route('home'));

        // The assistant's JSON routes (api prefix) run inside the browser session, with CSRF, so the privacy consent can belong to that session (P-10).
        $middleware->group('assistant.session', [
            EncryptCookies::class,
            AddQueuedCookiesToResponse::class,
            StartSession::class,
            ValidateCsrfToken::class,
            SetLocale::class,
        ]);

        $middleware->web(append: [
            SetLocale::class,
            HandleInertiaRequests::class,
            // U-07: inside the Inertia middleware, so every page and JSON reload is stripped of the groups the role may not see.
            ApplyFieldVisibility::class,
            // W-01/U-09: inside the field-visibility middleware; a no-op unless config license.enforce is on.
            EnforceLicensedPlan::class,
            // S-16: after the Inertia middleware, so its redirect is an Inertia-aware one.
            RequireTermsAcceptance::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // V-04: the error reporting hook (off unless config monitoring.error_reporting.enabled); the exception is still written to the log.
        $exceptions->report(function (Throwable $exception): void {
            app(ErrorReporter::class)->report($exception);
        });

        $exceptions->shouldRenderJsonWhen(fn (Request $request): bool => $request->is('api/*', '__mock/*') || $request->expectsJson());

        // U-06: a write that reaches another tenant's row, or a shared catalogue row, is a refusal (403), never a server error.
        $exceptions->render(function (TenantIsolationException $exception, Request $request) {
            return ForbiddenResponse::make($request, $exception->getMessage());
        });

        $exceptions->render(function (SanadLinkException $exception, Request $request) {
            if ($request->is('api/*')) {
                return response()->json(['message' => $exception->getMessage()], $exception->status);
            }
        });
    })->create();
