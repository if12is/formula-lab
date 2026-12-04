<?php

namespace Tests\Feature\Security;

use App\Support\Logging\RedactSensitiveProcessor;
use Monolog\Level;
use Monolog\LogRecord;
use Tests\TestCase;

/** U-06 (A09): credentials never reach a log line, under any spelling a header or setting is likely to have. */
class LogScrubbingTest extends TestCase
{
    /** @param  array<string, mixed>  $context */
    private function scrub(array $context): LogRecord
    {
        $processor = new RedactSensitiveProcessor((array) config('monitoring.logging.sensitive_key_words'));

        return $processor(new LogRecord(new \DateTimeImmutable('2026-12-04T12:00:00Z'), 'test', Level::Info, 'x', $context));
    }

    public function test_every_credential_spelling_is_redacted(): void
    {
        $record = $this->scrub([
            'x-api-key' => 'sk-live-1', 'X-Api-Key' => 'sk-live-2', 'api_key' => 'sk-live-3', 'apiKey' => 'sk-live-4',
            'Authorization' => 'Bearer t', 'Cookie' => 'a=b', 'Set-Cookie' => 'a=b', 'access_token' => 'x', 'sanad_token' => 'x',
            'password' => 'p', 'password_confirmation' => 'p', 'secret' => 's', 'client_secret' => 's', 'APP_MASTER_KEY' => 'k', 'encryption_key' => 'k',
            'headers' => ['x-api-key' => 'sk-live-5', 'Authorization' => 'Bearer t'],
            'session_id' => 'abc', 'csrf-token' => 'abc', 'XSRF-TOKEN' => 'abc', 'private_key' => 'k',
        ]);

        $this->assertStringNotContainsString('sk-live', json_encode($record->context));
        foreach ($record->context as $key => $value) {
            if ($key !== 'headers') {
                $this->assertSame('[redacted]', $value, "{$key} was not redacted");
            }
        }
        $this->assertSame(['x-api-key' => '[redacted]', 'Authorization' => '[redacted]'], $record->context['headers']);
    }
}
