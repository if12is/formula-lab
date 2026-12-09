<?php

namespace App\Actions\ReferenceData;

use App\Exceptions\Domain\ReferenceDataFormatException;
use App\Support\Security\GuardedHttp;
use Illuminate\Http\Client\ConnectionException;

/** Downloads one source file to a local path (over the environment's proxy) and checks it is the kind of file expected, not an error page. */
final class DownloadSourceFileAction
{
    /**
     * @param  string  $expectedStart  A regular expression the first bytes must match (for example `/^%PDF/`).
     *
     * @throws ReferenceDataFormatException
     */
    public function __invoke(string $url, string $targetPath, string $expectedStart): void
    {
        $http = config('reference_data.http');

        try {
            $response = GuardedHttp::referenceData()->withUserAgent($http['user_agent'])
                ->timeout($http['timeout_seconds'])
                ->retry($http['retries'], $http['retry_sleep_ms'], throw: false)
                ->get($url);
        } catch (ConnectionException $exception) {
            throw ReferenceDataFormatException::downloadFailed($url, $exception->getMessage());
        }

        if (! $response->successful()) {
            throw ReferenceDataFormatException::downloadFailed($url, 'HTTP '.$response->status());
        }

        $body = $response->body();

        if ($body === '' || preg_match($expectedStart, ltrim($body, "\xEF\xBB\xBF")) !== 1) {
            throw ReferenceDataFormatException::unexpectedContent($url, $expectedStart);
        }

        file_put_contents($targetPath, $body);
    }
}
