#!/usr/bin/env bash
# =============================================================================
# tls-watch.sh
#
# Poller that turns "tenant verified a custom domain" into "cert + vhost live".
# Asks the app for the list of verified custom domains awaiting TLS, then runs
# provision-tls.sh for each one. Designed to run from the `fewa` user's crontab
# every few minutes (see docs/50-ops/custom-domains.md).
#
# Idempotent: provision-tls.sh skips work that is already done, and a domain
# drops off the pending list as soon as its ssl_status flips to 'active', so a
# successfully-provisioned domain is never touched again. A single global lock
# prevents overlapping runs (cert issuance can take longer than the poll
# interval).
#
# ROOT: this script itself needs no root, but the provision-tls.sh it calls uses
# the narrow sudoers rule for /etc/nginx, /etc/ssl and `systemctl reload nginx`.
# =============================================================================
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PROVISION="${PROVISION:-$SCRIPT_DIR/provision-tls.sh}"
DOCKER_APP="${DOCKER_APP:-fewaoms-app}"
LOCK_FILE="${LOCK_FILE:-/tmp/fewaoms-tls-watch.lock}"

SUDO=""
if [[ "$(id -u)" -ne 0 ]]; then
    SUDO="sudo"
fi

log() { echo "[tls-watch] $(date '+%Y-%m-%dT%H:%M:%S%z') $*"; }

# --- Single-instance lock (skip silently if a run is already in progress) ----
exec 9>"$LOCK_FILE"
if ! flock -n 9; then
    log "another run holds the lock; exiting."
    exit 0
fi

if [[ ! -x "$PROVISION" ]]; then
    echo "ERROR: provisioner not found/executable at $PROVISION" >&2
    exit 1
fi

# --- Ask the app for pending custom domains ----------------------------------
# domains:list-pending-tls emits a JSON array [{"domain":..,"tenant_id":..}].
#
# IMPORTANT: do NOT wrap `docker exec` in sudo. The `fewa` user is in the
# `docker` group, so `docker exec` works WITHOUT sudo. The narrow custom-domain
# sudoers rule only grants passwordless `docker exec ... domains:activate-tls` —
# NOT `list-pending-tls` — so a sudo'd read would demand a password under cron
# and fail. That failure used to be hidden by `2>/dev/null || true` and treated
# as an empty list ("no domains pending TLS"), silently disabling the poller for
# EVERY custom domain. Fail loudly instead of masking an error as "nothing to do".
set +e
pending_json="$(docker exec "$DOCKER_APP" php artisan domains:list-pending-tls 2>/tmp/fewaoms-tls-watch.err)"
status=$?
set -e
if [[ "$status" -ne 0 ]]; then
    log "ERROR: 'docker exec $DOCKER_APP php artisan domains:list-pending-tls' failed (exit $status): $(tr '\n' ' ' </tmp/fewaoms-tls-watch.err 2>/dev/null)"
    exit "$status"
fi

if [[ -z "$pending_json" || "$pending_json" == "[]" ]]; then
    log "no domains pending TLS."
    exit 0
fi

# Extract just the hostnames. Prefer jq if available; fall back to grep so this
# works on a stock host.
if command -v jq >/dev/null 2>&1; then
    mapfile -t domains < <(printf '%s' "$pending_json" | jq -r '.[].domain')
else
    mapfile -t domains < <(printf '%s' "$pending_json" \
        | grep -oE '"domain":"[^"]+"' \
        | sed -E 's/^"domain":"([^"]+)"$/\1/')
fi

rc=0
for domain in "${domains[@]}"; do
    [[ -z "$domain" ]] && continue
    log "provisioning $domain"
    # Don't let one bad domain abort the whole batch.
    if "$PROVISION" "$domain"; then
        log "provisioned $domain"
    else
        log "FAILED to provision $domain (will retry next run)"
        rc=1
    fi
done

exit "$rc"
