<?php

namespace App\Support\Logging;

use Illuminate\Log\Logger;
use Monolog\Handler\ProcessableHandlerInterface;

/** Tap of the `stderr_json` channel: adds the redaction processor and a fixed `app` / `env` pair to every line. */
final class StructuredLogTap
{
    public function __invoke(Logger $logger): void
    {
        $processor = new RedactSensitiveProcessor(
            (array) config('monitoring.logging.sensitive_key_words'),
            (bool) config('monitoring.logging.include_exception_messages'),
        );

        foreach ($logger->getLogger()->getHandlers() as $handler) {
            if ($handler instanceof ProcessableHandlerInterface) {
                $handler->pushProcessor($processor);
            }
        }

        $logger->getLogger()->pushProcessor(fn ($record) => $record->with(extra: [...$record->extra, 'app' => config('app.name'), 'env' => config('app.env')]));
    }
}
