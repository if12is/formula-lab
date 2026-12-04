#!/usr/bin/env bash
# Runs remote-deploy.sh against a stub `docker` and checks the order of the steps and the failure behaviour. No Docker needed.
set -uo pipefail

here="$(cd "$(dirname "$0")" && pwd)"
work="$(mktemp -d)"
trap 'rm -rf "$work"' EXIT
fails=0

cat > "$work/docker" <<'STUB'
#!/usr/bin/env bash
# Logs "<IMAGE_TAG> <args>" and fails when STUB_FAIL_ON is a substring of the args. deploy:preflight prints STUB_PREFLIGHT.
args="$*"
echo "${IMAGE_TAG:-} $args" >> "$STUB_LOG"
case "$args" in *deploy:preflight*) echo "${STUB_PREFLIGHT:-{\"passed\":true,\"pending\":[]\}}" ;; esac
if [ -n "${STUB_FAIL_ON:-}" ] && [[ "$args" == *"$STUB_FAIL_ON"* ]]; then
  exit 1
fi
exit 0
STUB
chmod +x "$work/docker"

run() { # name, env assignments...
  local name="$1"; shift
  rm -rf "$work/case"; mkdir -p "$work/case"
  : > "$work/case/.env.production"; : > "$work/case/docker-compose.prod.yml"
  : > "$work/log"
  ( cd "$work/case" && env DOCKER="$work/docker" STUB_LOG="$work/log" IMAGE_TAG=new123 "$@" bash "$here/remote-deploy.sh" > "$work/out" 2>&1 )
  echo $? > "$work/code"
}
code() { cat "$work/code"; }
check() { if eval "$2"; then echo "ok   - $1"; else echo "FAIL - $1"; fails=$((fails + 1)); fi; }
line_no() { grep -n -- "$1" "$work/log" | head -1 | cut -d: -f1; }

# 1. happy path, nothing pending: order of the steps
run happy
check "happy: exits 0" '[ "$(code)" = 0 ]'
order_ok=1
prev=0
for step in "pull" "up -d --wait postgres redis" "backup:run" "backup:verify" "deploy:preflight --require-backup --json" "migrate:status --pending" "migrate --pretend --force" "up -d --remove-orphans" "monitoring:self-check"; do
  n="$(line_no "$step")"
  if [ -z "$n" ] || [ "$n" -le "$prev" ]; then order_ok=0; echo "     step out of order or missing: $step"; fi
  prev="${n:-$prev}"
done
check "happy: steps run in the documented order" '[ "$order_ok" = 1 ]'
check "happy: current tag recorded" '[ "$(cat "$work/case/.deploy/current-image-tag")" = new123 ]'

# 2. preflight refuses: nothing started, nothing migrated
run refused STUB_FAIL_ON="deploy:preflight"
check "refused: exits non-zero" '[ "$(code)" != 0 ]'
check "refused: never ran migrate" '! grep -q "migrate --pretend" "$work/log"'
check "refused: never started the stack" '! grep -q "up -d --remove-orphans" "$work/log"'
check "refused: message says nothing changed" 'grep -q "nothing was changed" "$work/out"'

# 3. backup fails: stops before preflight
run backupfail STUB_FAIL_ON="backup:run"
check "backup failure: exits non-zero" '[ "$(code)" != 0 ]'
check "backup failure: no preflight" '! grep -q "deploy:preflight" "$work/log"'

# 4. smoke fails, no migration pending, previous tag known: automatic code rollback
run_with_previous() { # name, env...
  local name="$1"; shift
  rm -rf "$work/case"; mkdir -p "$work/case/.deploy"
  : > "$work/case/.env.production"; : > "$work/case/docker-compose.prod.yml"; echo old999 > "$work/case/.deploy/current-image-tag"
  : > "$work/log"
  ( cd "$work/case" && env DOCKER="$work/docker" STUB_LOG="$work/log" IMAGE_TAG=new123 "$@" bash "$here/remote-deploy.sh" > "$work/out" 2>&1 )
  echo $? > "$work/code"
}
run_with_previous rollback STUB_FAIL_ON="monitoring:self-check"
check "auto rollback: exits non-zero" '[ "$(code)" != 0 ]'
check "auto rollback: previous tag started again" 'grep -q "^old999 compose .*up -d --remove-orphans" "$work/log"'
check "auto rollback: current tag back to previous" '[ "$(cat "$work/case/.deploy/current-image-tag")" = old999 ]'

# 5. smoke fails but a migration ran: no automatic rollback, notes printed
run_with_previous migrated STUB_FAIL_ON="monitoring:self-check" STUB_PREFLIGHT='{"passed":true,"pending":["2026_01_01_000000_x"]}'
check "with migration: exits non-zero" '[ "$(code)" != 0 ]'
check "with migration: previous tag NOT started" '! grep -q "^old999 compose .*up -d" "$work/log"'
check "with migration: notes forbid migrate:rollback" 'grep -q "do NOT run migrate:rollback" "$work/out"'

# 6. missing IMAGE_TAG
rm -rf "$work/case"; mkdir -p "$work/case"; : > "$work/case/.env.production"; : > "$work/case/docker-compose.prod.yml"
( cd "$work/case" && env -u IMAGE_TAG DOCKER="$work/docker" STUB_LOG="$work/log" bash "$here/remote-deploy.sh" > "$work/out" 2>&1 ); echo $? > "$work/code"
check "no IMAGE_TAG: refused" '[ "$(code)" != 0 ] && grep -q "IMAGE_TAG is required" "$work/out"'

echo
if [ "$fails" -gt 0 ]; then echo "$fails check(s) failed"; exit 1; fi
echo "all checks passed"
