<?php

namespace App\Support\Monitoring;

use App\Support\Clock\Clock;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * What leaves the app about an exception: class, code, file:line, request id, route name, environment and time. The message only when
 * error_reporting.include_message is true (a message can carry a cost or composition value); never the trace arguments, the request body or headers.
 */
final class ErrorReportPayload
{
    public function __construct(private readonly Clock $clock) {}

    /** @return array<string, scalar|null> */
    public function for(Throwable $exception): array
    {
        $file = $exception->getFile();
        $relative = str_starts_with($file, base_path().DIRECTORY_SEPARATOR) ? substr($file, strlen(base_path()) + 1) : basename($file);

        $payload = [
            'fingerprint' => self::fingerprint($exception),
            'exception' => $exception::class,
            'code' => (string) $exception->getCode(),
            'file' => $relative,
            'line' => $exception->getLine(),
            'request_id' => $this->requestId(),
            'route' => request()->route()?->getName(),
            'environment' => (string) config('app.env'),
            'occurred_at' => $this->clock->now()->toIso8601String(),
        ];

        if (config('monitoring.error_reporting.include_message')) {
            $payload['message'] = mb_substr($exception->getMessage(), 0, 500);
        }

        return $payload;
    }

    public static function fingerprint(Throwable $exception): string
    {
        return hash('sha256', $exception::class.'|'.$exception->getFile().'|'.$exception->getLine());
    }

    private function requestId(): ?string
    {
        $context = Log::sharedContext();

        return isset($context['request_id']) ? (string) $context['request_id'] : null;
    }
}
