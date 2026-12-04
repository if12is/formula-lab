# Deployment runbook (V-01 / V-02)

For whoever operates the server. Everything here is one Docker host running `docker-compose.prod.yml`. Files: `docker/prod/Dockerfile` (one file, four targets), `docker/prod/Caddyfile`, `docker/prod/entrypoint.sh`, `docker/prod/php/*`, `docker-compose.prod.yml`, `.env.production.example`, `.dockerignore`.

## What runs

| Service | Image target | What | Exposed |
| --- | --- | --- | --- |
| `web` | `web` (Caddy) | HTTPS (automatic certificate from the domain), static files, FastCGI to `api` | 80, 443 (only service with published ports) |
| `api` | `api` (php-fpm) | the Laravel app; contains Node 22 + `packages/engine` + `packages/optimizer` (HiGHS WASM) because PHP shells out to Node for every calculation | internal only |
| `worker` | `worker` | `php artisan queue:work` (Redis). No job class exists yet, so it idles; it is there so the first queued feature works without a deploy change | none |
| `etl-cron` | `etl-cron` | `php artisan schedule:work`: `backup:run` (02:00), `backup:restore-test` (1st, 04:00), `idempotency:prune`, `assistant:expire-consents`; the ETL jobs of V-03 will be added to `routes/console.php` and run here | none |
| `migrate` | `api` | one-shot: `php artisan migrate --force`, exits. Everything else waits for it (`service_completed_successfully`). **Nothing else runs migrations**, whatever the number of replicas | none |
| `seed-reference` | `api` | one-shot, profile `init`, run by hand once on a new database (compliance rule set, tax regimes, lab protocols, product families) | none |
| `postgres` | `postgres:16.16-bookworm` | database; named volume `postgres` | **no port, internal network with no route out** |
| `redis` | `redis:7.4.12-alpine` | cache + queue, password required; named volume `redis` | **no port, internal network** |

Named volumes: `postgres`, `redis`, `storage` (Laravel `storage/`: uploads, logs, cache), `backups` (encrypted `.flbak` files), `caddy_data` (certificates; losing it only means re-issuing), `caddy_config`.

Hardening in place: non-root users (PHP images 10001, Caddy 10001, Redis `redis`, Postgres its own), read-only root filesystem (writes go to `/tmp` tmpfs and the volumes), `cap_drop: ALL` (Caddy gets `NET_BIND_SERVICE` only, Postgres the five it needs to switch user), `no-new-privileges`, exact version tags, the application tree is root-owned inside the image, no secret at build time, no `.env` in any image, container logs rotated (10 MB x 5). The config cache is built at container start from the real environment into `/tmp` (so the image holds no secrets and stays read-only).

## One-time setup (new server)

1. A Linux host with Docker Engine 24+ and the Compose plugin. Open ports 80 and 443 (443/udp for HTTP/3). Nothing else.
2. DNS: an `A`/`AAAA` record of the domain to this host **before the first start** (Caddy asks Let's Encrypt on boot; a wrong record only delays the certificate, it retries).
3. Get the code at the commit you deploy: `git clone ... && git checkout <commit>`.
4. `cp .env.production.example .env.production && chmod 600 .env.production`, then fill in:
   - `SITE_ADDRESS` (the domain, e.g. `formula.example.com`), `APP_URL` (`https://` + the same), `ACME_EMAIL`.
   - `APP_KEY`: `echo "base64:$(openssl rand -base64 32)"`.
   - `APP_MASTER_KEY`: `base64:` + 32 random bytes base64, the same format `php artisan crypto:generate-master-key` prints (`echo "base64:$(openssl rand -base64 32)"` is equivalent). **Copy it outside the server.** Without it the encrypted formula compositions can never be opened again.
   - `BACKUP_ENCRYPTION_KEY`: `php -r 'echo base64_encode(random_bytes(32));'` (or `openssl rand -base64 32`). **Copy it outside the server**, separate from the master key.
   - `DB_PASSWORD`, `REDIS_PASSWORD`: long random values (`openssl rand -hex 24`).
   - `BASIC_AUTH_USER` + `BASIC_AUTH_HASH`: the interim edge login (there are no user accounts yet, U-01). Hash: `docker run --rm caddy:2.11.9-alpine caddy hash-password` and paste the result **inside single quotes** (it contains `$`).
   - Leave `ASSISTANT_ENABLED=false` and `ANTHROPIC_API_KEY` empty until the owner has decided data retention with Anthropic (HUMAN-TODO P-10).
5. Build (see "Build" for private-repository tokens): `docker compose --env-file .env.production -f docker-compose.prod.yml build`.
6. Start: `docker compose --env-file .env.production -f docker-compose.prod.yml up -d`. Order is automatic: postgres + redis healthy, `migrate` runs and exits, then api/worker/etl-cron, then web.
7. First start of a new database only: `docker compose --env-file .env.production -f docker-compose.prod.yml --profile init run --rm seed-reference`.
8. Smoke test (replace the domain and credentials):
   - `curl -I https://DOMAIN/up` returns `200` without a login (the health routes `/up`, `/health/live`, `/health/ready` and the Sanad device API `/api/sanad/*` are the only paths outside the edge login). `curl https://DOMAIN/health/ready` returns `200` (monitoring: `monitoring-runbook.md`).
   - `curl -u USER:PASS -I https://DOMAIN/` returns `200` or a redirect to `/terms`.
   - `docker compose --env-file .env.production -f docker-compose.prod.yml ps`: every service `healthy` (`migrate` and `seed-reference` exited 0).
   - Run an engine-backed screen (open the dashboard or a cost report) to prove Node + engine are wired.
   - `docker compose ... exec etl-cron php artisan schedule:list` shows the scheduled commands (backup, restore test, idempotency prune, consent expiry, Sanad pull, `monitoring:self-check`); `docker compose ... exec etl-cron php artisan backup:run` then `... backup:verify` produces and checks a first backup.

Shorthand used below: `dc="docker compose --env-file .env.production -f docker-compose.prod.yml"`.

## Build

`$dc build` builds all four targets from the repository root. Two optional BuildKit secrets exist for the build only (never ARGs, never stored in a layer):

- `--secret id=github_token,env=GITHUB_TOKEN`: the lockfile fetches the UI kit from `github.com/if12is/taif-kit` (pinned commit), which is a private repository (HUMAN-TODO S-01), so the front-end build needs a read-only token for it. The Dockerfile rewrites the lockfile's `git@github.com:` address to HTTPS for that one command.
- `--secret id=composer_auth,src=composer-auth.json` with `{"github-oauth":{"github.com":"<token>"}}`: only if Composer hits GitHub's anonymous rate limit.

Using compose: `GITHUB_TOKEN=... $dc build --secret ...` is not supported by every Compose version; use `docker buildx bake` or `docker build -f docker/prod/Dockerfile --target <api|web|worker|etl-cron> -t <name> --secret ... .` per target, then `$dc up -d` (compose uses the images already tagged `${REGISTRY:-formula-lab}/<service>:${IMAGE_TAG}`).

To use a registry: set `REGISTRY` (e.g. `ghcr.io/ORG`) and `IMAGE_TAG` (the git commit), `docker push` the four images from the build machine, and on the server `$dc pull && $dc up -d` (no build tools needed there).

## Upgrade

1. `git fetch && git checkout <new commit>`; set `IMAGE_TAG` to it; check `.env.production.example` for new keys and add them.
2. **Take a backup first**: `$dc exec etl-cron php artisan backup:run` and `... backup:verify`.
3. `$dc build` (or `pull`), then `$dc up -d`. Compose recreates changed services; `migrate` runs once before api/worker/etl-cron restart.
4. Smoke test as above.

Migrations that are not backward compatible with the previous version should be released in two steps (add, deploy, switch, then remove), because for a few seconds the old `api` can still be serving while `migrate` runs. V-05 enforces this: see "CI/CD" below.

## CI/CD and safe migrations (V-05)

Two workflows in `.github/workflows/`:

- `ci.yml` (every push to `main`, every pull request, and called by the deploy): `js` (eslint + i18n check, typecheck, Vitest, the deploy-script test), `php` (migrate + PHPUnit on Postgres 16), `build` (Vite production build), `e2e` (Playwright), and on pull requests `migration-safety`: migrates a database to the **base** branch, then runs `deploy:preflight` over the migrations the PR adds. A destructive migration without a marker fails the PR.
- `deploy.yml` (manual "Run workflow" on a branch, or a `v*` tag): `verify` (the whole CI) -> `images` (docker build + push of `api`, `web`, `worker`, `etl-cron`, tagged with the commit sha) -> `deploy`, a job bound to the GitHub environment `production`. **The manual approval gate is that environment's "required reviewers"** (GitHub > Settings > Environments > production): the job waits until a reviewer approves. After approval it runs `scripts/deploy/remote-deploy.sh` on the server over SSH.

What `remote-deploy.sh` does, in this order (any failing step stops the deploy; nothing changes before step 3 passes):

1. `pull` the images of the commit, start postgres + redis (`up -d --wait`, needs Compose 2.1.1+).
2. `backup:run` then `backup:verify` of the current database.
3. `deploy:preflight --require-backup`: refuses when a pending migration is destructive without a marker, or when the newest successful backup is older than `DEPLOY_BACKUP_MAX_AGE_HOURS` (1).
4. `migrate:status --pending` and `migrate --pretend --force`: the SQL that is about to run, kept in the job log.
5. `up -d`: the one-shot `migrate` service migrates, then api/worker/etl-cron/web are recreated. The new tag is written to `.deploy/current-image-tag` (the previous to `.deploy/previous-image-tag`).
6. Smoke: `monitoring:self-check` inside the api container, plus `curl` of `HEALTH_URL` (`https://DOMAIN/health/ready`) when it is set.

**Destructive migrations.** `php artisan deploy:preflight` lists the pending migrations and scans each file's `up()` method (not `down()`, comments ignored) for: dropping a column, table, index or constraint, renaming, changing an existing column (`->change()`), and raw `DROP`/`TRUNCATE`/`DELETE FROM`/`ALTER TABLE ... DROP|RENAME`. A migration that has one is refused unless it carries a reviewed marker with a reason on the same line:

```php
// deploy:destructive-approved the column was unused since release 12; its data is exported to the archive
```

A marker without a reason is refused too, and an approved migration forces the fresh-backup check even without `--require-backup`. The usual way is still two releases: add (and stop using the old thing), then remove. On a brand-new database (nothing migrated yet) the scan is skipped: there is nothing to lose. It is a source scan, not a proof: a migration that builds its SQL from variables at runtime can hide an operation; the backup in step 2 and the pretend output in step 4 are the other nets. Run it by hand: `$dc run --rm --no-deps api php artisan deploy:preflight [--require-backup] [--json]`.

Repository variables and secrets the workflows read (none has a value in git; all are HUMAN-TODO V-05): variables `REGISTRY_HOST`, `REGISTRY`, `DEPLOY_PATH`, `DEPLOY_HEALTH_URL`, `DEPLOY_PUBLIC_URL`; secrets `REGISTRY_USERNAME`, `REGISTRY_TOKEN`, `TAIF_KIT_READ_TOKEN`, `DEPLOY_HOST`, `DEPLOY_USER`, `DEPLOY_SSH_KEY`, `DEPLOY_KNOWN_HOSTS`. The server needs a git checkout of the repository at `DEPLOY_PATH` with `.env.production` in it, and the SSH user must be able to run `docker`.

## Rollback

- Code only (no migration in the release): set `IMAGE_TAG` to the previous commit, `$dc up -d`. `remote-deploy.sh` does this by itself when its smoke test fails and the release had no pending migration.
- With a migration: the script does **not** roll back automatically and prints these notes. Restore is **not** `migrate:rollback`. Stop the stack, restore the pre-upgrade backup into a new database (`backup:restore --into=...`, see `backup-runbook.md`), switch databases, start the previous image tag.

## Backups and keys

Daily encrypted backup and the monthly trial restore are `etl-cron`'s job and are described in `backup-runbook.md` (same commands, run with `$dc exec etl-cron php artisan ...`). Files land in the `backups` volume. **A backup on the same machine does not survive losing the machine**: copy the volume off the server regularly (`docker run --rm -v formula-lab_backups:/b -v "$PWD":/out busybox tar czf /out/backups.tgz -C /b .` and move the archive elsewhere). Off-server copy is not automated yet (HUMAN-TODO).

Keys to keep outside the server: `APP_KEY`, `APP_MASTER_KEY`, `BACKUP_ENCRYPTION_KEY`, `DB_PASSWORD`. Restoring on a new host needs the first three exactly as they were.

## Everyday commands

- Logs: `$dc logs -f --tail=200 api web worker etl-cron`.
- Artisan: `$dc exec api php artisan ...` (or `run --rm api ...` for a one-off).
- Maintenance mode: `$dc exec api php artisan down` / `up` (the maintenance flag lives in the `storage` volume).
- Shell in a read-only container: `$dc exec api sh` (you cannot write outside `/tmp` and the volumes; that is intended).
- Disk: `docker system df`; the `postgres`, `storage` and `backups` volumes grow, the rest is stable.

## Troubleshooting

- `fl-entrypoint: required environment variable(s) empty: ...`: a key is missing from `.env.production`; the container refuses to start by design (the scheduler also needs `BACKUP_ENCRYPTION_KEY`).
- `web` unhealthy / no certificate: DNS not pointing here yet, port 80/443 closed, or Let's Encrypt rate limit; `$dc logs web`. Use `SITE_ADDRESS=:80` for a plain-HTTP trial behind another proxy.
- `migrate` exited non-zero: `$dc logs migrate`; fix and `$dc up -d` again (nothing else started because they wait for it).
- Engine errors (`engine.failed`) in the app: `$dc exec api node -v` (must be 22.x) and `$dc exec api php artisan tinker --execute '...'` through `EngineRunner`; the image build runs the same call, so this means a runtime problem (memory, timeout `ENGINE_TIMEOUT`).
- Changing `.env.production` needs `$dc up -d` (containers pick up env on recreate); the config cache is rebuilt on every container start.

## What this setup does not do (yet)

- No user accounts: the edge login (`BASIC_AUTH_*`) is a stopgap until U-01; remove the `basic_auth` block in `docker/prod/Caddyfile` then.
- Monitoring is probes, a health screen, structured logs and an optional error hook, not alerting: nothing pages anyone until an external uptime monitor is pointed at `/health/ready` (`monitoring-runbook.md`). The CI/CD workflows have not run against a real server yet. No off-server backup copy, no horizontal scaling (one host, one `api` container; `migrate` being a separate job is what makes more replicas safe later).
- The Electron desktop (V-06) and mobile apps are not part of this stack.
