<?php

namespace Tests\Feature\Monitoring;

use App\Exceptions\Domain\BusinessRuleViolationException;
use App\Support\Monitoring\ErrorReporter;
use App\Support\Monitoring\ErrorReportPayload;
use App\Support\Monitoring\GuardedErrorReporter;
use App\Support\Monitoring\NullErrorReporter;
use App\Support\Monitoring\WebhookErrorReporter;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

/** V-04: the provider-neutral error reporting hook: off by default, config-driven, never throws, never leaks the message by default. */
class ErrorReportingTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    private function enableWebhook(): void
    {
        config([
            'monitoring.error_reporting.enabled' => true,
            'monitoring.error_reporting.driver' => 'webhook',
            'monitoring.error_reporting.webhook.url' => 'https://errors.example.test/hook',
            'monitoring.error_reporting.webhook.token' => 'tok-1',
        ]);
    }

    public function test_it_is_off_by_default_and_the_default_driver_is_null(): void
    {
        Http::fake();
        $this->assertFalse(config('monitoring.error_reporting.enabled'));
        $this->assertSame('null', config('monitoring.error_reporting.driver'));

        app(ErrorReporter::class)->report(new RuntimeException('x'));

        Http::assertNothingSent();
    }

    public function test_enabled_without_a_driver_sends_nothing(): void
    {
        Http::fake();
        config(['monitoring.error_reporting.enabled' => true]);

        app(ErrorReporter::class)->report(new RuntimeException('x'));

        Http::assertNothingSent();
        $this->assertInstanceOf(GuardedErrorReporter::class, app(ErrorReporter::class));
    }

    public function test_the_webhook_driver_posts_class_location_and_request_id_but_no_message(): void
    {
        Http::fake();
        $this->enableWebhook();
        Log::shareContext(['request_id' => 'req-hook-0001']);

        app(ErrorReporter::class)->report(new RuntimeException('cost 16.60 for formula X', 3));

        Http::assertSent(function (Request $request): bool {
            $body = $request->data();

            return $request->url() === 'https://errors.example.test/hook'
                && $request->hasHeader('Authorization', 'Bearer tok-1')
                && $body['exception'] === RuntimeException::class
                && $body['code'] === '3'
                && $body['request_id'] === 'req-hook-0001'
                && $body['environment'] === 'testing'
                && str_ends_with((string) $body['file'], 'ErrorReportingTest.php')
                && is_int($body['line'])
                && ! array_key_exists('message', $body)
                && ! str_contains(json_encode($body), '16.60');
        });
    }

    public function test_the_message_is_sent_only_when_switched_on(): void
    {
        Http::fake();
        $this->enableWebhook();
        config(['monitoring.error_reporting.include_message' => true]);

        app(ErrorReporter::class)->report(new RuntimeException('plain text'));

        Http::assertSent(fn (Request $request): bool => $request['message'] === 'plain text');
    }

    public function test_the_same_failure_is_reported_once_per_throttle_window(): void
    {
        Http::fake();
        $this->enableWebhook();

        $raise = fn () => new RuntimeException('again');
        $reporter = app(ErrorReporter::class);
        $first = $raise();
        $reporter->report($first);
        $reporter->report($first);
        $reporter->report(new RuntimeException('different line'));

        Http::assertSentCount(2);
    }

    public function test_answers_to_the_caller_are_not_reported(): void
    {
        Http::fake();
        $this->enableWebhook();

        app(ErrorReporter::class)->report(new class('rule') extends BusinessRuleViolationException {});
        app(ErrorReporter::class)->report(new ValidationException(validator([], [])));
        app(ErrorReporter::class)->report(new NotFoundHttpException);

        Http::assertNothingSent();
    }

    public function test_a_delivery_failure_never_throws(): void
    {
        Http::fake(fn () => throw new ConnectionException('down'));
        $this->enableWebhook();

        app(ErrorReporter::class)->report(new RuntimeException('x'));

        $this->addToAssertionCount(1);
    }

    public function test_the_webhook_driver_without_a_url_does_nothing(): void
    {
        Http::fake();
        config(['monitoring.error_reporting.webhook.url' => null]);

        (new WebhookErrorReporter(app(ErrorReportPayload::class)))->report(new RuntimeException('x'));

        Http::assertNothingSent();
    }

    public function test_the_log_driver_writes_one_structured_line(): void
    {
        config(['monitoring.error_reporting.enabled' => true, 'monitoring.error_reporting.driver' => 'log', 'monitoring.error_reporting.log_channel' => 'stack']);
        Log::spy();
        $channel = \Mockery::mock();
        Log::shouldReceive('channel')->with('stack')->andReturn($channel);
        $channel->shouldReceive('error')->once()->withArgs(fn ($message, $context) => $message === 'error.reported' && $context['exception'] === RuntimeException::class);
        Log::shouldReceive('sharedContext')->andReturn([]);

        app(ErrorReporter::class)->report(new RuntimeException('x'));
    }

    public function test_the_null_reporter_is_a_no_op(): void
    {
        (new NullErrorReporter)->report(new RuntimeException('x'));

        $this->addToAssertionCount(1);
    }

    public function test_an_unhandled_exception_in_a_request_reaches_the_hook(): void
    {
        Http::fake();
        $this->enableWebhook();
        Route::get('/__boom', fn () => throw new RuntimeException('boom'));

        $this->get('/__boom')->assertStatus(500);

        Http::assertSent(fn (Request $request): bool => $request['exception'] === RuntimeException::class && $request['route'] === null);
    }

    /** @return array<string, array{string}> */
    public static function refusedUrls(): array
    {
        return [
            'private address' => ['https://10.0.0.5/hook'],
            'cloud metadata' => ['http://169.254.169.254/latest/meta-data'],
            'credentials in the url' => ['https://user:pass@errors.example.test/hook'],
        ];
    }

    #[DataProvider('refusedUrls')]
    public function test_the_webhook_refuses_a_private_or_metadata_url_and_sends_nothing(string $url): void
    {
        Http::fake();
        $this->enableWebhook();
        config(['monitoring.error_reporting.webhook.url' => $url]);

        app(ErrorReporter::class)->report(new RuntimeException('x'));

        Http::assertNothingSent();
    }
}
