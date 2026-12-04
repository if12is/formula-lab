# U-06: Pre-launch security review against the OWASP Top 10 (2021 categories)

Scope: `apps/api` (Laravel 13, PHP 8.3 here), reviewed 2026-12-04 by reading the code, running the tests named below and running `composer audit` / `pnpm audit`.
Status words: **FIXED** (changed in this task, with a test), **OPEN-U01** (needs sign-in and roles, owner blocker U-01, nothing invented here), **OPEN-OWNER** (needs an owner decision), **OPEN-OTHER** (belongs to another task's file), **ACCEPTED** (known, reasoned, low), **OK** (checked, nothing to fix).

**Overall status: PARTIAL.** The application still has no sign-in and no roles (U-01 is an owner blocker). Until then the only access control in front of the app is the shared edge login in `docker/prod/Caddyfile` (basic auth on everything except `/up`, `/health/*` and `/api/sanad/*`). This review does not claim authorization is done. It lists what depends on U-01 and fixes everything that did not.

Not verified: I did not run a penetration test, a dynamic scanner or a fuzzer; I did not exercise the production Docker image or the Caddy edge; I did not test exploitability of the dependency advisories; I did not review the Electron wrapper or the Sanad side (`wasef201/sanad`).

## Summary table

| # | Category | Worst finding | Status |
| --- | --- | --- | --- |
| A01 | Broken access control | No authentication or authorization on 211 routes (115 state-changing) | OPEN-U01 (High); framework `/storage/{path}` route FIXED; upload names FIXED |
| A02 | Cryptographic failures | Nothing found; composition is encrypted, device tokens hashed | OK; two Info notes |
| A03 | Injection | Nothing found; raw SQL is static or bound, no `v-html` | OK; CSP added as defence in depth |
| A04 | Insecure design | Uploads had no rate limit | FIXED; no-login assistant OPEN-U01 |
| A05 | Security misconfiguration | No app-level security headers or CSP; `/storage/{path}` route on | FIXED; two ACCEPTED |
| A06 | Vulnerable components | `composer audit`: 6 advisories in 4 packages; `pnpm audit`: 12, all dev tools | OPEN-OWNER (no dependency changed) |
| A07 | Identification and authentication failures | No accounts, no 2FA | OPEN-U01 / U-08 |
| A08 | Software and data integrity failures | CI has no dependency audit step | OPEN-OTHER (V-05 owns `ci.yml`) |
| A09 | Logging and monitoring failures | `x-api-key` header spelling was not redacted | FIXED; default dev channel not redacted ACCEPTED |
| A10 | SSRF | No guard on configured outbound URLs | FIXED for two of three call sites; third OPEN-OTHER |

## A01 Broken access control

| ID | Finding | Severity | Status |
| --- | --- | --- | --- |
| A01-1 | Not one of the 211 non-vendor routes carries `auth`, `can:` or any role middleware (`php artisan route:list --json`). 115 are state-changing: approve a formula version (`formulas/{formula}/versions/{version}/approve`), approve a production order (`production/orders/{order}/approve`), publish to Sanad (`formulas/{formula}/publish`, `.../publish/override`), confirm or reject a COA, delete a BOM, export. Anyone who passes the edge login can do all of it. | High | OPEN-U01 |
| A01-2 | 74 FormRequests return `true` from `authorize()` (`app/Http/Requests`, for example `Coa/StoreCoaDocumentRequest.php:13`). They cannot be tightened until roles exist. The only real gates are `decisions.override` and `production.approve` (`app/Providers/AppServiceProvider.php:68,71`), which read the plain `users.role` column, plus the U-07 field filter (`ApplyFieldVisibility`). | High | OPEN-U01 |
| A01-3 | No row-level or tenant scoping on route-model binding (UUIDs only; `tenant_id` columns are nullable and unused). A signed-in user of another tenant could read another tenant's COA, formula or file once more than one tenant exists. Single tenant today. | Medium | OPEN-U01 |
| A01-4 | Laravel's local-disk route was registered: `config/filesystems.php:36` had `'serve' => true`, which adds `GET|PUT /storage/{path}` for the **private** disk that holds certificates and EDA files (found because the new CSRF architecture test listed `PUT /storage/{path}` as a state-changing route without CSRF). It needs a signed URL and nothing in the app creates one (`grep temporaryUrl` is empty), but it is dead attack surface. Now `FILESYSTEM_LOCAL_SERVE` defaults to false. | Medium | FIXED |
| A01-5 | Uploaded file names: COA and pack image actions kept `mb_substr($file->getClientOriginalName(), 0, 255)`; the EDA action stored `getClientOriginalName()` raw (`app/Actions/Eda/RecordEdaChecklistEntryAction.php:31`). The file on disk is always stored under a generated name by `UploadedFile::store()`, so there was no write-path traversal, but the client name (with `../`, control characters or a backslash path) was kept for display and for the download header. All three now use `App\Support\Security\SafeFileName`. Downloads read the path from the database row and routes accept only UUIDs (`routes/coa.php:14`, `routes/eda.php:14`). | Low | FIXED |
| A01-6 | `User::$fillable` contains `role` (`app/Models/User.php:25`). No route creates or updates a user today, so it is not reachable. When U-01 adds registration or a profile form it must not use the request array. The architecture test allows this one exception and fails for any other privilege column (`role`, `is_admin`, ...). `DecisionOverride::$fillable` also has `role`; that is the role the signer held, copied into an append-only audit row, and grants nothing. | Low | ACCEPTED until U-01 |
| A01-7 | Test-only routes (`/__dev/list-demo`, `/__mock/sanad`) are registered only when the environment is `local` or `testing` (`routes/web.php`, `bootstrap/app.php`). By reading the code; the V-01 log records a 404 check in production. I did not re-run it. | Info | OK |

Routes that depend on U-01 (listed in `orchestration/HUMAN-TODO.md`, item U-06): every state-changing route; the approvals and publish routes first, then COA confirm or reject, EDA upload, backup and restore commands, `terms`, exports, the assistant (`/api/assistant/*`). The roles are the owner's decision; none were invented.

## A02 Cryptographic failures

| ID | Finding | Severity | Status |
| --- | --- | --- | --- |
| A02-1 | Formula composition is encrypted with a per-tenant data key wrapped by `APP_MASTER_KEY` (XChaCha20-Poly1305, `config/crypto.php`, `app/Support/Crypto/`). A missing or malformed key fails closed (no plaintext). Key rotation procedure documented. Not re-audited here (U-02). | Info | OK |
| A02-2 | Sanad device tokens are stored as SHA-256 and compared with `hash_equals` (`app/Models/SanadDevice.php:36`, `app/Http/Middleware/AuthenticateSanadDevice.php:30`). Tokens are 48 random characters, so an unsalted hash is adequate. | Info | OK |
| A02-3 | `config/session.php:172` leaves `secure` to `SESSION_SECURE_COOKIE` (null by default); `.env.production.example` sets it to true. `SESSION_ENCRYPT` is false: the session holds only the assistant consent and UI preferences. HSTS: sent by the edge (`docker/prod/Caddyfile`) and now also by the app over HTTPS (`config/security.php`). | Info | OK |

## A03 Injection

| ID | Finding | Severity | Status |
| --- | --- | --- | --- |
| A03-1 | Raw SQL (`selectRaw`, `whereRaw`, `orderByRaw`, `DB::raw`) was read in `app/`: every one is a static string or uses bindings (`app/Support/Compliance/RuleSetAssembler.php:51` binds the product type). `app/Services/DataQa/DataQaListService.php:107` interpolates `DataQaDecisionKind::*->value`, enum constants, not input. | Info | OK |
| A03-2 | List sorting goes through `ListQuery::sortable([...])` whitelists (for example `app/Services/Coa/CoaExtractionListService.php:26`); free-text search uses `ilike` with `%`, `_` escaped (`app/Services/Pricing/PriceListOptionService.php:33`). | Info | OK |
| A03-3 | Child processes use argument arrays, no shell: `pdftotext` (`app/Support/Coa/PdftotextReader.php:19`) on a path the server generated, and the Node engine (`app/Support/Engine/EngineRunner.php:47`). | Info | OK |
| A03-4 | XSS: no `v-html` in `resources/js`, no `{!! !!}` in Blade; Vue and Blade escape. The only inline scripts are the theme paint and the Ziggy routes (now nonce-protected). A CSP was added (A05-1). A pack image upload is checked by content (`image` + `mimes`), SVG is refused (`tests/Feature/Packaging/PackagingBomTest.php:237`). | Info | OK |
| A03-5 | Uploaded files are judged by content: a PHP, HTML or SVG payload named `.pdf` or `.png` is refused, and an oversize file is refused (new `UploadValidationTest`; real files, because the framework's fake upload helper judges by file name). | Info | OK |

## A04 Insecure design

| ID | Finding | Severity | Status |
| --- | --- | --- | --- |
| A04-1 | The three upload routes (`coa.store` `routes/coa.php:12`, `packaging.boms.image.store` `routes/packaging.php:38`, `eda.items.save` `routes/eda.php:16`) had no rate limit. A new limiter `uploads` (`app/Providers/AppServiceProvider.php:104`, default 20 per minute per user or IP, `config/security.php`) covers them. The COA route also triggers a paid model call, so this is cost protection as well. | Medium | FIXED |
| A04-2 | The assistant (`routes/api.php:27`, `throttle:assistant`) and the Sanad inbound API (`routes/api.php:11`, `throttle:sanad`, 120 per minute per token) already had limits; tests added so they cannot be removed silently. | Info | OK |
| A04-3 | `/api/assistant/ask` has no sign-in; the only guard is the rate limit by IP plus the edge login and the P-10 consent gate (HUMAN-TODO P-01). Off by default in production (`config/assistant.php:28`). | Medium | OPEN-U01 |
| A04-4 | The e-signature password re-entry has a per-user attempt limiter (`app/Actions/Decisions/VerifyElectronicSignatureAction.php`). It cannot be reached by a person until U-01. | Info | OK |
| A04-5 | Upload size: 10 MB default (`config/coa.php`), Caddy request limit 16 MB (`docker/prod/Caddyfile`). Consistent. | Info | OK |

## A05 Security misconfiguration

| ID | Finding | Severity | Status |
| --- | --- | --- | --- |
| A05-1 | The app sent no security headers of its own (only the Caddy edge did, and not in local runs or behind another proxy). New global middleware `app/Http/Middleware/SecurityHeaders.php` (registered at `bootstrap/app.php:46`, settings in `config/security.php`): `X-Content-Type-Options: nosniff`, `Referrer-Policy: strict-origin-when-cross-origin`, `X-Frame-Options: SAMEORIGIN`, `Permissions-Policy`, `Cross-Origin-Opener-Policy`, HSTS over HTTPS, and a Content-Security-Policy with `frame-ancestors 'self'`, `object-src 'none'`, `base-uri 'self'`, a per-request script nonce (the inline theme script and the Ziggy `@routes` script in `resources/views/app.blade.php` carry it, Vite tags get it from `Vite::useCspNonce()`), no `unsafe-inline` or `unsafe-eval` for scripts. Non-HTML responses (JSON, the streamed certificate PDF) get only `frame-ancestors`, because a full policy on a PDF breaks the browser viewer. While `vite` runs (the `hot` file, local and testing only) the dev server origin is allowed. `SECURITY_CSP_REPORT_ONLY=true` switches to report-only for a trial. | Medium | FIXED |
| A05-2 | `style-src` keeps `'unsafe-inline'` because Vue writes `style` attributes. This weakens the policy only for CSS injection, not script execution. | Low | ACCEPTED |
| A05-3 | The layout loads Google Fonts (`resources/views/app.blade.php`), so the CSP allows `fonts.googleapis.com` and `fonts.gstatic.com`, and every page view tells Google the visitor's IP. Self-hosting the fonts would remove both and make the offline Electron build work. Owner decision. | Low | OPEN-OWNER |
| A05-4 | `.env.example` has `APP_ENV=local`, `APP_DEBUG=true` (a dev file); `.env.production.example` has `APP_ENV=production`, `APP_DEBUG=false`, `SESSION_SECURE_COOKIE=true`, `ASSISTANT_ENABLED=false`. | Info | OK |
| A05-5 | The framework `/storage/{path}` route (see A01-4). | Medium | FIXED |

## A06 Vulnerable and outdated components

`composer audit` (run 2026-12-04, network reachable): **6 advisories in 4 packages**. Installed versions are from `composer.lock`.

| Package | Installed | Advisory | Affected | Relevance to this app (not tested) |
| --- | --- | --- | --- | --- |
| laravel/framework | v13.43.0 | CVE-2026-142610: numeric validation can exhaust resources via extreme exponent input | `>=13.0.0,<13.44.1` | The app validates many `numeric` fields: relevant. Fix: 13.44.1 or later |
| symfony/http-kernel | v7.4.23 | CVE-2026-133743: inline fragments let untrusted forwarded headers change the request | see `composer audit` | Fragments (ESI) are not used |
| symfony/mailer | v7.4.22 | CVE-2026-133751 (`require_tls` bypass by a man in the middle), CVE-2026-133755 (trusts injected replies) | `>=7.4.0,<7.4.24` | No code sends mail (no `Mail::` or notification use in `app/`) |
| symfony/routing | v7.4.23 | CVE-2026-133746 and CVE-2026-133754 (UrlGenerator host placeholders send generated URLs to another host) | `>=7.4.0,<7.4.24` for the second | No domain-based routing is used |

I did not change any dependency (needs an owner decision: `composer update laravel/framework 'symfony/*'`, then the full test run). `pnpm audit --prod`: **no known vulnerabilities**. `pnpm audit` (all, including dev): **12 (3 critical, 1 high, 8 moderate)**, all dev tooling that is not shipped: `tinypool` and `vitest` / `@vitest/mocker` (packages/engine tests), `cross-spawn` through `eslint`, `minimatch` and `glob` through the coverage tool. Fixes are version bumps of `vitest` (4.1.12 or later) and `eslint`. Status: OPEN-OWNER. CI has no audit step (A08-1).

## A07 Identification and authentication failures

| ID | Finding | Severity | Status |
| --- | --- | --- | --- |
| A07-1 | There are no accounts, no login, no password reset, no session management (U-01). The edge login is one shared credential. | High | OPEN-U01 |
| A07-2 | No 2FA and no device or session list (U-08). | Medium | OPEN-U01 / U-08 |
| A07-3 | Present and fine: passwords are hashed (`User::casts()` `hashed`), session cookie `http_only` true and `same_site` lax (`config/session.php:185,202`), 120 minute lifetime, CSRF on every browser route (tested). | Info | OK |

## A08 Software and data integrity failures

| ID | Finding | Severity | Status |
| --- | --- | --- | --- |
| A08-1 | `.github/workflows/ci.yml` runs lint, typecheck, tests, e2e and the migration preflight but no `composer audit` or `pnpm audit --prod`. Recommended step: both commands, failing on advisories. The file is being edited by the V-05 task, so I did not touch it. | Medium | OPEN-OTHER |
| A08-2 | Lock files are committed and CI installs with `--frozen-lockfile`. The Taif Kit is pinned by commit (HUMAN-TODO S-01). No `unserialize` in `app/`. Sanad writes use an idempotency key (`app/Http/Middleware/EnsureIdempotency.php`) and a no-floats guard. Audit tables are append-only. | Info | OK |
| A08-3 | CSRF: every state-changing route outside `api/sanad/v1/*` and `__mock/*` passes through the framework's request-forgery middleware (web group, or the assistant session group). Tested by a live 419 test and an architecture test. | Info | OK |

## A09 Security logging and monitoring failures

| ID | Finding | Severity | Status |
| --- | --- | --- | --- |
| A09-1 | The V-04 redaction processor (`app/Support/Logging/RedactSensitiveProcessor.php`) matched credential keys by word, but the HTTP header spelling `x-api-key` (the Anthropic header) did not contain `api_key`; `private_key` and `session` were not covered either. Added `api-key`, `private_key`, `session` to `monitoring.logging.sensitive_key_words` (`config/monitoring.php:53`). This is a V-04 file; the edit is a three-word change, flagged so V-04 keeps it. | Medium | FIXED |
| A09-2 | The redaction runs on the `stderr_json` channel only. The dev default (`LOG_STACK=single`, `LOG_LEVEL=debug` in `.env.example`) writes unredacted lines to `storage/logs`. `.env.production.example` sets `LOG_CHANNEL=stderr_json`, `LOG_LEVEL=info`. | Low | ACCEPTED |
| A09-3 | There is nothing to alert on for failed sign-ins until U-01. Monitoring of health, backup age and Sanad sync is V-04. | Info | OPEN-U01 |

## A10 Server-side request forgery

The app fetches only URLs that come from configuration (never from a request or a model answer): Sanad direct mode `SANAD_BASE_URL`, the model provider `ANTHROPIC_BASE_URL`, the error webhook `monitoring.error_reporting.webhook.url`.

| ID | Finding | Severity | Status |
| --- | --- | --- | --- |
| A10-1 | New `App\Support\Security\OutboundUrlGuard` (`app/Support/Security/OutboundUrlGuard.php`): http(s) only, plain http only for Sanad, no credentials inside the URL, host (or every address it resolves to) must not be loopback, private, link-local or reserved, and cloud metadata addresses are always refused. Sanad direct mode is a LAN address by design, so private ranges are allowed for that purpose only; loopback is allowed only in `local` and `testing` (the G-10 mock), and plain http to a loopback stub only there too (the e2e run's scripted model provider; the first version of the guard refused it and the P-08 e2e spec caught that). Wired into `SanadClient::pending()` (`app/Integrations/Sanad/SanadClient.php:261`) and `HttpMessagesClient::create()` (`app/Integrations/Anthropic/HttpMessagesClient.php:25`). Residual: DNS rebinding between the check and the request (the HTTP client resolves again); the deployment firewall is the second line. | Medium | FIXED |
| A10-2 | The error-report webhook (`app/Support/Monitoring/WebhookErrorReporter.php`, V-04, committed by V-04 in 3dbd743) calls an operator-set URL without the guard. One line fixes it: `app(OutboundUrlGuard::class)->assert((string) $url, 'error_webhook');` inside the `try`. Add `'error_webhook'` nowhere in `allow_private` (public https only). The architecture test lists this file as the one allowed exception and fails for any other outbound call without the guard. | Low | OPEN-OTHER |

## Tests added (all PHPUnit, in `apps/api/tests`)

| File | What it proves |
| --- | --- |
| `Feature/Security/SecurityHeadersTest.php` | Header set; CSP has frame-ancestors, no script `unsafe-inline`; nonce on every inline script and different per request; JSON gets frame-ancestors only; error pages covered; HSTS only over HTTPS; report-only mode; Vite dev origin only while `hot` exists |
| `Feature/Security/RateLimitTest.php` | 429 after the limit for uploads (HTML and JSON), pack image and EDA share it, assistant, Sanad inbound without a token |
| `Feature/Security/UploadValidationTest.php` | Script payloads named like a certificate refused by content; size limit; traversal client names stored under a generated name; `SafeFileName` cases |
| `Feature/Security/OutboundUrlGuardTest.php` | Metadata, loopback, private, link-local, resolved-to-private, schemes, credentials refused; Sanad LAN allowed; loopback only in local and testing; wired into both clients |
| `Feature/Security/CsrfProtectionTest.php` | 419 without or with a wrong token (environment switched to production because the framework skips the check under testing); Sanad API answers by bearer token |
| `Feature/Security/LogScrubbingTest.php` | Every credential spelling redacted, including `x-api-key` |
| `Feature/Architecture/SecurityArchitectureTest.php` | Fails if a model has `$guarded = []` or code unguards models or fills from `$request`; a fillable list carries a privilege column; a state-changing browser route lacks CSRF; an upload route lacks `throttle:uploads`; the assistant or Sanad routes lose their throttle; an outbound HTTP call lacks the guard; the private disk is served by a route; the security middleware is not global. I checked the first two by temporarily breaking a route and a model: both failed as intended. |
| `e2e/u06-security-headers.spec.ts` | Real browser: eight screens load under the CSP with no `securitypolicyviolation` event, the inline theme script and Ziggy run, theme switch works; screenshots in `orchestration/evidence/U-06/` |

## Owner decisions and follow-ups

1. **U-01** (blocker): sign-in, roles, and then `auth` plus `can:` on every state-changing route; tenant scoping (A01-1 to A01-3, A04-3, A07).
2. Dependency updates (A06): `composer update laravel/framework 'symfony/*'`, bump `vitest` and `eslint`; then rerun the suites.
3. Add `composer audit` and `pnpm audit --prod` to CI (A08-1), in the V-05 workflow.
4. Add the guard line to `WebhookErrorReporter` (A10-2) and drop its entry from `UNGUARDED_OUTBOUND` in the architecture test.
5. Self-host the fonts (A05-3) so the CSP can drop the two Google hosts.
6. After the CSP has run in a staging trial with `SECURITY_CSP_REPORT_ONLY=true`, keep it enforcing.
