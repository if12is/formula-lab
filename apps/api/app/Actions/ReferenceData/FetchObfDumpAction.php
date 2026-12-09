<?php

namespace App\Actions\ReferenceData;

use App\Exceptions\Domain\ReferenceDataFormatException;
use App\Support\Security\GuardedHttp;
use Illuminate\Http\Client\ConnectionException;

/**
 * E-09: downloads the Open Beauty Facts bulk dump (one gzip file, streamed to disk because it is large) over the environment's proxy and checks it is a
 * gzip file, not an error page. One request: the product API is never called, so no rate limit is in play. The user agent is the generic one.
 */
final class FetchObfDumpAction
{
    public function __invoke(string $url, string $targetPath): void
    {
        $http = config('reference_data.http');

        try {
            $response = GuardedHttp::referenceData()->withUserAgent($http['user_agent'])
                ->timeout($http['timeout_seconds'] * 10)
                ->retry($http['retries'], $http['retry_sleep_ms'], throw: false)
                ->withOptions(['sink' => $targetPath])
                ->get($url);
        } catch (ConnectionException $exception) {
            throw ReferenceDataFormatException::downloadFailed($url, $exception->getMessage());
        }

        if (! $response->successful()) {
            throw ReferenceDataFormatException::downloadFailed($url, 'HTTP '.$response->status());
        }

        $handle = fopen($targetPath, 'rb');
        $start = $handle === false ? '' : (string) fread($handle, 2);

        if ($handle !== false) {
            fclose($handle);
        }

        if ($start !== "\x1f\x8b") {
            throw ReferenceDataFormatException::unexpectedContent($url, 'gzip');
        }
    }
}
