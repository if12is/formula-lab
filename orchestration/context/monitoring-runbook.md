# Monitoring runbook (V-04)

For whoever operates the server. Uptime, logs and errors, with no vendor built in: everything below is config (`apps/api/config/monitoring.php`, `.env.production`).

## 1. Is it up? Probes and the health screen

| What | Where | Needs login | Shows |
| --- | --- | --- | --- |
| Liveness | `GET /health/live` | no (outside the edge login) | `{"status":"ok"}`. Touches nothing, so a slow database never restarts the container. |
| Readiness | `GET /health/ready` | no | `200` or `503`, statuses only: `{"status","ready","checks":{database,queue,storage,backup,sanad_sync}}`. No detail text, no timestamps, no counts. |
| Screen | `/system/health` (sidebar: النظام > صحة النظام) | edge login | the same checks with details, the newest self-check result and the two probe URLs |
| Laravel's own | `GET /up` | no | `200` when the framework boots (used by the compose healthcheck chain) |

The five checks:

| Check | Fails / warns when | Critical (503) |
| --- | --- | --- |
| database | `select 1` throws | yes |
| queue | the connection cannot be read (Redis down) = failing; any row in `failed_jobs` = warning; `sync`/`null` driver = "not configured" | yes (failing only) |
| storage | the `storage/framework` directory cannot be written and read back = failing; free space below `MONITORING_STORAGE_MIN_FREE_MB` (unset = not checked) = warning | yes (failing only) |
| backup | no successful `backup` row in `backup_runs`, newest one older than `MONITORING_BACKUP_MAX_AGE_HOURS` (36), or a failed attempt after the last success = warning | no |
| sanad_sync | not configured (no `SANAD_BASE_URL`/`SANAD_TOKEN`) = "not configured"; never pulled, last pull older than `MONITORING_SANAD_SYNC_MAX_AGE_MINUTES` (180), or last status `failed` = warning | no |

Overall status is the worst of them ("not configured" never lowers an OK). Which checks are critical is `monitoring.health.critical`.

**External uptime monitor** (any tool): point an HTTP check at `https://DOMAIN/health/ready` (alert on non-200) and, if you want process-level, `https://DOMAIN/health/live`. The domain is a HUMAN-TODO (V-02); nothing here names one.

## 2. The scheduled self-check

`php artisan monitoring:self-check` runs every `MONITORING_SELF_CHECK_EVERY_MINUTES` (5) in `etl-cron`. It runs the same report, writes one log line (`uptime.self_check`: info when all is well, warning when degraded, error when not ready), stores the newest result for `/system/health`, and hands a not-ready result to the error hook. Exit code 1 when not ready, so it can also be run by hand or by another scheduler: `$dc exec etl-cron php artisan monitoring:self-check` (`--json` prints the public report).

If `/system/health` says "the self-check has not run yet": the scheduler is not running (`$dc ps`, `$dc logs etl-cron`).

## 3. Logs

`LOG_CHANNEL=stderr_json` (set in `.env.production.example`): one JSON object per line on stderr, which `docker compose logs` and any log collector read; Docker rotates them (10 MB x 5). Caddy's access log is JSON on stdout.

Every line of a request carries `context.request_id`; the same id is returned in the `X-Request-Id` response header (a caller may send its own, 8-64 letters, digits, `.`, `-`, `_`). To follow one request: `$dc logs api web | grep <request id>`. Each request ends with `request.completed` (`method`, `route` name, `status`, `duration_ms`; never the query string, body or headers). The probes are not logged.

**What never reaches a log** (`RedactSensitiveProcessor`): any context key containing a word of `monitoring.logging.sensitive_key_words` (composition, percentage/pct, cost, price, amount, quantity, margin, lines, ingredients, password, secret, token, authorization, cookie, api_key, master_key, encryption_key, dsn, bearer ...) is written as `[redacted]`, at any depth; an exception is reduced to class, code and `file:line` (no message, no trace, because messages and trace arguments can carry values) unless `MONITORING_LOG_EXCEPTION_MESSAGES=true`. This is key-based: **do not put a value in the log message text itself** (`Log::info("cost is $x")` is not caught). Code that logs must use context keys.

## 4. Error reporting hook (off by default)

`ERROR_REPORTING_ENABLED=false`. Every exception Laravel reports goes through `App\Support\Monitoring\ErrorReporter`; with the hook off nothing leaves the server (the normal log line is still written). Turn on:

- `ERROR_REPORTING_ENABLED=true` and `ERROR_REPORTING_DRIVER=` one of
  - `log`: one `error.reported` line on `ERROR_REPORTING_LOG_CHANNEL` (default `stderr_json`);
  - `webhook`: a JSON `POST` to `ERROR_REPORTING_WEBHOOK_URL` (with `Authorization: Bearer ERROR_REPORTING_WEBHOOK_TOKEN` if set), 3 s timeout, failures swallowed.
- Payload: `fingerprint`, `exception` class, `code`, `file`, `line`, `request_id`, `route`, `environment`, `occurred_at`; `message` only with `ERROR_REPORTING_INCLUDE_MESSAGE=true`. Never the request body, headers, trace arguments or user data.
- The same class + file:line is sent at most once per `ERROR_REPORTING_THROTTLE_SECONDS` (60). Exceptions that are answers to the caller (validation, 404/HTTP exceptions, authentication/authorization, domain `BusinessRuleViolationException`) are not reported.
- A vendor (Sentry, Flare, ...) is a separate decision (HUMAN-TODO V-04): it would be one more `ErrorReporter` class and one `match` arm in `MonitoringServiceProvider`.

## 5. When something is red

| Screen says | Do |
| --- | --- |
| database failing | `$dc ps postgres`, `$dc logs postgres`; credentials in `.env.production`; disk full (`docker system df`) |
| queue failing | `$dc ps redis`, `REDIS_PASSWORD`; `failed_jobs` warning: `$dc exec api php artisan queue:failed`, retry with `queue:retry all` after fixing the cause |
| storage failing | the `storage` volume is full or read-only; `$dc exec api sh -c 'df -h /app/apps/api/storage'` |
| backup warning | `$dc exec etl-cron php artisan backup:run`; read `backup_runs` for the failure reason (`backup-runbook.md`) |
| sanad_sync warning | Sanad unreachable or token wrong: `$dc exec etl-cron php artisan sanad:sync-purchases` and read the message |
