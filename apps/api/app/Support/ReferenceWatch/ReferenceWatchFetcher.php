<?php

namespace App\Support\ReferenceWatch;

use App\Exceptions\Domain\ReferenceWatchException;
use App\Support\Security\GuardedHttp;
use Illuminate\Http\Client\ConnectionException;

/** Reads one public page with the install's generic downloader identity (config/reference_data.php `http`), nothing about the install is sent. */
final class ReferenceWatchFetcher
{
    /** @throws ReferenceWatchException When the page cannot be read (the reason is the message). */
    public function fetch(string $url): WatchPage
    {
        try {
            $response = GuardedHttp::referenceData()->withUserAgent((string) config('reference_data.http.user_agent'))
                ->timeout((int) config('reference_data.watch.timeout_seconds'))
                ->get($url);
        } catch (ConnectionException $exception) {
            throw ReferenceWatchException::unreachable(mb_substr($exception->getMessage(), 0, 300));
        }

        if (! $response->successful()) {
            throw ReferenceWatchException::unreachable(__('reference_data.watch.http_status_line', ['status' => $response->status()]), $response->status());
        }

        return new WatchPage($response->status(), $response->body());
    }
}
