<?php

namespace Tests\Feature\License;

use App\Actions\License\IssueLicenseAction;
use App\Enums\License\LicenseStatus;
use App\Exceptions\Domain\LicenseException;
use App\Services\License\LicenseService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Tests\TestCase;

/** U-09: the owner-side commands and the verify command, end to end with throwaway keys in a temp directory. */
class LicenseCommandsTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/fl-lic-'.bin2hex(random_bytes(4));
        mkdir($this->dir);
        CarbonImmutable::setTestNow('2026-12-04T00:00:00Z');
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        array_map('unlink', glob($this->dir.'/*') ?: []);
        rmdir($this->dir);
        parent::tearDown();
    }

    /** @return string the public key */
    private function generateKeys(): string
    {
        $this->artisan('license:generate-keys', ['secret_key_path' => $this->dir.'/owner.key'])->assertSuccessful();
        $this->assertSame(0600, fileperms($this->dir.'/owner.key') & 0777);
        $public = $this->publicKeyFromKeyFile();
        config(['license.private_key_path' => $this->dir.'/owner.key', 'license.public_key' => $public]);

        return $public;
    }

    private function publicKeyFromKeyFile(): string
    {
        $secret = base64_decode(trim(file_get_contents($this->dir.'/owner.key')), true);

        return base64_encode(sodium_crypto_sign_publickey_from_secretkey($secret));
    }

    public function test_generate_keys_refuses_to_overwrite_a_key(): void
    {
        $this->generateKeys();

        $this->artisan('license:generate-keys', ['secret_key_path' => $this->dir.'/owner.key'])->assertFailed();
    }

    public function test_issue_then_verify_round_trip(): void
    {
        $this->generateKeys();

        $this->artisan('license:issue', [
            '--tenant' => 'Acme', '--plan' => 'professional', '--issued-at' => '2026-12-01T00:00:00Z', '--expires-at' => '2027-12-01T00:00:00Z',
            '--out' => $this->dir.'/a.lic',
        ])->assertSuccessful();

        $this->artisan('license:verify', ['file' => $this->dir.'/a.lic'])->expectsOutputToContain('Acme')->assertSuccessful();

        $check = app(LicenseService::class)->check(file_get_contents($this->dir.'/a.lic'));
        $this->assertSame(LicenseStatus::Valid, $check->status);
        $this->assertContains('tiers', $check->license->features);
        $this->assertNotContains('production', $check->license->features);
    }

    private function deprecation(): string
    {
        return Str::before(__('license.command.name_only_deprecated'), ':');
    }

    public function test_issue_with_a_tenant_id_signs_it_and_without_one_warns_of_the_deprecation(): void
    {
        $this->generateKeys();
        $id = '9b2f6c1e-3d4a-4b7e-8a10-5c6d7e8f9a0b';

        $this->artisan('license:issue', [
            '--tenant' => 'Acme', '--tenant-id' => $id, '--plan' => 'professional', '--issued-at' => '2026-12-01T00:00:00Z', '--expires-at' => '2027-12-01T00:00:00Z',
            '--out' => $this->dir.'/id.lic',
        ])->doesntExpectOutputToContain($this->deprecation())->assertSuccessful();
        $this->assertSame($id, app(LicenseService::class)->check(file_get_contents($this->dir.'/id.lic'))->license->tenantId);

        $this->artisan('license:issue', [
            '--tenant' => 'Acme', '--plan' => 'professional', '--issued-at' => '2026-12-01T00:00:00Z', '--expires-at' => '2027-12-01T00:00:00Z',
            '--out' => $this->dir.'/name.lic',
        ])->expectsOutputToContain($this->deprecation())->assertSuccessful();
        $this->artisan('license:verify', ['file' => $this->dir.'/name.lic'])->expectsOutputToContain($this->deprecation())->assertSuccessful();
        $this->artisan('license:verify', ['file' => $this->dir.'/id.lic'])->doesntExpectOutputToContain($this->deprecation())->assertSuccessful();
    }

    public function test_issue_refuses_a_tenant_id_that_is_not_a_uuid(): void
    {
        $this->generateKeys();

        $this->artisan('license:issue', [
            '--tenant' => 'Acme', '--tenant-id' => 'acme', '--plan' => 'professional', '--issued-at' => '2026-12-01T00:00:00Z', '--expires-at' => '2027-12-01T00:00:00Z',
            '--out' => $this->dir.'/bad.lic',
        ])->assertFailed();
        $this->assertFileDoesNotExist($this->dir.'/bad.lic');
    }

    public function test_features_option_narrows_the_license_and_device_binds_it(): void
    {
        $this->generateKeys();

        $this->artisan('license:issue', [
            '--tenant' => 'Acme', '--plan' => 'professional', '--issued-at' => '2026-12-01T00:00:00Z', '--expires-at' => '2027-12-01T00:00:00Z',
            '--features' => ['formulas,tiers'], '--device' => 'dev-9', '--out' => $this->dir.'/b.lic',
        ])->assertSuccessful();

        config(['license.device_id' => 'dev-9']);
        $check = app(LicenseService::class)->check(file_get_contents($this->dir.'/b.lic'));
        $this->assertSame(['formulas', 'tiers'], $check->license->features);
        $this->assertSame(LicenseStatus::Valid, $check->status);

        config(['license.device_id' => 'other']);
        $this->artisan('license:verify', ['file' => $this->dir.'/b.lic'])->assertFailed();
    }

    public function test_verify_fails_for_a_tampered_file_an_expired_one_and_a_missing_one(): void
    {
        $this->generateKeys();
        $this->artisan('license:issue', [
            '--tenant' => 'Acme', '--plan' => 'factory', '--issued-at' => '2026-01-01T00:00:00Z', '--expires-at' => '2026-02-01T00:00:00Z', '--out' => $this->dir.'/old.lic',
        ])->assertSuccessful();
        $this->artisan('license:verify', ['file' => $this->dir.'/old.lic'])->assertFailed();

        $this->artisan('license:issue', [
            '--tenant' => 'Acme', '--plan' => 'free', '--issued-at' => '2026-12-01T00:00:00Z', '--expires-at' => '2027-12-01T00:00:00Z', '--out' => $this->dir.'/ok.lic',
        ])->assertSuccessful();
        $envelope = json_decode(file_get_contents($this->dir.'/ok.lic'), true);
        $envelope['signature'] = strrev($envelope['signature']);
        file_put_contents($this->dir.'/bad.lic', json_encode($envelope));
        $this->artisan('license:verify', ['file' => $this->dir.'/bad.lic'])->assertFailed();

        $this->artisan('license:verify', ['file' => $this->dir.'/nope.lic'])->assertFailed();
    }

    public function test_issue_needs_the_private_key_path_from_the_environment_config(): void
    {
        config(['license.private_key_path' => null]);

        $this->artisan('license:issue', [
            '--tenant' => 'Acme', '--plan' => 'free', '--issued-at' => '2026-12-01T00:00:00Z', '--expires-at' => '2027-12-01T00:00:00Z', '--out' => $this->dir.'/x.lic',
        ])->assertFailed();
        $this->assertFileDoesNotExist($this->dir.'/x.lic');
    }

    public function test_issue_never_overwrites_an_existing_file(): void
    {
        $this->generateKeys();
        file_put_contents($this->dir.'/keep.lic', 'keep');

        $this->artisan('license:issue', [
            '--tenant' => 'Acme', '--plan' => 'free', '--issued-at' => '2026-12-01T00:00:00Z', '--expires-at' => '2027-12-01T00:00:00Z', '--out' => $this->dir.'/keep.lic',
        ])->assertFailed();
        $this->assertSame('keep', file_get_contents($this->dir.'/keep.lic'));
    }

    public function test_the_action_rejects_bad_requests_with_translated_domain_exceptions(): void
    {
        $secret = base64_decode(base64_encode(sodium_crypto_sign_secretkey(sodium_crypto_sign_keypair())));
        $issue = app(IssueLicenseAction::class);
        $ok = ['2026-12-01T00:00:00Z', '2027-12-01T00:00:00Z'];

        $this->assertThrowsException(LicenseException::class, fn () => $issue($secret, 'Acme', 'platinum', ...$ok), 'platinum');
        $this->assertThrowsException(LicenseException::class, fn () => $issue($secret, 'Acme', 'free', ...$ok, features: ['teleport']), 'teleport');
        $this->assertThrowsException(LicenseException::class, fn () => $issue($secret, '  ', 'free', ...$ok));
        $this->assertThrowsException(LicenseException::class, fn () => $issue($secret, 'Acme', 'free', 'yesterday', $ok[1]), 'yesterday');
        $this->assertThrowsException(LicenseException::class, fn () => $issue($secret, 'Acme', 'free', $ok[1], $ok[0]));
        $this->assertThrowsException(LicenseException::class, fn () => $issue($secret, 'Acme', 'free', $ok[0], $ok[0]));
    }
}
