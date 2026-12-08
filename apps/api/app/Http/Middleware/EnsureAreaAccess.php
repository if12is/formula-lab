<?php

namespace App\Http\Middleware;

use App\Support\Access\ForbiddenResponse;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/**
 * U-01: `area:<name>` opens a route group to the roles config/rbac.php lists for that area: `view` for GET and HEAD, `manage` for every other
 * method. Each ability is a Gate (`formulas.view`), so a FormRequest or a screen can ask the same question. A role that is not listed gets 403.
 * Sits behind `auth`: a visitor without an account is sent to sign in before this runs.
 */
class EnsureAreaAccess
{
    public function handle(Request $request, Closure $next, string $area): Response
    {
        $level = $request->isMethodSafe() ? 'view' : 'manage';

        if (! Gate::forUser($request->user())->allows("{$area}.{$level}")) {
            return ForbiddenResponse::make($request, __('exceptions.area_forbidden', ['area' => __("access.areas.{$area}")]));
        }

        return $next($request);
    }
}
