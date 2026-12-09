<?php

/*
| U-06: security settings (response headers, rate limits, outbound URL guard). Operating choices only, no chemistry or regulatory values.
| The review that explains each one: orchestration/context/security-review-owasp.md.
*/
return [
    'headers' => [
        /* Sent on every response (web, api, probes). Referrer-Policy keeps the path of a formula out of the Referer sent to the font host. */
        'x_content_type_options' => 'nosniff',
        'referrer_policy' => 'strict-origin-when-cross-origin',
        'x_frame_options' => 'SAMEORIGIN',
        'permissions_policy' => 'camera=(), microphone=(), geolocation=(), payment=(), usb=()',
        'cross_origin_opener_policy' => 'same-origin',

        /* HSTS is only sent over HTTPS. The edge (docker/prod/Caddyfile) sends its own copy; this one covers a deployment without that edge. */
        'hsts' => [
            'enabled' => (bool) env('SECURITY_HSTS_ENABLED', true),
            'max_age' => (int) env('SECURITY_HSTS_MAX_AGE', 31536000),
        ],
    ],

    /*
    | Content-Security-Policy. HTML pages get a per-request script nonce (the inline theme script and the Ziggy routes script carry it; Vite
    | tags get it from Vite::useCspNonce()). style-src keeps 'unsafe-inline' because Vue writes style attributes. Other responses (JSON, the
    | streamed certificate PDF) only get frame-ancestors, because a full policy on a PDF breaks the browser viewer. `report_only` lets a
    | deployment watch the policy before enforcing it.
    */
    'csp' => [
        'enabled' => (bool) env('SECURITY_CSP_ENABLED', true),
        'report_only' => (bool) env('SECURITY_CSP_REPORT_ONLY', false),
        'directives' => [
            'default-src' => ["'self'"],
            'script-src' => ["'self'"],
            'style-src' => ["'self'", "'unsafe-inline'", 'https://fonts.googleapis.com'],
            'font-src' => ["'self'", 'https://fonts.gstatic.com', 'data:'],
            'img-src' => ["'self'", 'data:', 'blob:'],
            'connect-src' => ["'self'"],
            'frame-src' => ["'self'"],
            'object-src' => ["'none'"],
            'base-uri' => ["'self'"],
            'form-action' => ["'self'"],
            'frame-ancestors' => ["'self'"],
        ],
    ],

    'rate_limits' => [
        /* File uploads (certificates of analysis, pack images, EDA documents): requests per minute per client (per user once accounts exist, U-01). */
        'uploads_per_minute' => (int) env('SECURITY_UPLOADS_PER_MINUTE', 20),
        /* Desktop sync (/api/sync/*): requests per minute per device or, before the device header is read, per IP. An operating limit, not a business number. */
        'sync_per_minute' => (int) env('SECURITY_SYNC_PER_MINUTE', 120),
    ],

    /*
    | Outbound URL guard (SSRF). Every URL the server fetches comes from configuration, never from a request, and still goes through
    | App\Support\Security\OutboundUrlGuard: only http(s), no credentials in the URL, and the host must not resolve to a loopback, private,
    | link-local or metadata address unless the purpose is listed in `allow_private`. Sanad direct mode is a LAN address by design.
    | Loopback is allowed only in the local and testing environments (the mock Sanad of G-10).
    */
    'outbound' => [
        'allow_private' => ['sanad'],
        'allow_http' => ['sanad'],
        'allow_loopback_environments' => ['local', 'testing'],
        /* Always refused, whatever the purpose (cloud metadata endpoints). */
        'always_blocked_hosts' => ['169.254.169.254', 'metadata.google.internal', 'fd00:ec2::254'],
    ],
];
