#!/usr/bin/env bash
# V-05: the deploy, run ON the server by the CD workflow (over SSH) or by hand. One Docker host, docker-compose.prod.yml.
#
#   IMAGE_TAG=<git sha> [REGISTRY=ghcr.io/ORG] [HEALTH_URL=https://DOMAIN/health/ready] scripts/deploy/remote-deploy.sh
#
# Order (every step stops the deploy on failure, and nothing changes before the preflight passes):
#   1. pull the images of IMAGE_TAG and start postgres + redis
#   2. backup:run + backup:verify (an encrypted backup of the CURRENT database)
#   3. deploy:preflight --require-backup: refuses destructive pending migrations without a marker, or a stale backup
#   4. migrate:status --pending and migrate --pretend: what is about to run, as a log you can read afterwards
#   5. up -d: the one-shot `migrate` service runs the migrations, then api / worker / etl-cron / web are recreated
#   6. smoke: monitoring:self-check inside the api container (+ curl of HEALTH_URL when set)
# If step 6 fails: with no migration in this release the previous image tag is started again by itself; with a migration it is NOT,
# because the old code may not fit the new schema. The rollback notes it prints say what to do (restore the backup, never migrate:rollback).
set -euo pipefail

DOCKER="${DOCKER:-docker}"
ENV_FILE="${ENV_FILE:-.env.production}"
COMPOSE_FILE="${COMPOSE_FILE:-docker-compose.prod.yml}"
STATE_DIR="${STATE_DIR:-.deploy}"
SMOKE_TRIES="${SMOKE_TRIES:-12}"
SMOKE_SLEEP="${SMOKE_SLEEP:-5}"

log() { printf '\n== %s\n' "$*"; }
die() { printf 'deploy: %s\n' "$*" >&2; exit 1; }

[ -n "${IMAGE_TAG:-}" ] || die "IMAGE_TAG is required (the git commit of the images to run)"
[ -f "$ENV_FILE" ] || die "$ENV_FILE not found in $(pwd) (see orchestration/context/deployment-runbook.md, one-time setup)"
[ -f "$COMPOSE_FILE" ] || die "$COMPOSE_FILE not found in $(pwd)"
export IMAGE_TAG

dc() { "$DOCKER" compose --env-file "$ENV_FILE" -f "$COMPOSE_FILE" "$@"; }
artisan() { local service="$1"; shift; dc run --rm --no-deps -T "$service" php artisan "$@"; }

mkdir -p "$STATE_DIR"
previous_tag=""
[ -f "$STATE_DIR/current-image-tag" ] && previous_tag="$(cat "$STATE_DIR/current-image-tag")"

rollback_notes() {
  cat >&2 <<NOTES

---- ROLLBACK NOTES ------------------------------------------------------------------------------
Release $IMAGE_TAG failed after the deploy started. Previous release: ${previous_tag:-unknown (first deploy)}.
* Code only (no migration in this release): IMAGE_TAG=<previous> $DOCKER compose --env-file $ENV_FILE -f $COMPOSE_FILE up -d
* With a migration: do NOT run migrate:rollback. Stop the stack, restore the backup taken at the start of this deploy into a NEW
  database (php artisan backup:restore --into=<new_db>, see orchestration/context/backup-runbook.md), switch databases, start the
  previous image tag. The backup file is the newest in the backups volume.
* Logs: $DOCKER compose --env-file $ENV_FILE -f $COMPOSE_FILE logs --tail=200 api migrate
--------------------------------------------------------------------------------------------------
NOTES
}

log "1/6 pull images ($IMAGE_TAG) and start postgres + redis"
dc pull api worker etl-cron web
dc up -d --wait postgres redis

log "2/6 backup of the current database"
artisan etl-cron backup:run
artisan etl-cron backup:verify

log "3/6 preflight (destructive migrations need a marker; the backup above must be fresh)"
preflight_json="$(artisan api deploy:preflight --require-backup --json)" || {
  printf '%s\n' "$preflight_json"
  die "preflight refused the deploy; nothing was changed (run it without --json for the reasons)"
}
printf '%s\n' "$preflight_json"
migrations_pending=1
case "$preflight_json" in *'"pending":[]'*) migrations_pending=0 ;; esac

log "4/6 pending migrations and the SQL they would run"
artisan api migrate:status --pending || true
artisan api migrate --pretend --force

log "5/6 start the new release (the one-shot migrate service runs first)"
if ! dc up -d --remove-orphans; then
  rollback_notes
  die "start failed"
fi
printf '%s\n' "$IMAGE_TAG" > "$STATE_DIR/current-image-tag"
[ -n "$previous_tag" ] && printf '%s\n' "$previous_tag" > "$STATE_DIR/previous-image-tag"

log "6/6 smoke test"
smoke() {
  dc exec -T api php artisan monitoring:self-check || return 1
  if [ -n "${HEALTH_URL:-}" ]; then
    local i
    for i in $(seq 1 "$SMOKE_TRIES"); do
      curl -fsS --max-time 10 "$HEALTH_URL" >/dev/null && return 0
      sleep "$SMOKE_SLEEP"
    done
    return 1
  fi
}

if smoke; then
  log "deploy of $IMAGE_TAG finished"
  exit 0
fi

rollback_notes
if [ "$migrations_pending" -eq 0 ] && [ -n "$previous_tag" ]; then
  log "no migration in this release: starting the previous image tag $previous_tag"
  IMAGE_TAG="$previous_tag" dc up -d --remove-orphans
  printf '%s\n' "$previous_tag" > "$STATE_DIR/current-image-tag"
  die "smoke test failed; rolled back to $previous_tag"
fi
die "smoke test failed; this release ran migrations or has no previous tag, so it was NOT rolled back automatically (see the notes above)"
