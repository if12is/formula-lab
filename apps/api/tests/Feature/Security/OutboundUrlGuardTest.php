<?php

namespace Tests\Feature\Security;

use App\Exceptions\Domain\OutboundUrlRejectedException;
use App\Exceptions\Domain\SanadIntegrationException;
use App\Integrations\Anthropic\HttpMessagesClient;
use App\Integrations\Sanad\SanadClient;
use App\Support\Security\GuardedHttp;
use App\Support\Security\OutboundUrlGuard;
use GuzzleHttp\Psr7\Request as GuzzleRequest;
use GuzzleHttp\Psr7\Response as GuzzleResponse;
use GuzzleHttp\Psr7\Uri;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** U-06 (A10): the SSRF guard on the URLs the server calls (Sanad direct mode, the model provider). */
class OutboundUrlGuardTest extends TestCase
{
    private function guard(array $resolved = []): OutboundUrlGuard
    {
        return new OutboundUrlGuard(fn (string $host): array => $resolved[$host] ?? []);
    }

    private function inProduction(): void
    {
        $this->app['env'] = 'production';
    }

    /** @return array<string, array{string}> */
    public static function forbiddenForPublicPurposes(): array
    {
        return [
            'metadata' => ['https://169.254.169.254/latest/meta-data'],
            'metadata name' => ['https://metadata.google.internal/'],
            'loopback' => ['https://127.0.0.1/'],
            'localhost' => ['https://localhost/'],
            'ipv6 loopback' => ['https://[::1]/'],
            'private 10' => ['https://10.0.0.5/'],
            'private 172' => ['https://172.16.4.2/'],
            'private 192' => ['https://192.168.1.20/'],
            'link local' => ['https://169.254.10.1/'],
            'zero' => ['https://0.0.0.0/'],
        ];
    }

    #[DataProvider('forbiddenForPublicPurposes')]
    public function test_a_public_purpose_refuses_internal_addresses(string $url): void
    {
        $this->inProduction();

        $this->expectException(OutboundUrlRejectedException::class);
        $this->guard()->assert($url, 'assistant');
    }

    public function test_a_host_name_that_resolves_to_an_internal_address_is_refused(): void
    {
        $this->inProduction();

        $this->expectException(OutboundUrlRejectedException::class);
        $this->guard(['api.evil.example' => ['93.184.216.34', '10.1.2.3']])->assert('https://api.evil.example/v1', 'assistant');
    }

    public function test_a_public_https_address_passes(): void
    {
        $this->inProduction();

        $this->guard(['api.anthropic.com' => ['160.79.104.10']])->assert('https://api.anthropic.com', 'assistant');
        $this->guard()->assert('https://93.184.216.34/x', 'assistant');
        $this->addToAssertionCount(1);
    }

    public function test_plain_http_credentials_and_other_schemes_are_refused(): void
    {
        $guard = $this->guard();
        foreach (['http://93.184.216.34/', 'ftp://93.184.216.34/', 'file:///etc/passwd', 'gopher://93.184.216.34/', 'https://user:pass@93.184.216.34/', 'not a url', '//93.184.216.34/'] as $url) {
            try {
                $guard->assert($url, 'assistant');
                $this->fail("{$url} should be refused");
            } catch (OutboundUrlRejectedException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_the_sanad_purpose_allows_a_lan_address_over_http_but_never_metadata_or_link_local(): void
    {
        $this->inProduction();
        $guard = $this->guard();

        $guard->assert('http://192.168.1.20:8000', 'sanad');
        $guard->assert('http://10.0.0.7:8000', 'sanad');
        $this->addToAssertionCount(2);

        foreach (['http://169.254.169.254/', 'http://169.254.10.1/', 'http://127.0.0.1:8000/'] as $url) {
            try {
                $guard->assert($url, 'sanad');
                $this->fail("{$url} should be refused");
            } catch (OutboundUrlRejectedException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_loopback_is_allowed_only_in_the_local_and_testing_environments(): void
    {
        $this->guard()->assert('http://127.0.0.1:8001', 'sanad');
        $this->addToAssertionCount(1);

        $this->inProduction();
        $this->expectException(OutboundUrlRejectedException::class);
        $this->guard()->assert('http://127.0.0.1:8001', 'sanad');
    }

    public function test_plain_http_to_a_loopback_stub_is_allowed_in_local_and_testing_only(): void
    {
        // The e2e run points the model provider at a scripted stub on 127.0.0.1.
        $this->guard()->assert('http://127.0.0.1:8362', 'assistant');
        $this->addToAssertionCount(1);

        $this->inProduction();
        $this->expectException(OutboundUrlRejectedException::class);
        $this->guard()->assert('http://127.0.0.1:8362', 'assistant');
    }

    public function test_the_message_is_translated_and_does_not_echo_credentials(): void
    {
        try {
            $this->guard()->assert('https://admin:s3cret@93.184.216.34/', 'assistant');
            $this->fail('refused');
        } catch (OutboundUrlRejectedException $exception) {
            $this->assertStringNotContainsString('s3cret', $exception->getMessage());
            $this->assertStringNotContainsString('exceptions.', $exception->getMessage());
        }
    }

    public function test_the_sanad_client_refuses_a_metadata_base_url_before_any_request(): void
    {
        Http::preventStrayRequests();
        config(['sanad.client.base_url' => 'http://169.254.169.254', 'sanad.client.token' => 'tok']);

        $this->expectException(OutboundUrlRejectedException::class);
        $this->callSanad();
    }

    public function test_the_model_provider_client_refuses_an_internal_base_url_and_sends_no_key(): void
    {
        Http::preventStrayRequests();
        config(['assistant.provider.base_url' => 'https://10.0.0.5', 'assistant.provider.api_key' => 'sk-test-secret']);

        $this->inProduction();
        $this->expectException(OutboundUrlRejectedException::class);
        (new HttpMessagesClient)->create(['model' => 'x']);
    }

    private function callSanad(): void
    {
        $client = app(SanadClient::class);
        $method = new \ReflectionMethod($client, 'pending');
        $method->setAccessible(true);
        $this->inProduction();
        try {
            $method->invoke($client);
        } catch (SanadIntegrationException $exception) {
            $this->fail('Unexpected '.$exception->getMessage());
        }
    }

    public function test_the_reference_data_client_refuses_a_forbidden_address_before_any_request_is_sent(): void
    {
        $this->inProduction();
        Http::preventStrayRequests();

        $this->expectException(OutboundUrlRejectedException::class);

        GuardedHttp::referenceData()->get('https://169.254.169.254/latest/meta-data');
    }

    public function test_the_reference_data_client_checks_every_redirect_hop_and_follows_at_most_five(): void
    {
        $this->inProduction();
        $options = (new \ReflectionProperty(PendingRequest::class, 'options'))->getValue(GuardedHttp::referenceData());
        $redirects = $options['allow_redirects'];

        $this->assertSame(5, $redirects['max']);
        $request = new GuzzleRequest('GET', 'https://static.example.org/file');
        $response = new GuzzleResponse(302, ['Location' => 'http://169.254.169.254/']);

        // A public host answering with a redirect to the metadata address is refused; a redirect to another public host is not.
        $this->assertThrows(fn () => $redirects['on_redirect']($request, $response, new Uri('http://169.254.169.254/')), OutboundUrlRejectedException::class);
        $redirects['on_redirect']($request, $response, new Uri('https://cdn.example.org/file'));
        $this->addToAssertionCount(1);
    }
}
