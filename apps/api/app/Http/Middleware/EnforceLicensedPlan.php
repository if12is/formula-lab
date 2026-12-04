<?php

namespace App\Http\Middleware;

use App\Services\License\LicenseService;
use App\Services\License\PlanCatalog;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * W-01/U-09: a screen that belongs to a feature the installed license does not carry answers 403 with the "upgrade required" page.
 * Which feature a route belongs to is config/plans.php; what the license carries is checked offline (LicenseService). Off unless config
 * license.enforce is true, so existing flows are unchanged. A route in no feature (or in `always_open`) always passes.
 */
class EnforceLicensedPlan
{
    public function __construct(private readonly LicenseService $licenses, private readonly PlanCatalog $catalog) {}

    public function handle(Request $request, Closure $next): SymfonyResponse
    {
        if (! config('license.enforce')) {
            return $next($request);
        }

        $feature = $this->catalog->featureForRoute($request->route()?->getName());
        if ($feature === null) {
            return $next($request);
        }

        $access = $this->licenses->access();
        if ($access->allows($feature)) {
            return $next($request);
        }

        return $this->refuse($request, $feature, $access->plan, $access->check->status->label());
    }

    /** A page visit gets the page in the app's own look, a data request gets JSON; both are 403. */
    private function refuse(Request $request, string $feature, string $currentPlan, string $statusLabel): SymfonyResponse
    {
        $requiredPlan = $this->catalog->lowestPlanWith($feature);
        $message = __('license.upgrade.message', ['feature' => $this->catalog->featureLabel($feature)]);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return new JsonResponse(['message' => $message, 'feature' => $feature], 403);
        }

        return Inertia::render('Errors/UpgradeRequired', [
            'message' => $message,
            'feature' => ['key' => $feature, 'label' => $this->catalog->featureLabel($feature)],
            'requiredPlan' => $requiredPlan === null ? null : ['key' => $requiredPlan, 'label' => $this->catalog->planLabel($requiredPlan)],
            'currentPlan' => ['key' => $currentPlan, 'label' => $this->catalog->planLabel($currentPlan)],
            'licenseStatus' => $statusLabel,
            'urls' => ['license' => route('settings.license.show', [], false), 'home' => route('home', [], false)],
        ])->toResponse($request)->setStatusCode(403);
    }
}
