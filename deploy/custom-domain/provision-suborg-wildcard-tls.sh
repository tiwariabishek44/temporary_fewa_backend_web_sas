#!/usr/bin/env bash
# =============================================================================
# provision-suborg-wildcard-tls.sh <tenant-slug>
#
# Phase E (docs/superpowers/plans/2026-07-06-suborgs-phaseE-wildcard-tls.md
# §4.2): provisions the per-tenant SUB-ORG WILDCARD cert end-to-end on the VPS
# host, covering every nested sub-org host <suborg>.<tenant>.fewaoms.com under
# one tenant:
#   1. Issue a wildcard cert via acme.sh DNS-01 (Cloudflare), reusing the
#      ALREADY-CONFIGURED CF token/account (no new credentials).
#   2. Install the cert to /etc/ssl/fewaoms-suborgs/ with a reload hook.
#   3. Render the nginx vhost from the wildcard template and enable it.
#   4. Test + reload nginx.
#
# There is NO step 5 "flip ssl_status" call here (unlike provision-tls.sh's
# `domains:activate-tls`): SubOrgObserver::created() already writes each
# nested-host `domains` row with ssl_status='active' the instant the sub-org
# is created (see app/Observers/SubOrgObserver.php + plan §2/§4.2 step 5 note)
# — the app never tracks per-host TLS state for sub-orgs, only "does this
# tenant need a wildcard at all" (suborgs:list-pending-wildcard-tls). This
# script's job is purely "make the wildcard cert + vhost exist"; the poller
# (suborg-tls-watch.sh) re-running it is what makes the system self-healing.
#
# Idempotent: re-running skips cert re-issue when a valid cert already exists
# and is not near expiry, only installs + reloads nginx for the cert when it
# was actually (re)issued this run or the installed copy is stale/missing
# (review fix I-1 — the poller calls this every cycle forever, so an
# unconditional install+reload would mean hundreds of nginx reloads/day/tenant
# in steady state), and only reloads nginx for the vhost when it actually
# changed (rolling back the vhost file/symlink if `nginx -t` then rejects it).
# Mirrors deploy/custom-domain/provision-tls.sh's structure and safety
# guarantees verbatim, swapped for DNS-01 + per-tenant wildcard scope.
#
# -----------------------------------------------------------------------------
# ROOT REQUIREMENTS (see docs/50-ops/custom-domains.md "Phase E" section for
# the one-time setup, and plan §3.1):
#   The `fewa` user runs this but has NO general sudo. These specific actions
#   need root and are invoked via a NARROW passwordless sudoers rule (folded
#   into the SAME /etc/sudoers.d/fewaoms-custom-domain drop-in):
#     - writing under /etc/nginx/sites-available/suborg-*.conf
#     - symlinking into /etc/nginx/sites-enabled/suborg-*.conf
#     - `systemctl reload nginx` (already granted by the existing rule)
#   acme.sh itself runs as `fewa` (~fewa/.acme.sh); only the cert INSTALL
#   target's directory pre-exists as fewa-owned (see below), and the nginx
#   write + reload need root, which is why they are wrapped in $SUDO.
#
# Pre-reqs assumed present (set up ONCE by an operator, plan §3.1):
#   - /etc/ssl/fewaoms-suborgs exists, owned by fewa:fewa, mode 0750 (fewa
#     cannot create a new top-level dir under the root-owned /etc/ssl itself).
#   - acme.sh installed for the fewa user with a Cloudflare DNS-01 token
#     already saved (~fewa/.acme.sh/account.conf: SAVED_CF_Token /
#     SAVED_CF_Account_ID) — the SAME account that issues the live
#     *.fewaoms.com wildcard. dns_cf auto-reuses it; NO new credentials.
#   - The wildcard Cloudflare DNS A-record for *.fewaoms.com (any depth)
#     already resolves to this server — no DNS record needed per tenant.
#   - This runs as a user allowed to write /etc/nginx/sites-{available,enabled}
#     /suborg-*.conf and `sudo systemctl reload nginx` without a password.
# =============================================================================
set -euo pipefail

# --- Args --------------------------------------------------------------------
if [[ $# -ne 1 || -z "${1:-}" ]]; then
    echo "usage: $0 <tenant-slug>" >&2
    exit 2
fi
TENANT="$1"

# Strict single-label slug: no dots, no slashes. This value is interpolated
# into cert file paths, an acme.sh -d argument, and an nginx server_name — a
# dotted/slashed value here would either break path construction or (worse)
# let an attacker-controlled tenant slug escape the intended scope.
if ! [[ "$TENANT" =~ ^[a-z0-9]([a-z0-9-]*[a-z0-9])?$ ]]; then
    echo "ERROR: '$TENANT' is not a valid tenant slug." >&2
    exit 2
fi

# --- Config (override via env if your layout differs) ------------------------
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
TEMPLATE="${TEMPLATE:-$SCRIPT_DIR/nginx-suborg-wildcard.conf.tmpl}"
# Base domain suborg wildcards are issued under. The rendered nginx template
# (nginx-suborg-wildcard.conf.tmpl) hardcodes "fewaoms.com" to match the one
# production base domain (same precedent as the existing *.fewaoms.com cert) —
# if this is ever overridden to something other than "fewaoms.com", the
# template must be updated to match, or cert/vhost paths will disagree.
APP_DOMAIN="${APP_DOMAIN:-fewaoms.com}"
CERT_BASE="${CERT_BASE:-/etc/ssl/fewaoms-suborgs}"
NGINX_AVAILABLE="${NGINX_AVAILABLE:-/etc/nginx/sites-available}"
NGINX_ENABLED="${NGINX_ENABLED:-/etc/nginx/sites-enabled}"
ACME_SH="${ACME_SH:-$HOME/.acme.sh/acme.sh}"
# Optional: force a fixed sleep instead of acme.sh's automatic DNS propagation
# check, if a specific environment's Cloudflare propagation is ever observed
# to flake (plan §3.2 / §6). Empty by default = let acme.sh auto-detect.
DNSSLEEP="${DNSSLEEP:-}"
# Skip re-issue if the existing cert is valid for at least this many more days.
RENEW_WINDOW_DAYS="${RENEW_WINDOW_DAYS:-30}"

PARENT_HOST="${TENANT}.${APP_DOMAIN}"
WILDCARD_HOST="*.${TENANT}.${APP_DOMAIN}"
FULLCHAIN="$CERT_BASE/${PARENT_HOST}.pem"
PRIVKEY="$CERT_BASE/${PARENT_HOST}.key"
VHOST="$NGINX_AVAILABLE/suborg-${TENANT}.conf"
VHOST_LINK="$NGINX_ENABLED/suborg-${TENANT}.conf"

# Use sudo only when not already root. The sudoers rule (docs) scopes exactly
# the commands this needs.
SUDO=""
if [[ "$(id -u)" -ne 0 ]]; then
    SUDO="sudo"
fi

log() { echo "[provision-suborg-wildcard-tls][$TENANT] $*"; }

# --- 1. Issue wildcard cert via DNS-01 (idempotent) ---------------------------
# acme.sh runs as the current (fewa) user and talks to the Cloudflare API
# directly (dns_cf) — no webroot, no inbound HTTP challenge. Skip when a cert
# already exists and is not near expiry.
need_issue=1
if [[ -f "$FULLCHAIN" ]]; then
    if openssl x509 -checkend "$(( RENEW_WINDOW_DAYS * 86400 ))" -noout -in "$FULLCHAIN" >/dev/null 2>&1; then
        log "existing wildcard cert valid for >${RENEW_WINDOW_DAYS}d; skipping issue."
        need_issue=0
    else
        log "existing wildcard cert within ${RENEW_WINDOW_DAYS}d of expiry; re-issuing."
    fi
fi

if [[ "$need_issue" -eq 1 ]]; then
    log "issuing wildcard cert via acme.sh DNS-01 (dns_cf) for $PARENT_HOST + $WILDCARD_HOST"
    dnssleep_args=()
    if [[ -n "$DNSSLEEP" ]]; then
        dnssleep_args=(--dnssleep "$DNSSLEEP")
    fi
    # acme.sh exit codes: 0 = issued/renewed; 2 = RENEW_SKIP (a valid cert
    # already exists in acme's state, "Domains not changed"). BOTH mean the
    # cert is available to install, so treat 2 as success — otherwise `set -e`
    # aborts before the install step on any re-provision where acme already
    # holds a current cert (e.g. recovering from a partial earlier failure, or
    # if the installed /etc/ssl copy was lost while acme state persisted).
    issue_rc=0
    "$ACME_SH" --issue --dns dns_cf \
        -d "$PARENT_HOST" \
        -d "$WILDCARD_HOST" \
        --keylength ec-256 \
        "${dnssleep_args[@]}" || issue_rc=$?
    if [[ "$issue_rc" -ne 0 && "$issue_rc" -ne 2 ]]; then
        echo "ERROR: acme.sh --issue failed for $PARENT_HOST / $WILDCARD_HOST (exit $issue_rc)" >&2
        exit "$issue_rc"
    fi
    [[ "$issue_rc" -eq 2 ]] && log "acme.sh reports cert already current (skip); proceeding to install."
fi

# --- 2. Install cert + reload hook, but ONLY when it actually changed --------
# (writes /etc/ssl/fewaoms-suborgs, root only for the nginx reload)
#
# Review fix I-1: acme.sh's --install-cert unconditionally copies the cert
# files AND invokes --reloadcmd (nginx reload) every time it is called,
# regardless of whether the installed bytes actually changed. The poller
# (suborg-tls-watch.sh) re-invokes this script for every ALREADY-provisioned
# tenant on EVERY cycle forever (ListPendingWildcardTlsCommand never drops a
# provisioned tenant off the pending list) — so installing unconditionally
# means ~288 nginx reloads/day/tenant in steady state, once a tenant's
# wildcard is fully set up. Mirror the vhost diff-guard idiom in step 3 below:
# only install + reload when the cert was actually (re)issued this run, or the
# currently-installed $FULLCHAIN/$PRIVKEY are missing/stale relative to
# acme's own store.
#
# NO sudo on the install: $CERT_BASE (/etc/ssl/fewaoms-suborgs) is pre-created
# fewa:fewa 0750 by the one-time root setup (plan §3.1a), so acme.sh
# --install-cert (also running as fewa) writes fullchain/key here directly.
# Only the nginx reload in --reloadcmd genuinely needs root (NOPASSWD sudoers).
if [[ "$need_issue" -eq 0 ]]; then
    log "cert not (re)issued this run; skipping install + reload."
else
    install_tmp="$(mktemp -d)"

    # Dry-install to a scratch dir first (deliberately WITHOUT --reloadcmd —
    # never reload nginx off a file nginx isn't even using yet) so we can diff
    # against what is currently installed before touching the real cert path.
    "$ACME_SH" --install-cert -d "$PARENT_HOST" --ecc \
        --fullchain-file "$install_tmp/fullchain.pem" \
        --key-file "$install_tmp/privkey.pem"

    cert_changed=1
    if [[ -f "$FULLCHAIN" && -f "$PRIVKEY" ]] \
        && cmp -s "$install_tmp/fullchain.pem" "$FULLCHAIN" \
        && cmp -s "$install_tmp/privkey.pem" "$PRIVKEY"; then
        log "installed cert already matches acme's current store; skipping install + reload."
        cert_changed=0
    fi

    if [[ "$cert_changed" -eq 1 ]]; then
        log "installing wildcard cert to $CERT_BASE (changed or not yet installed)"
        "$ACME_SH" --install-cert -d "$PARENT_HOST" --ecc \
            --fullchain-file "$FULLCHAIN" \
            --key-file "$PRIVKEY" \
            --reloadcmd "$SUDO systemctl reload nginx"
    fi

    rm -rf "$install_tmp"
fi

# --- 3. Render + enable nginx vhost (ROOT: writes /etc/nginx) -----------------
if [[ ! -f "$TEMPLATE" ]]; then
    echo "ERROR: template not found at $TEMPLATE" >&2
    exit 1
fi

rendered="$(sed "s/__TENANT__/$TENANT/g" "$TEMPLATE")"
vhost_changed=1
vhost_was_new=0
vhost_prev_backup=""
if [[ -f "$VHOST" ]] && diff -q <(printf '%s\n' "$rendered") "$VHOST" >/dev/null 2>&1; then
    log "vhost already up to date."
    vhost_changed=0
else
    if [[ -f "$VHOST" ]]; then
        # Keep the prior working config so a bad render can be rolled back if
        # `nginx -t` rejects the new one below.
        vhost_prev_backup="$(mktemp)"
        $SUDO cat "$VHOST" > "$vhost_prev_backup"
    else
        vhost_was_new=1
    fi
    log "writing vhost $VHOST (root)"
    printf '%s\n' "$rendered" | $SUDO tee "$VHOST" >/dev/null
fi

symlink_was_new=0
if [[ ! -L "$VHOST_LINK" ]]; then
    log "enabling vhost symlink (root)"
    $SUDO ln -sfn "$VHOST" "$VHOST_LINK"
    vhost_changed=1
    symlink_was_new=1
fi

# --- 4. Test + reload nginx (ROOT) -------------------------------------------
# Minor review fix: the vhost file + sites-enabled symlink are written BEFORE
# `nginx -t` runs, so a bad render (or a tenant slug that somehow slips past
# the regex check above) would otherwise leave a broken symlink — or a broken
# vhost body reachable via a pre-existing symlink — in sites-enabled/
# permanently, poisoning every subsequent `nginx reload`/`nginx -t` box-wide,
# for every tenant, not just this one. Roll back whatever this run added.
if [[ "$vhost_changed" -eq 1 ]]; then
    log "nginx -t (root)"
    if ! $SUDO nginx -t; then
        echo "ERROR: nginx -t failed after writing $VHOST; rolling back." >&2
        if [[ "$symlink_was_new" -eq 1 ]]; then
            log "removing just-created (broken) symlink $VHOST_LINK"
            $SUDO rm -f "$VHOST_LINK"
        fi
        if [[ "$vhost_was_new" -eq 1 ]]; then
            log "removing just-created (broken) vhost $VHOST"
            $SUDO rm -f "$VHOST"
        elif [[ -n "$vhost_prev_backup" ]]; then
            log "restoring previous working vhost $VHOST"
            $SUDO cp "$vhost_prev_backup" "$VHOST"
            rm -f "$vhost_prev_backup"
        fi
        exit 1
    fi
    [[ -n "$vhost_prev_backup" ]] && rm -f "$vhost_prev_backup"
    log "reloading nginx (root)"
    $SUDO systemctl reload nginx
fi

log "done. $WILDCARD_HOST is covered by $FULLCHAIN"
