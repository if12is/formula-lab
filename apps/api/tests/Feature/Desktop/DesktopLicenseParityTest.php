<?php

namespace Tests\Feature\Desktop;

use App\Enums\License\LicenseStatus;
use App\Services\License\PlanCatalog;
use App\Support\License\LicenseVerifier;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

/**
 * U-09 on the desktop: the Electron app verifies licenses offline with a TypeScript twin of the PHP verifier (Ed25519 via node:crypto).
 * Here PHP issues licenses with a throwaway key and BOTH verifiers must give the same status for every case.
 */
class DesktopLicenseParityTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/fl-desktop-lic-'.bin2hex(random_bytes(4));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir.'/*') ?: []);
        rmdir($this->dir);
        parent::tearDown();
    }

    public function test_the_desktop_knows_exactly_the_plans_of_the_server(): void
    {
        $plans = json_decode(file_get_contents(config('desktop.plans_path')), true)['plans'];

        $this->assertEqualsCanonicalizing(array_keys(config('plans.plans')), $plans);
    }

    /** @return array{status: string, license?: array<string, mixed>} */
    private function desktopVerdict(string $contents, string $publicKey, string $now, ?string $tenant = null, ?string $device = null): array
    {
        $result = Process::path(base_path('../desktop'))->timeout(30)
            ->input(json_encode(['contents' => $contents, 'publicKey' => $publicKey, 'now' => $now, 'expectedTenant' => $tenant, 'deviceId' => $device], JSON_THROW_ON_ERROR))
            ->run([config('engine.node_binary'), '--experimental-transform-types', '--no-warnings', '--import', '../../packages/engine/scripts/node-ts/register.mjs', 'scripts/verify-license.ts']);
        $this->assertTrue($result->successful(), $result->errorOutput());

        return json_decode($result->output(), true);
    }

    public function test_php_and_the_desktop_verifier_agree_on_every_status(): void
    {
        $this->artisan('license:generate-keys', ['secret_key_path' => $this->dir.'/owner.key'])->assertSuccessful();
        $public = base64_encode(sodium_crypto_sign_publickey_from_secretkey(base64_decode(trim(file_get_contents($this->dir.'/owner.key')))));
        config(['license.private_key_path' => $this->dir.'/owner.key', 'license.public_key' => $public]);

        $issue = function (string $name, array $options) {
            $this->artisan('license:issue', $options + ['--tenant' => 'Acme', '--plan' => 'professional', '--issued-at' => '2026-12-01T00:00:00Z', '--expires-at' => '2027-12-01T00:00:00Z', '--out' => $this->dir.'/'.$name])->assertSuccessful();

            return file_get_contents($this->dir.'/'.$name);
        };
        $plain = $issue('plain.lic', []);
        $bound = $issue('bound.lic', ['--device' => 'dev-1']);
        $tampered = json_encode(['payload' => rtrim(strtr(base64_encode(json_encode(['tenant' => 'Acme', 'plan' => 'factory', 'features' => [], 'issued_at' => '2026-12-01T00:00:00Z', 'expires_at' => '2027-12-01T00:00:00Z'])), '+/', '-_'), '=')] + json_decode($plain, true));

        $cases = [
            'valid' => [$plain, '2026-12-04T00:00:00Z', null, null],
            'valid at issue second' => [$plain, '2026-12-01T00:00:00Z', null, null],
            'not yet valid' => [$plain, '2026-11-30T23:59:59Z', null, null],
            'expired at expiry second' => [$plain, '2027-12-01T00:00:00Z', null, null],
            'wrong tenant' => [$plain, '2026-12-04T00:00:00Z', 'Other', null],
            'right tenant' => [$plain, '2026-12-04T00:00:00Z', 'Acme', null],
            'bound ok' => [$bound, '2026-12-04T00:00:00Z', null, 'dev-1'],
            'bound wrong device' => [$bound, '2026-12-04T00:00:00Z', null, 'dev-2'],
            'bound no device' => [$bound, '2026-12-04T00:00:00Z', null, null],
            'tampered' => [$tampered, '2026-12-04T00:00:00Z', null, null],
            'garbage' => ['not json', '2026-12-04T00:00:00Z', null, null],
        ];

        foreach ($cases as $name => [$contents, $now, $tenant, $device]) {
            $php = app(LicenseVerifier::class)->verify($contents, $public, CarbonImmutable::parse($now), app(PlanCatalog::class)->planKeys(), $tenant, $device);
            $desktop = $this->desktopVerdict($contents, $public, $now, $tenant, $device);
            $this->assertSame($php->status->value, $desktop['status'], $name);
        }

        $this->assertSame(LicenseStatus::Valid->value, $this->desktopVerdict($plain, $public, '2026-12-04T00:00:00Z')['status']);
        $this->assertSame(LicenseStatus::BadSignature->value, $this->desktopVerdict($tampered, $public, '2026-12-04T00:00:00Z')['status']);
    }
}
