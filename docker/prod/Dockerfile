# syntax=docker/dockerfile:1.7
#
# V-01: production images of Formula Lab. One file, one shared build, four runtime targets:
#   api       php-fpm serving the Laravel app (never exposed; only the web target talks to it)
#   web       Caddy: automatic HTTPS, static assets, FastCGI to api
#   worker    php artisan queue:work
#   etl-cron  php artisan schedule:work (backup:run, backup:restore-test, idempotency:prune, and the ETL jobs of V-03 later)
#
# Build from the repository root:  docker build -f docker/prod/Dockerfile --target api -t formula-lab/api .
# Nothing secret is read or written at build time: every key arrives as an environment variable when a container starts.

ARG PHP_VERSION=8.3.37
ARG NODE_VERSION=22.23.5
ARG COMPOSER_VERSION=2.8
ARG CADDY_VERSION=2.11.9
ARG PNPM_VERSION=10.28.0
ARG POSTGRES_CLIENT_MAJOR=16

# ---------------------------------------------------------------------------------------------------------------------
# Node binary donor. The PHP app shells out to `node` (22.7+, TypeScript without a build step) for every engine script.
# ---------------------------------------------------------------------------------------------------------------------
FROM node:${NODE_VERSION}-bookworm-slim AS node-bin

# ---------------------------------------------------------------------------------------------------------------------
# JS dependencies for the Vite build (whole workspace, dev dependencies included).
# ---------------------------------------------------------------------------------------------------------------------
# The full (non-slim) image on purpose: it ships git, and taif-kit is a git dependency (github:if12is/taif-kit, pinned to a commit
# in pnpm-lock.yaml). This stage is thrown away; none of it reaches a runtime image.
FROM node:${NODE_VERSION}-bookworm AS js-build
ARG PNPM_VERSION
ENV CI=true
RUN npm install --global --no-fund --no-audit pnpm@${PNPM_VERSION}
WORKDIR /app
COPY package.json pnpm-lock.yaml pnpm-workspace.yaml ./
COPY packages/engine/package.json packages/engine/package.json
COPY packages/optimizer/package.json packages/optimizer/package.json
COPY apps/api/package.json apps/api/package.json
COPY apps/desktop/package.json apps/desktop/package.json
COPY apps/mobile/package.json apps/mobile/package.json
# The lockfile names taif-kit by its SSH address (git@github.com:if12is/taif-kit.git). A build has no SSH key, so that address is
# rewritten to HTTPS for this one command, with the token from an optional build secret (never an ARG, never written to a layer):
#   docker build --secret id=github_token,env=GITHUB_TOKEN ...        (omit it when the repository is readable without a login)
RUN --mount=type=cache,target=/root/.local/share/pnpm/store --mount=type=secret,id=github_token,required=false \
    set -eu; \
    export GIT_CONFIG_GLOBAL=/tmp/fl-gitconfig; : > "$GIT_CONFIG_GLOBAL"; \
    token="$(cat /run/secrets/github_token 2>/dev/null || true)"; \
    if [ -n "$token" ]; then git config --global url."https://x-access-token:${token}@github.com/".insteadOf "git@github.com:"; \
    else git config --global url."https://github.com/".insteadOf "git@github.com:"; fi; \
    pnpm install --frozen-lockfile; \
    rm -f "$GIT_CONFIG_GLOBAL"
COPY tsconfig.base.json ./
COPY packages/engine packages/engine
COPY apps/api apps/api
RUN pnpm --filter @fl/api build

# ---------------------------------------------------------------------------------------------------------------------
# JS dependencies the engine and optimizer scripts need at run time: production only, no Vite, no Playwright.
# ---------------------------------------------------------------------------------------------------------------------
FROM node:${NODE_VERSION}-bookworm-slim AS js-runtime
ARG PNPM_VERSION
ENV CI=true
RUN npm install --global --no-fund --no-audit pnpm@${PNPM_VERSION}
WORKDIR /app
COPY package.json pnpm-lock.yaml pnpm-workspace.yaml ./
COPY packages/engine/package.json packages/engine/package.json
COPY packages/optimizer/package.json packages/optimizer/package.json
COPY apps/api/package.json apps/api/package.json
COPY apps/desktop/package.json apps/desktop/package.json
COPY apps/mobile/package.json apps/mobile/package.json
RUN --mount=type=cache,target=/root/.local/share/pnpm/store \
    pnpm install --frozen-lockfile --prod --filter @fl/optimizer... --filter @fl/engine...

# ---------------------------------------------------------------------------------------------------------------------
# PHP dependencies (no dev packages, optimized autoloader). Scripts are skipped here and run in app-build once the code is there.
# ---------------------------------------------------------------------------------------------------------------------
FROM composer:${COMPOSER_VERSION} AS php-vendor
WORKDIR /app/apps/api
COPY apps/api/composer.json apps/api/composer.lock ./
# Optional build secret for GitHub's API rate limit (anonymous: 60 requests/hour, this lock file has ~80 packages):
#   echo '{"github-oauth":{"github.com":"<token>"}}' > composer-auth.json
#   docker build --secret id=composer_auth,src=composer-auth.json ...
RUN --mount=type=cache,target=/tmp/composer-cache --mount=type=secret,id=composer_auth,required=false \
    if [ -s /run/secrets/composer_auth ]; then COMPOSER_AUTH="$(cat /run/secrets/composer_auth)"; export COMPOSER_AUTH; fi; \
    COMPOSER_CACHE_DIR=/tmp/composer-cache composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction

# ---------------------------------------------------------------------------------------------------------------------
# PHP runtime shared by api, worker and etl-cron: extensions, Node, pg_dump/pg_restore (backup commands), pdftotext (COA reader).
# ---------------------------------------------------------------------------------------------------------------------
FROM php:${PHP_VERSION}-fpm-bookworm AS php-base
ARG POSTGRES_CLIENT_MAJOR
SHELL ["/bin/bash", "-o", "pipefail", "-c"]
# sodium (backup + crypto) and mbstring are compiled into the official image; the rest is built here, build tools purged after.
# apt versions follow the pinned Debian/PGDG release; $PHPIZE_DEPS is a list that must be word-split.
# hadolint ignore=DL3008,SC2086
RUN set -eux; \
    apt-get update; \
    apt-get install -y --no-install-recommends ca-certificates curl gnupg; \
    curl -fsSL https://www.postgresql.org/media/keys/ACCC4CF8.asc | gpg --dearmor -o /usr/share/keyrings/pgdg.gpg; \
    echo "deb [signed-by=/usr/share/keyrings/pgdg.gpg] https://apt.postgresql.org/pub/repos/apt bookworm-pgdg main" > /etc/apt/sources.list.d/pgdg.list; \
    apt-get update; \
    apt-get install -y --no-install-recommends \
        postgresql-client-${POSTGRES_CLIENT_MAJOR} libpq5 poppler-utils libfcgi-bin libzip4 libicu72; \
    apt-get install -y --no-install-recommends $PHPIZE_DEPS libpq-dev libzip-dev libicu-dev; \
    docker-php-ext-install -j"$(nproc)" pdo_pgsql pgsql zip pcntl intl opcache; \
    pecl install redis-6.1.0; \
    docker-php-ext-enable redis; \
    apt-get purge -y --auto-remove $PHPIZE_DEPS libpq-dev libzip-dev libicu-dev gnupg; \
    rm -rf /var/lib/apt/lists/* /tmp/pear /usr/local/lib/php/doc /usr/local/php/man
SHELL ["/bin/sh", "-c"]
COPY --from=node-bin /usr/local/bin/node /usr/local/bin/node
COPY docker/prod/php/php.ini /usr/local/etc/php/conf.d/zz-formula-lab.ini
COPY docker/prod/php/php-fpm.conf /usr/local/etc/php-fpm.d/zz-formula-lab.conf
# fpm's stock docker.conf logs to files the non-root user cannot open; the replacement logs to stderr only.
RUN rm -f /usr/local/etc/php-fpm.d/docker.conf /usr/local/etc/php-fpm.d/www.conf /usr/local/etc/php-fpm.d/zz-docker.conf \
    && groupadd --system --gid 10001 formulalab \
    && useradd --system --uid 10001 --gid 10001 --home-dir /tmp --shell /usr/sbin/nologin formulalab
ENV HOME=/tmp \
    APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr \
    APP_CONFIG_CACHE=/tmp/laravel-config.php
WORKDIR /app/apps/api

# ---------------------------------------------------------------------------------------------------------------------
# The application: code + vendor + built assets + engine/optimizer packages. Root-owned, so a compromised process cannot edit it.
# ---------------------------------------------------------------------------------------------------------------------
FROM php-base AS app-build
COPY --from=php-vendor /usr/bin/composer /usr/local/bin/composer
COPY --from=php-vendor /app/apps/api/vendor /app/apps/api/vendor
COPY apps/api /app/apps/api
COPY packages/engine /app/packages/engine
COPY packages/optimizer /app/packages/optimizer
COPY --from=js-runtime /app/node_modules /app/node_modules
COPY --from=js-runtime /app/packages/engine/node_modules /app/packages/engine/node_modules
COPY --from=js-runtime /app/packages/optimizer/node_modules /app/packages/optimizer/node_modules
COPY --from=js-build /app/apps/api/public/build /app/apps/api/public/build
# The dummy key below exists only for these commands (Laravel boots to cache routes); it is not stored in the image.
RUN set -eux; \
    export APP_KEY=base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA= APP_ENV=production; \
    composer dump-autoload --no-dev --optimize --classmap-authoritative --no-interaction; \
    php artisan package:discover --ansi; \
    php artisan route:cache; \
    php artisan event:cache; \
    rm -f /usr/local/bin/composer; \
    mkdir -p storage/app/private storage/app/public storage/app/backups storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs; \
    chown -R 10001:10001 storage; \
    chown -R root:root bootstrap/cache; chmod -R a+rX bootstrap/cache
# Smoke test through the app's own EngineRunner (Node + resolver hook + engine + optimizer + HiGHS WASM): a missing piece fails the
# build, not the first request. The optimizer answers an empty problem with ok:false, so only a crash or an unreadable answer fails.
# The single quotes keep $r from being expanded by the shell: it is PHP.
# hadolint ignore=SC2016
RUN APP_KEY=base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA= APP_ENV=production \
    php artisan tinker --execute='$r = app(App\Support\Engine\EngineRunner::class)->run("optimize-tier", ["profile" => [], "materials" => []]); echo "engine runner ok: ".json_encode(array_keys($r)).PHP_EOL;'

FROM php-base AS runtime-base
COPY --from=app-build /app /app
COPY docker/prod/entrypoint.sh /usr/local/bin/fl-entrypoint
RUN chmod 0755 /usr/local/bin/fl-entrypoint
USER 10001:10001
ENTRYPOINT ["fl-entrypoint"]

# ---------------------------------------------------------------------------------------------------------------------
FROM runtime-base AS api
EXPOSE 9000
# FastCGI ping answered by php-fpm itself (ping.path in php-fpm.conf): proves the pool accepts connections without booting Laravel.
# The application-level check is GET /up through the web container (runbook, smoke test).
HEALTHCHECK --interval=30s --timeout=10s --start-period=20s --retries=3 \
    CMD SCRIPT_NAME=/fpm-ping SCRIPT_FILENAME=/fpm-ping REQUEST_METHOD=GET cgi-fcgi -bind -connect 127.0.0.1:9000 | grep -q pong
CMD ["php-fpm", "--nodaemonize"]

# ---------------------------------------------------------------------------------------------------------------------
FROM runtime-base AS worker
HEALTHCHECK --interval=60s --timeout=5s --start-period=20s --retries=3 \
    CMD grep -qa 'queue:work' /proc/1/cmdline
CMD ["php", "artisan", "queue:work", "--sleep=3", "--tries=3", "--max-time=3600", "--max-jobs=1000"]

# ---------------------------------------------------------------------------------------------------------------------
FROM runtime-base AS etl-cron
HEALTHCHECK --interval=60s --timeout=5s --start-period=20s --retries=3 \
    CMD grep -qa 'schedule:work' /proc/1/cmdline
CMD ["php", "artisan", "schedule:work"]

# ---------------------------------------------------------------------------------------------------------------------
# Edge: Caddy with automatic HTTPS. It holds the static files (public/) and forwards PHP to api over FastCGI.
# ---------------------------------------------------------------------------------------------------------------------
FROM caddy:${CADDY_VERSION}-alpine AS web
COPY docker/prod/Caddyfile /etc/caddy/Caddyfile
COPY --from=app-build /app/apps/api/public /app/apps/api/public
# /data holds certificates and ACME account keys: it must be a volume and writable by the non-root user.
RUN mkdir -p /data /config && chown 10001:10001 /data /config
ENV XDG_DATA_HOME=/data XDG_CONFIG_HOME=/config
USER 10001:10001
EXPOSE 80 443
HEALTHCHECK --interval=30s --timeout=5s --start-period=10s --retries=3 \
    CMD wget -q -O /dev/null http://127.0.0.1:8081/healthz || exit 1
CMD ["caddy", "run", "--config", "/etc/caddy/Caddyfile", "--adapter", "caddyfile"]
