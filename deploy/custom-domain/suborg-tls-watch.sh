#!/usr/bin/env bash
# =============================================================================
# suborg-tls-watch.sh
#
# Phase E (docs/superpowers/plans/2026-07-06-suborgs-phaseE-wildcard-tls.md
# §4.3): poller that turns "tenant enabled sub-orgs and has a live nested
# host" into "per-tenant wildcard cert + vhost live". Asks the app for the
# list of tenants awaiting a *.<tenant>.fewaoms.com wildcard, then runs
# provision-suborg-wildcard-tls.sh for each one. Fork of tls-watch.sh, same
# structure — designed to run from the `fewa` user's crontab every few
# minutes (e.g. */5, since DNS-01 propagation is slower than HTTP-01; see
# plan §4.3).
#
# Idempotent: provision-suborg-wildcard-tls.sh skips work that is already
# done (valid cert >30d, vhost unchanged), and a tenant drops off the pending
# list as soon as it has no more live nested hosts or the suborgs module is
# disabled — a successfully-provisioned tenant is simply re-verified (cheaply)
# on every run. A single global lock (separate from tls-watch.sh's) prevents
# overlapping runs of THIS poller; it does not need to coordinate with
# tls-watch.sh since the two pipelines operate on disjoint domain sets (see
# ListPendingTlsDomainsCommand's ->whereNull('sub_org_id') de-conflict).
#
# ROOT: this script itself needs no root, but the provisioner it calls uses
# the narrow sudoers rule (same drop-in as custom-domain) for /etc/nginx and
# `systemctl reload nginx`.
# =============================================================================
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PROVISION="${PROVISION:-$SCRIPT_DIR/provision-suborg-wildcard-tls.sh}"
DOCKER_APP="${DOCKER_APP:-fewaoms-app}"
LOCK_FILE="${LOCK_FILE:-/tmp/fewaoms-suborg-tls-watch.lock}"

log() { echo "[suborg-tls-watch] $(date '+%Y-%m-%dT%H:%M:%S%z') $*"; }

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

# --- Ask the app for pending suborg wildcard tenants --------------------------
# suborgs:list-pending-wildcard-tls emits a JSON array
# [{"tenant":"acme","wildcard":"*.acme.fewaoms.com"}].
#
# IMPORTANT: do NOT wrap `docker exec` in sudo. The `fewa` user is in the
# `docker` group, so `docker exec` works WITHOUT sudo (same reasoning as
# tls-watch.sh's read call). This command is READ-ONLY (no app-side
# "activate" step exists for sub-orgs — SubOrgObserver already writes
# ssl_status='active' at domain-row creation time, see
# provision-suborg-wildcard-tls.sh's header), so it needs no sudoers entry at
# all beyond what the existing custom-domain rule already grants for
# `docker exec`. Fail loudly instead of masking an error as "nothing to do".
set +e
pending_json="$(docker exec "$DOCKER_APP" php artisan suborgs:list-pending-wildcard-tls 2>/tmp/fewaoms-suborg-tls-watch.err)"
status=$?
set -e
if [[ "$status" -ne 0 ]]; then
    log "ERROR: 'docker exec $DOCKER_APP php artisan suborgs:list-pending-wildcard-tls' failed (exit $status): $(tr '\n' ' ' </tmp/fewaoms-suborg-tls-watch.err 2>/dev/null)"
    exit "$status"
fi

if [[ -z "$pending_json" || "$pending_json" == "[]" ]]; then
    log "no tenants pending sub-org wildcard TLS."
    exit 0
fi

# Extract just the tenant slugs. Prefer jq if available; fall back to grep so
# this works on a stock host.
if command -v jq >/dev/null 2>&1; then
    mapfile -t tenants < <(printf '%s' "$pending_json" | jq -r '.[].tenant')
else
    mapfile -t tenants < <(printf '%s' "$pending_json" \
        | grep -oE '"tenant":"[^"]+"' \
        | sed -E 's/^"tenant":"([^"]+)"$/\1/')
fi

rc=0
for tenant in "${tenants[@]}"; do
    [[ -z "$tenant" ]] && continue
    log "provisioning $tenant"
    # Don't let one bad tenant abort the whole batch.
    if "$PROVISION" "$tenant"; then
        log "provisioned $tenant"
    else
        log "FAILED to provision $tenant (will retry next run)"
        rc=1
    fi
done

exit "$rc"
