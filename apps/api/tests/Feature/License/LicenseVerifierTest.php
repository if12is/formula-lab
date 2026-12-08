<?php

namespace Tests\Feature\License;

use App\Enums\License\LicenseStatus;
use App\Support\License\LicenseCheck;
use App\Support\License\LicenseFormat;
use App\Support\License\LicenseSigner;
use App\Support\License\LicenseVerifier;
use Carbon\CarbonImmutable;
use Tests\Concerns\IssuesTestLicenses;
use Tests\TestCase;

/** U-09: offline verification with the public key only. Tamper, wrong key, expiry, binding and malformed files each get their own named status. */
class LicenseVerifierTest extends TestCase
{
    use IssuesTestLicenses;

    private const PLANS = ['free', 'professional', 'factory'];

    private function verify(?string $text, ?string $now = '2026-12-04T00:00:00Z', ?string $publicKey = null, ?string $tenant = null, ?string $device = null, ?string $tenantId = null): LicenseCheck
    {
        return (new LicenseVerifier)->verify($text, $publicKey ?? base64_encode($this->licenseKeys()['public']), CarbonImmutable::parse($now), self::PLANS, $tenant, $device, $tenantId);
    }

    public function test_a_good_license_verifies_and_carries_its_claims(): void
    {
        $check = $this->verify($this->signedLicense('professional', ['formulas', 'tiers'], device: 'dev-1'), device: 'dev-1');

        $this->assertSame(LicenseStatus::Valid, $check->status);
        $this->assertSame('Acme', $check->license->tenant);
        $this->assertSame('professional', $check->license->plan);
        $this->assertSame(['formulas', 'tiers'], $check->license->features);
        $this->assertSame('2026-12-01T00:00:00Z', $check->license->toArray()['issued_at']);
        $this->assertSame('2027-12-01T00:00:00Z', $check->license->toArray()['expires_at']);
        $this->assertTrue($check->license->grants('tiers'));
        $this->assertFalse($check->license->grants('production'));
    }

    public function test_the_file_format_is_the_documented_envelope(): void
    {
        $envelope = json_decode($this->signedLicense(), true);

        $this->assertSame('fl-license', $envelope['format']);
        $this->assertSame(1, $envelope['version']);
        $this->assertSame('Ed25519', $envelope['alg']);
        $this->assertSame(SODIUM_CRYPTO_SIGN_BYTES, strlen(LicenseFormat::decode($envelope['signature'])));
        $claims = json_decode(LicenseFormat::decode($envelope['payload']), true);
        $this->assertSame(['expires_at', 'features', 'issued_at', 'plan', 'tenant'], array_keys($claims));
    }

    public function test_changing_one_claim_breaks_the_signature(): void
    {
        $envelope = json_decode($this->signedLicense('free', ['calculators']), true);
        $claims = json_decode(LicenseFormat::decode($envelope['payload']), true);
        $claims['plan'] = 'factory';
        $claims['features'] = ['calculators', 'production'];
        $envelope['payload'] = LicenseFormat::encode(json_encode($claims));

        $this->assertSame(LicenseStatus::BadSignature, $this->verify(json_encode($envelope))->status);
    }

    public function test_extending_the_expiry_breaks_the_signature(): void
    {
        $envelope = json_decode($this->signedLicense(expiresAt: '2026-12-02T00:00:00Z'), true);
        $claims = json_decode(LicenseFormat::decode($envelope['payload']), true);
        $claims['expires_at'] = '2099-01-01T00:00:00Z';
        $envelope['payload'] = LicenseFormat::encode(json_encode($claims));

        $this->assertSame(LicenseStatus::BadSignature, $this->verify(json_encode($envelope), '2026-12-03T00:00:00Z')->status);
    }

    public function test_flipping_a_signature_bit_breaks_it(): void
    {
        $envelope = json_decode($this->signedLicense(), true);
        $raw = LicenseFormat::decode($envelope['signature']);
        $raw[10] = chr(ord($raw[10]) ^ 1);
        $envelope['signature'] = LicenseFormat::encode($raw);

        $this->assertSame(LicenseStatus::BadSignature, $this->verify(json_encode($envelope))->status);
    }

    public function test_a_license_signed_by_another_key_is_refused(): void
    {
        $other = LicenseSigner::generateKeyPair();
        $text = $this->signedLicense(secret: $other['secret']);

        $check = $this->verify($text);

        $this->assertSame(LicenseStatus::BadSignature, $check->status);
        $this->assertNull($check->license, 'claims of an unverified file are never exposed');
        $this->assertSame(LicenseStatus::Valid, $this->verify($text, publicKey: base64_encode($other['public']))->status);
    }

    public function test_the_expiry_instant_is_expired_and_the_second_before_is_valid(): void
    {
        $text = $this->signedLicense(expiresAt: '2026-12-10T12:00:00Z');

        $this->assertSame(LicenseStatus::Valid, $this->verify($text, '2026-12-10T11:59:59Z')->status);
        $this->assertSame(LicenseStatus::Expired, $this->verify($text, '2026-12-10T12:00:00Z')->status);
        $this->assertSame('professional', $this->verify($text, '2027-01-01T00:00:00Z')->license->plan, 'an expired license still says what it was');
    }

    public function test_before_issue_is_not_yet_valid(): void
    {
        $text = $this->signedLicense(issuedAt: '2026-12-10T00:00:00Z');

        $this->assertSame(LicenseStatus::NotYetValid, $this->verify($text, '2026-12-09T23:59:59Z')->status);
        $this->assertSame(LicenseStatus::Valid, $this->verify($text, '2026-12-10T00:00:00Z')->status);
    }

    public function test_tenant_and_device_bindings(): void
    {
        $text = $this->signedLicense(device: 'dev-1');

        $this->assertSame(LicenseStatus::WrongTenant, $this->verify($text, tenant: 'Other', device: 'dev-1')->status);
        $this->assertSame(LicenseStatus::Valid, $this->verify($text, tenant: 'Acme', device: 'dev-1')->status);
        $this->assertSame(LicenseStatus::WrongDevice, $this->verify($text, device: 'dev-2')->status);
        $this->assertSame(LicenseStatus::WrongDevice, $this->verify($text, device: null)->status);
        $this->assertSame(LicenseStatus::Valid, $this->verify($this->signedLicense(), device: 'anything')->status, 'an unbound license runs anywhere');
    }

    public function test_the_stable_tenant_id_binds_the_license_and_ignores_the_name(): void
    {
        $id = '9b2f6c1e-3d4a-4b7e-8a10-5c6d7e8f9a0b';
        $text = $this->signedLicense(tenantId: $id);

        $check = $this->verify($text, tenantId: $id);
        $this->assertSame(LicenseStatus::Valid, $check->status);
        $this->assertSame($id, $check->license->tenantId);
        $this->assertSame($id, $check->license->toArray()['tenant_id']);
        $this->assertFalse($check->license->isNameOnly());
        $this->assertSame(LicenseStatus::WrongTenant, $this->verify($text, tenantId: '00000000-0000-4000-8000-000000000000')->status);
        // A renamed tenant: the name in the licence no longer matches, the id does.
        $this->assertSame(LicenseStatus::Valid, $this->verify($text, tenant: 'Renamed Co', tenantId: $id)->status);
        // No id configured on this install: no id check.
        $this->assertSame(LicenseStatus::Valid, $this->verify($text)->status);
    }

    public function test_a_name_only_license_still_verifies_by_name_and_is_flagged_deprecated(): void
    {
        $text = $this->signedLicense();

        $check = $this->verify($text, tenant: 'Acme', tenantId: '9b2f6c1e-3d4a-4b7e-8a10-5c6d7e8f9a0b');
        $this->assertSame(LicenseStatus::Valid, $check->status, 'the id setting does not apply to a licence that carries none');
        $this->assertTrue($check->license->isNameOnly());
        $this->assertSame(LicenseStatus::WrongTenant, $this->verify($text, tenant: 'Other')->status);
        $this->assertArrayNotHasKey('tenant_id', json_decode(LicenseFormat::decode(json_decode($text, true)['payload']), true), 'a name-only licence signs no tenant_id claim');
    }

    public function test_a_tenant_id_claim_of_the_wrong_type_is_unreadable(): void
    {
        $keys = $this->licenseKeys();
        $payload = json_encode(['tenant' => 'Acme', 'tenant_id' => 5, 'plan' => 'professional', 'features' => [], 'issued_at' => '2026-12-01T00:00:00Z', 'expires_at' => '2027-12-01T00:00:00Z']);
        $text = json_encode(['format' => LicenseFormat::FORMAT, 'version' => 1, 'alg' => 'Ed25519', 'payload' => LicenseFormat::encode($payload), 'signature' => LicenseFormat::encode(sodium_crypto_sign_detached($payload, $keys['secret']))]);

        $this->assertSame(LicenseStatus::Unreadable, $this->verify($text)->status);
    }

    public function test_a_plan_the_catalog_does_not_know_is_refused(): void
    {
        $this->assertSame(LicenseStatus::UnknownPlan, $this->verify($this->signedLicense('platinum', ['formulas']))->status);
    }

    public function test_missing_and_malformed_files(): void
    {
        $this->assertSame(LicenseStatus::Missing, $this->verify(null)->status);
        $this->assertSame(LicenseStatus::Missing, $this->verify("  \n")->status);
        $this->assertSame(LicenseStatus::Unreadable, $this->verify('not json')->status);
        $this->assertSame(LicenseStatus::Unreadable, $this->verify('{"format":"other"}')->status);

        $envelope = json_decode($this->signedLicense(), true);
        $this->assertSame(LicenseStatus::Unreadable, $this->verify(json_encode([...$envelope, 'alg' => 'HS256']))->status);
        $this->assertSame(LicenseStatus::Unreadable, $this->verify(json_encode([...$envelope, 'signature' => 'abc']))->status);
        $this->assertSame(LicenseStatus::Unreadable, $this->verify(json_encode([...$envelope, 'payload' => '***']))->status);
    }

    public function test_a_signed_payload_with_a_bad_shape_is_unreadable_not_valid(): void
    {
        $payload = json_encode(['tenant' => 'Acme', 'plan' => 'free', 'features' => 'calculators', 'issued_at' => '2026-12-01T00:00:00Z', 'expires_at' => '2027-12-01T00:00:00Z']);
        $text = json_encode([
            'format' => 'fl-license', 'version' => 1, 'alg' => 'Ed25519',
            'payload' => LicenseFormat::encode($payload),
            'signature' => LicenseFormat::encode(sodium_crypto_sign_detached($payload, $this->licenseKeys()['secret'])),
        ]);

        $this->assertSame(LicenseStatus::Unreadable, $this->verify($text)->status);
    }

    public function test_no_or_broken_public_key_means_nothing_is_valid(): void
    {
        $text = $this->signedLicense();

        $this->assertSame(LicenseStatus::NoPublicKey, (new LicenseVerifier)->verify($text, null, CarbonImmutable::parse('2026-12-04T00:00:00Z'), self::PLANS)->status);
        $this->assertSame(LicenseStatus::NoPublicKey, $this->verify($text, publicKey: 'AAAA')->status);
    }

    public function test_dates_must_be_strict_utc_instants(): void
    {
        $this->assertNotNull(LicenseSigner::parseDate('2026-12-01T00:00:00Z'));
        $this->assertNull(LicenseSigner::parseDate('2026-12-01'));
        $this->assertNull(LicenseSigner::parseDate('2026-12-01T00:00:00+02:00'));
        $this->assertNull(LicenseSigner::parseDate('2026-02-30T00:00:00Z'));
    }
}
