<?php

namespace Tests\Feature\License;

use App\Enums\License\LicenseStatus;
use App\Services\License\LicenseService;
use App\Support\Clock\Clock;
use App\Support\Clock\FixedClock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\IssuesTestLicenses;
use Tests\TestCase;

/**
 * U-09: "verifies offline" is a property to prove, not a word: checking a licence needs the public key and a file and nothing else (no network, no database, no private
 * key, no clock of its own).
 */
class LicenseOfflineTest extends TestCase
{
    use IssuesTestLicenses;

    protected bool $signedInAsOwner = false;

    public function test_checking_a_licence_makes_no_network_call_and_no_database_query(): void
    {
        Http::preventStrayRequests();
        Http::fake();
        $this->app->instance(Clock::class, new FixedClock(CarbonImmutable::parse('2026-12-09T00:00:00Z')));
        $this->installLicense($this->signedLicense('professional'));

        $queries = [];
        DB::listen(function ($query) use (&$queries): void {
            $queries[] = $query->sql;
        });

        $check = app(LicenseService::class)->check();

        $this->assertSame(LicenseStatus::Valid, $check->status);
        $this->assertSame([], $queries, 'licence verification must not read the database');
        Http::assertNothingSent();
    }

    public function test_the_verifier_holds_only_the_public_key_and_reads_no_clock_network_or_database(): void
    {
        foreach (glob(app_path('Support/License/*.php')) as $path) {
            $name = basename($path);
            $source = (string) file_get_contents($path);
            $this->assertDoesNotMatchRegularExpression('/\b(Http::|curl_|DB::|fsockopen|stream_socket_client)/', $source, "{$name} reaches the network or the database");
            if ($name === 'LicenseSigner.php') {
                continue;
            }
            $this->assertDoesNotMatchRegularExpression('/\b(now\(\)|time\(\)|Carbon(Immutable)?::now|date\(|sodium_crypto_sign_detached|sodium_crypto_sign_secretkey)/', $source, "{$name} reads the clock or touches a secret key");
        }
    }

    public function test_an_install_with_only_the_public_key_and_no_private_key_path_verifies(): void
    {
        $this->app->instance(Clock::class, new FixedClock(CarbonImmutable::parse('2026-12-09T00:00:00Z')));
        $text = $this->signedLicense('factory');
        $this->installLicense($text);
        config(['license.private_key_path' => null]);

        $this->assertSame(LicenseStatus::Valid, app(LicenseService::class)->check()->status);
        $this->assertNull(config('license.private_key_path'));
    }

    public function test_the_same_file_decides_by_the_injected_time_only(): void
    {
        $text = $this->signedLicense('professional', issuedAt: '2026-12-01T00:00:00Z', expiresAt: '2026-12-10T00:00:00Z');
        $this->installLicense($text);

        $this->app->instance(Clock::class, new FixedClock(CarbonImmutable::parse('2026-12-09T23:59:59Z')));
        $this->assertSame(LicenseStatus::Valid, app(LicenseService::class)->check()->status);

        $this->app->instance(Clock::class, new FixedClock(CarbonImmutable::parse('2026-12-10T00:00:00Z')));
        $this->assertSame(LicenseStatus::Expired, app(LicenseService::class)->check()->status);
    }
}
