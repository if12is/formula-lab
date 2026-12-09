<?php

namespace App\Providers;

use App\Integrations\Anthropic\HttpMessagesClient;
use App\Integrations\Anthropic\MessagesClient;
use App\Models\Substance;
use App\Models\TradeMaterial;
use App\Models\User;
use App\Services\Crypto\TenantKeyring;
use App\Services\Currency\Providers\ExchangeRateProvider;
use App\Services\Decisions\OverrideAuthorizer;
use App\Services\Production\ProductionAudience;
use App\Support\Assistant\NumberGuard;
use App\Support\Backup\DatabaseDriver;
use App\Support\Backup\PostgresDriver;
use App\Support\Clock\Clock;
use App\Support\Clock\HrtimeMonotonicClock;
use App\Support\Clock\MonotonicClock;
use App\Support\Clock\SystemClock;
use App\Support\Coa\DocumentTextReader;
use App\Support\Coa\PdftotextReader;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\Grammars\PostgresGrammar;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Fluent;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // The source of exchange rates is a config choice (config/currencies.php), so a CBE provider is a drop-in.
        // The assistant's model provider; tests bind a fake in its place so nothing reaches the network.
        $this->app->bind(MessagesClient::class, HttpMessagesClient::class);
        // The clock behind records that carry a trusted time (terms acceptance, export log); tests bind a FixedClock.
        $this->app->bind(Clock::class, SystemClock::class);
        // The elapsed time behind duration measurements (W-03); tests bind a scripted one.
        $this->app->bind(MonotonicClock::class, HrtimeMonotonicClock::class);
        // One keyring per process: unwrapped tenant data keys are cached in memory only (U-02).
        $this->app->singleton(TenantKeyring::class);
        // Which tenant the signed-in account belongs to (U-04); one per process so the platform-tenant answer is read once.
        $this->app->singleton(CurrentTenant::class);

        // The PostgreSQL tools behind backups (U-05); tests bind a fake so they need no pg_dump.
        $this->app->bind(DatabaseDriver::class, PostgresDriver::class);
        $this->app->bind(DocumentTextReader::class, PdftotextReader::class);
        $this->app->bind(NumberGuard::class, fn (): NumberGuard => new NumberGuard((array) config('assistant.guard.reference_prefixes')));

        $this->app->bind(ExchangeRateProvider::class, fn ($app): ExchangeRateProvider => $app->make(config('currencies.providers')[config('currencies.provider')]));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->registerExactDecimalColumn();
        $this->registerSanadRateLimiter();
        $this->registerAssistantRateLimiter();
        $this->registerUploadRateLimiter();
        $this->registerSyncRateLimiter();

        $this->registerAreaGates();

        // Y-04: who may override a blocked decision (the roles in config decisions.override_roles).
        Gate::define('decisions.override', fn (User $user): bool => app(OverrideAuthorizer::class)->allows($user));

        // Q-01 / Q-11: who may approve a production order or a deviation above the threshold (the roles in config production.approver_roles).
        Gate::define('production.approve', fn (User $user): bool => app(ProductionAudience::class)->allowsApproval($user));

        // U-04: an account id in a URL is only ever one of the signed-in tenant's own accounts (accounts are not under the tenant scope: it is resolved from them).
        Route::bind('user', fn (string $value): User => User::query()->where('tenant_id', app(CurrentTenant::class)->id())->whereKey($value)->firstOrFail());

        // Stable, DB-visible names for polymorphic references (property_values.entity_type).
        Relation::morphMap([
            'substance' => Substance::class,
            'trade_material' => TradeMaterial::class,
        ]);
    }

    /**
     * `$table->exactDecimal('x')` creates an unconstrained PostgreSQL `numeric`: exact,
     * arbitrary precision, no implicit rounding (Laravel's decimal() forces a scale).
     */
    private function registerExactDecimalColumn(): void
    {
        Blueprint::macro('exactDecimal', function (string $column) {
            /** @var Blueprint $this */
            return $this->addColumn('exactDecimal', $column);
        });

        PostgresGrammar::macro('typeExactDecimal', fn (Fluent $column): string => 'numeric');
    }

    /** Limit for the inbound Sanad routes, per token (per IP while unauthenticated). */
    private function registerSanadRateLimiter(): void
    {
        RateLimiter::for('sanad', fn (Request $request): Limit => Limit::perMinute(config('sanad.inbound.requests_per_minute'))
            ->by($request->bearerToken() !== null ? hash('sha256', $request->bearerToken()) : (string) $request->ip())
            ->response(fn (Request $request, array $headers) => response()->json(['message' => __('sanad.throttled')], 429, $headers)));
    }

    /** U-06: limit for the file upload routes (certificates, pack images, EDA documents), per user. */
    private function registerUploadRateLimiter(): void
    {
        RateLimiter::for('uploads', fn (Request $request): Limit => Limit::perMinute((int) config('security.rate_limits.uploads_per_minute'))
            ->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip()))
            ->response(fn (Request $request, array $headers) => $request->expectsJson()
                ? response()->json(['message' => __('security.throttled')], 429, $headers)
                : response(__('security.throttled'), 429, $headers)));
    }

    /** U-06: limit for the desktop sync endpoints, per client IP (the licence check is cheap but not free: a flood must not reach it unbounded; a header the client chooses would be no key). */
    private function registerSyncRateLimiter(): void
    {
        RateLimiter::for('sync', fn (Request $request): Limit => Limit::perMinute((int) config('security.rate_limits.sync_per_minute'))
            ->by((string) $request->ip())
            ->response(fn (Request $request, array $headers) => response()->json(['message' => __('security.sync_throttled')], 429, $headers)));
    }

    /** U-01: one Gate per area ability in config/rbac.php (`formulas.view`, `costs.manage`...), so a route group and a FormRequest ask the same question. */
    private function registerAreaGates(): void
    {
        foreach ((array) config('rbac.areas') as $area => $levels) {
            foreach ((array) $levels as $level => $roles) {
                Gate::define("{$area}.{$level}", fn (User $user): bool => $user->hasRole(...(array) $roles));
            }
        }
    }

    /** Limit for the assistant route, per user. */
    private function registerAssistantRateLimiter(): void
    {
        RateLimiter::for('assistant', fn (Request $request): Limit => Limit::perMinute(config('assistant.rate_limit_per_minute'))
            ->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip()))
            ->response(fn (Request $request, array $headers) => response()->json(['message' => __('assistant.throttled')], 429, $headers)));
    }
}
