<?php

namespace App\Support\Monitoring;

use App\Support\Security\OutboundUrlGuard;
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
            // U-06 (A10): a configured URL is still a server-side fetch; a private or metadata address is refused (swallowed like any delivery failure).
            app(OutboundUrlGuard::class)->assert((string) $url, 'error_webhook');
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
