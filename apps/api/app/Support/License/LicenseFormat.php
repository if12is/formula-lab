<?php

namespace App\Support\License;

/**
 * The license file format. One JSON document: the payload (the claims, JSON, URL-safe base64) and a detached Ed25519 signature
 * (URL-safe base64) over the EXACT payload bytes, so no canonical-JSON rule is needed to verify.
 *
 *   {"format":"fl-license","version":1,"alg":"Ed25519","payload":"...","signature":"..."}
 *
 * Payload claims: tenant, plan, features[], issued_at, expires_at (UTC, Y-m-d\TH:i:s\Z), device (optional),
 * tenant_id (optional, the stable tenants.id; a licence without it is matched by tenant name, which is deprecated: CL-2 / OWNER-DECISIONS item 8).
 */
final class LicenseFormat
{
    public const FORMAT = 'fl-license';

    public const VERSION = 1;

    public const ALGORITHM = 'Ed25519';

    public const DATE_FORMAT = 'Y-m-d\TH:i:s\Z';

    public const DATE_PATTERN = '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/';

    public static function encode(string $bytes): string
    {
        return sodium_bin2base64($bytes, SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
    }

    /** Null when the text is not valid URL-safe base64. */
    public static function decode(string $text): ?string
    {
        try {
            return sodium_base642bin($text, SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
        } catch (\SodiumException) {
            return null;
        }
    }
}
