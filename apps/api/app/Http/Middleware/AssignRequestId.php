<?php

namespace App\Http\Middleware;

use App\Support\Clock\MonotonicClock;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * V-04: every request carries an id: the caller's (when it looks like one) or a new UUID. It is shared into every log line of the request,
 * returned in the response header and, with monitoring.logging.log_requests, closed by one `request.completed` line
 * (method, route name, status, duration; never the query string, body or headers).
 */
class AssignRequestId
{
    public const ATTRIBUTE = 'request_id';

    public function __construct(private MonotonicClock $clock) {}

    public function handle(Request $request, Closure $next): Response
    {
        $header = (string) config('monitoring.logging.request_id_header');
        $supplied = (string) $request->header($header, '');
        $id = preg_match('/^[A-Za-z0-9._-]{8,64}$/', $supplied) === 1 ? $supplied : (string) Str::uuid();

        $request->attributes->set(self::ATTRIBUTE, $id);
        $request->attributes->set(self::ATTRIBUTE.'_started', $this->clock->nanoseconds());
        Log::shareContext([self::ATTRIBUTE => $id]);

        $response = $next($request);
        $response->headers->set($header, $id);

        return $response;
    }

    public function terminate(Request $request, Response $response): void
    {
        if (! config('monitoring.logging.log_requests')) {
            return;
        }

        $route = $request->route()?->getName();
        if ($route !== null && in_array($route, (array) config('monitoring.logging.quiet_routes'), true)) {
            return;
        }

        $started = $request->attributes->get(self::ATTRIBUTE.'_started');

        Log::info('request.completed', [
            'method' => $request->method(),
            'route' => $route,
            'status' => $response->getStatusCode(),
            'duration_ms' => is_int($started) ? intdiv($this->clock->nanoseconds() - $started, 1_000_000) : null,
        ]);
    }
}
