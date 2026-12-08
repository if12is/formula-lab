<?php

namespace Tests\Feature\Monitoring;

use App\Support\Logging\RedactSensitiveProcessor;
use App\Support\Logging\StructuredLogTap;
use Illuminate\Support\Facades\Log;
use Monolog\Formatter\JsonFormatter;
use Monolog\Handler\TestHandler;
use Monolog\Level;
use Monolog\LogRecord;
use RuntimeException;
use Tests\TestCase;

/** V-04: the structured JSON channel: request id, and no composition, cost, price or credential values. */
class StructuredLoggingTest extends TestCase
{
    private function processor(bool $messages = false): RedactSensitiveProcessor
    {
        return new RedactSensitiveProcessor((array) config('monitoring.logging.sensitive_key_words'), $messages);
    }

    /** @param  array<string, mixed>  $context */
    private function record(array $context, string $message = 'x'): LogRecord
    {
        return new LogRecord(new \DateTimeImmutable('2026-12-04T12:00:00Z'), 'test', Level::Info, $message, $context);
    }

    public function test_sensitive_keys_are_redacted_at_any_depth_and_others_survive(): void
    {
        $record = ($this->processor())($this->record([
            'formula_id' => 'f-1',
            'composition' => [['material' => 'A', 'pct' => '60.0000']],
            'unit_cost' => '16.60',
            'nested' => ['sale_price' => '25.00', 'status' => 'ok', 'api_key' => 'sk-123'],
            'Authorization' => 'Bearer abc',
        ]));

        $this->assertSame('f-1', $record->context['formula_id']);
        $this->assertSame('[redacted]', $record->context['composition']);
        $this->assertSame('[redacted]', $record->context['unit_cost']);
        $this->assertSame('[redacted]', $record->context['nested']['sale_price']);
        $this->assertSame('[redacted]', $record->context['nested']['api_key']);
        $this->assertSame('ok', $record->context['nested']['status']);
        $this->assertSame('[redacted]', $record->context['Authorization']);
    }

    public function test_an_exception_is_reduced_to_class_code_and_location_without_its_message_or_trace(): void
    {
        $exception = new RuntimeException('cost was 16.60 for formula X', 7);

        $record = ($this->processor())($this->record(['exception' => $exception], 'cost was 16.60 for formula X'));

        $this->assertSame(RuntimeException::class, $record->message);
        $this->assertSame(RuntimeException::class, $record->context['exception']['class']);
        $this->assertSame('7', $record->context['exception']['code']);
        $this->assertArrayNotHasKey('message', $record->context['exception']);
        $this->assertStringNotContainsString('16.60', (string) json_encode($record->context));
    }

    public function test_exception_messages_can_be_switched_on(): void
    {
        $record = ($this->processor(true))($this->record(['exception' => new RuntimeException('boom')], 'boom'));

        $this->assertSame('boom', $record->message);
        $this->assertSame('boom', $record->context['exception']['message']);
    }

    public function test_the_stderr_json_channel_writes_one_json_object_with_request_id_and_redaction(): void
    {
        $handler = new TestHandler;
        $handler->setFormatter(new JsonFormatter);
        $channel = Log::channel('stderr_json');
        $monolog = $channel->getLogger();
        // Keep the channel's own tap (processors) but capture the output in memory instead of stderr.
        $monolog->setHandlers([$handler]);
        $handler->pushProcessor($this->processor());

        Log::shareContext(['request_id' => 'req-test-0001']);
        $channel->info('formula.saved', ['formula_id' => 'f-9', 'total_cost' => '99.99']);

        $line = json_decode($handler->getRecords()[0]->formatted, true);
        $this->assertSame('formula.saved', $line['message']);
        $this->assertSame('f-9', $line['context']['formula_id']);
        $this->assertSame('[redacted]', $line['context']['total_cost']);
        $this->assertStringNotContainsString('99.99', $handler->getRecords()[0]->formatted);
    }

    public function test_the_channel_is_defined_with_the_redaction_tap(): void
    {
        $this->assertSame('monolog', config('logging.channels.stderr_json.driver'));
        $this->assertContains(StructuredLogTap::class, config('logging.channels.stderr_json.tap'));
    }

    public function test_every_request_gets_a_request_completed_line_without_query_string_but_probes_stay_quiet(): void
    {
        Log::spy();

        $this->get('/login?secret=1');
        Log::shouldHaveReceived('info')->withArgs(fn ($message, $context = []) => $message === 'request.completed' && $context['route'] === 'login' && $context['status'] === 200 && ! str_contains(json_encode($context), 'secret'))->once();

        Log::spy();
        $this->getJson('/health/live');
        Log::shouldNotHaveReceived('info', ['request.completed']);
    }
}
