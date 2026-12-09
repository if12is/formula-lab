<?php

namespace App\Support\Security;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\UriInterface;

/**
 * U-06 (OWASP A10): the one HTTP client of the reference-data fetchers (ETL downloads and the reference watch). Every request, and every redirect hop of it, goes through
 * OutboundUrlGuard, so a public host that answers with a redirect to a metadata or private address is refused. Redirects are limited to five hops.
 */
final class GuardedHttp
{
    public const PURPOSE_REFERENCE_DATA = 'reference_data';

    public static function referenceData(): PendingRequest
    {
        $guard = app(OutboundUrlGuard::class);
        $purpose = self::PURPOSE_REFERENCE_DATA;

        return Http::withOptions([
            'allow_redirects' => [
                'max' => 5,
                'protocols' => ['https', 'http'],
                'on_redirect' => function (RequestInterface $request, ResponseInterface $response, UriInterface $uri) use ($guard, $purpose): void {
                    $guard->assert((string) $uri, $purpose);
                },
            ],
        ])->beforeSending(function (Request $request) use ($guard, $purpose): void {
            $guard->assert($request->url(), $purpose);
        });
    }
}
