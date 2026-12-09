<?php

/*
| The signed license (U-09). A license is one file signed with Ed25519 (libsodium); this app only ever holds the PUBLIC key, so it
| verifies offline and cannot issue anything. The private key lives with the owner and is never stored in the repository: the issue
| command reads it from the path in LICENSE_PRIVATE_KEY_PATH. Which features a plan carries is config/plans.php.
*/
return [
    /*
    | Whether the plan is enforced (W-01). OFF by default, so existing flows and the demo run as before; switch it on per environment
    | with LICENSE_ENFORCE=true. With it on, a visitor without a valid license gets the fallback plan (config/plans.php).
    */
    'enforce' => (bool) env('LICENSE_ENFORCE', false),

    /* Where the license file is installed. A relative path is under storage/app. */
    'path' => env('LICENSE_PATH', 'license/license.lic'),

    /*
    | The owner's PUBLIC key: 32 bytes, base64 (printed by `php artisan license:generate-keys`). Not a secret. Null until the owner
    | generates the pair (HUMAN-TODO U-09): with enforcement on and no key, no license can be valid.
    */
    'public_key' => env('LICENSE_PUBLIC_KEY'),

    /*
    | A license is bound to its tenant by the stable `tenant_id` claim (tenants.id, CL-2 / OWNER-DECISIONS item 8): valid only when it equals this id;
    | null skips the check. A tenant renamed later still matches.
    */
    'tenant_id' => env('LICENSE_TENANT_ID'),

    /*
    | DEPRECATED: licences issued before `tenant_id` existed carry only the tenant NAME and are matched by it (valid only for this name; null skips
    | the check). They still work; reissue them with `license:issue --tenant-id=...`. A licence that carries `tenant_id` ignores this setting.
    */
    'tenant' => env('LICENSE_TENANT'),

    /* A license bound to a device is valid only on the device with this id; null means this install has no device id (a bound license is then refused). */
    'device_id' => env('LICENSE_DEVICE_ID'),

    /*
    | Offline clock guard (U-09, OWNER-DECISIONS 24). The install remembers the latest time it has seen (a high-water mark). A clock set back by MORE than this
    | many hours below that mark invalidates the licence (status clock_rolled_back) until it is verified online; up to this many hours is tolerated (NTP, a time-zone
    | or DST fix). The owner has not chosen a margin: 24 is the provisional default and can be changed on request.
    */
    'clock_tolerance_hours' => (int) env('LICENSE_CLOCK_TOLERANCE_HOURS', 24),

    /* Where the high-water mark is kept (relative paths are under storage/app). */
    'high_water_path' => env('LICENSE_HIGH_WATER_PATH', 'license/high-water.txt'),

    /* Owner side only: path of the file holding the base64 Ed25519 secret key. Used by `license:issue`; never read by the web app. */
    'private_key_path' => env('LICENSE_PRIVATE_KEY_PATH'),
];
