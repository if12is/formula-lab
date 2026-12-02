#!/bin/sh
# Shared entrypoint of the PHP images (api, worker, etl-cron, one-shot jobs).
# - refuses to start without the keys the service names in REQUIRE_ENV (a missing key is a deploy error, not something to discover later)
# - builds the config cache from the real environment into a tmpfs path (the image itself is read-only and holds no secrets)
# - never runs migrations: that is the one-shot `migrate` service
set -eu

cd /app/apps/api

missing=""
for name in ${REQUIRE_ENV:-}; do
    eval "value=\${$name:-}"
    if [ -z "$value" ]; then
        missing="$missing $name"
    fi
done
if [ -n "$missing" ]; then
    echo "fl-entrypoint: required environment variable(s) empty:$missing" >&2
    exit 64
fi

# Writable runtime directories live on the `storage` volume; create them in case the volume is brand new.
mkdir -p storage/app/private storage/app/public storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs

if [ "${FL_SKIP_CONFIG_CACHE:-0}" != "1" ]; then
    php artisan config:cache --no-interaction >/dev/null
fi

exec "$@"
