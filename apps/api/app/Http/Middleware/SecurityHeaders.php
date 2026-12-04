<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/** U-06 (OWASP A05): the response security headers. Settings in config/security.php. */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        // The nonce must exist before the view renders: the layout and every Vite tag read it.
        $nonce = config('security.csp.enabled') ? Vite::useCspNonce() : null;

        $response = $next($request);

        $headers = [
            'X-Content-Type-Options' => (string) config('security.headers.x_content_type_options'),
            'Referrer-Policy' => (string) config('security.headers.referrer_policy'),
            'X-Frame-Options' => (string) config('security.headers.x_frame_options'),
            'Permissions-Policy' => (string) config('security.headers.permissions_policy'),
            'Cross-Origin-Opener-Policy' => (string) config('security.headers.cross_origin_opener_policy'),
        ];
        foreach ($headers as $name => $value) {
            if ($value !== '') {
                $response->headers->set($name, $value);
            }
        }

        if ($request->isSecure() && config('security.headers.hsts.enabled')) {
            $response->headers->set('Strict-Transport-Security', 'max-age='.(int) config('security.headers.hsts.max_age'));
        }

        if ($nonce !== null) {
            $name = config('security.csp.report_only') ? 'Content-Security-Policy-Report-Only' : 'Content-Security-Policy';
            $response->headers->set($name, $this->policy($nonce, $this->isHtml($response)));
        }

        return $response;
    }

    private function isHtml(Response $response): bool
    {
        return str_contains((string) $response->headers->get('Content-Type'), 'text/html');
    }

    private function policy(string $nonce, bool $html): string
    {
        $directives = (array) config('security.csp.directives');
        if (! $html) {
            $directives = ['frame-ancestors' => $directives['frame-ancestors'] ?? ["'self'"]];
        }

        if ($html) {
            $directives['script-src'] = [...($directives['script-src'] ?? []), "'nonce-{$nonce}'"];
        }

        if ($html && ($dev = $this->viteDevServer()) !== null) {
            $socket = preg_replace('#^http#', 'ws', $dev);
            foreach (['script-src', 'style-src', 'font-src', 'img-src'] as $key) {
                $directives[$key][] = $dev;
            }
            $directives['connect-src'] = [...($directives['connect-src'] ?? []), $dev, (string) $socket];
        }

        return collect($directives)->map(fn (array $values, string $directive): string => $directive.' '.implode(' ', array_unique($values)))->implode('; ');
    }

    /** The Vite dev server origin while `vite` is running (the hot file), only outside production. */
    private function viteDevServer(): ?string
    {
        if (! app()->environment('local', 'testing') || ! is_file(public_path('hot'))) {
            return null;
        }

        $origin = trim((string) file_get_contents(public_path('hot')));
        $parts = parse_url($origin);
        if (! isset($parts['scheme'], $parts['host']) || ! in_array($parts['scheme'], ['http', 'https'], true)) {
            return null;
        }

        return $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');
    }
}
