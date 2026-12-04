<?php

namespace App\Support\Monitoring;

use Illuminate\Support\Facades\Http;
use Throwable;

/** POSTs the payload as JSON to any endpoint (error_reporting.webhook.url), with a bearer token when one is set. A failure to deliver is swallowed. */
final class WebhookErrorReporter implements ErrorReporter
{
    public function __construct(private readonly ErrorReportPayload $payload) {}

    public function report(Throwable $exception): void
    {
        $url = config('monitoring.error_reporting.webhook.url');
        if (blank($url)) {
            return;
        }

        try {
            $request = Http::timeout((int) config('monitoring.error_reporting.webhook.timeout_seconds'))->acceptJson();
            $token = config('monitoring.error_reporting.webhook.token');
            if (filled($token)) {
                $request = $request->withToken((string) $token);
            }
            $request->post((string) $url, $this->payload->for($exception));
        } catch (Throwable) {
            // Reporting never throws.
        }
    }
}
