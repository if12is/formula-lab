<?php

namespace App\Support\Logging;

use Monolog\LogRecord;
use Monolog\Processor\ProcessorInterface;
use Throwable;

/**
 * V-04: nothing sensitive reaches a log line. Any context or extra key that contains a word from monitoring.logging.sensitive_key_words
 * (composition, cost, price, password, token, ...) has its whole value replaced by [redacted], at any depth. A Throwable in the context is
 * reduced to class, code and file:line (plus the message only when monitoring.logging.include_exception_messages is true); its trace never
 * leaves, because trace frames carry argument values.
 */
final class RedactSensitiveProcessor implements ProcessorInterface
{
    public const REDACTED = '[redacted]';

    /** @param  list<string>  $words */
    public function __construct(private readonly array $words, private readonly bool $includeExceptionMessages = false) {}

    public function __invoke(LogRecord $record): LogRecord
    {
        $message = $record->message;
        $thrown = $record->context['exception'] ?? null;
        // Laravel logs a reported exception as the message plus ['exception' => $e]; the message is the exception's own text.
        if ($thrown instanceof Throwable && ! $this->includeExceptionMessages) {
            $message = $thrown::class;
        }

        return $record->with(message: $message, context: $this->clean($record->context), extra: $this->clean($record->extra));
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @return array<array-key, mixed>
     */
    private function clean(array $data): array
    {
        $clean = [];
        foreach ($data as $key => $value) {
            if (is_string($key) && $this->isSensitive($key)) {
                $clean[$key] = self::REDACTED;

                continue;
            }

            $clean[$key] = match (true) {
                $value instanceof Throwable => $this->exception($value),
                is_array($value) => $this->clean($value),
                is_object($value) && ! $value instanceof \Stringable && ! $value instanceof \DateTimeInterface => $value::class,
                default => $value,
            };
        }

        return $clean;
    }

    private function isSensitive(string $key): bool
    {
        $key = strtolower($key);
        foreach ($this->words as $word) {
            if (str_contains($key, strtolower($word))) {
                return true;
            }
        }

        return false;
    }

    /** @return array<string, scalar> */
    private function exception(Throwable $exception): array
    {
        $summary = ['class' => $exception::class, 'code' => (string) $exception->getCode(), 'file' => basename($exception->getFile()).':'.$exception->getLine()];
        if ($this->includeExceptionMessages) {
            $summary['message'] = $exception->getMessage();
        }

        return $summary;
    }
}
