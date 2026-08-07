#!/usr/bin/env bash
# =============================================================================
# provision-tls.sh <domain>
#
# Provisions TLS for ONE tenant custom domain end-to-end on the VPS host:
#   1. Issue a Let's Encrypt cert via acme.sh HTTP-01 webroot challenge.
#   2. Install the cert to /etc/ssl/custom-domains/<domain>/ with a reload hook.
#   3. Render the nginx vhost from the template and enable it.
#   4. Test + reload nginx.
#   5. Flip the app's ssl_status to 'active' (domains:activate-tls), which makes
#      the domain canonical-eligible.
#
# Idempotent: re-running skips cert re-issue when a valid cert already exists and
# is not near expiry, and only reloads nginx when the vhost actually changed.
#
# -----------------------------------------------------------------------------
# ROOT REQUIREMENTS (see docs/50-ops/custom-domains.md for the one-time setup):
#   The `fewa` user runs this but has NO general sudo. These specific actions
#   need root and are invoked via a NARROW passwordless sudoers rule:
#     - writing under /etc/nginx and /etc/ssl/custom-domains
#     - `systemctl reload nginx`
#   acme.sh itself runs as `fewa` (~fewa/.acme.sh); only the cert INSTALL target
#   (/etc/ssl) and nginx reload need root, which is why --install-cert and the
#   file writes below are wrapped in $SUDO.
#
# Pre-reqs assumed present (set up once by an operator):
#   - acme.sh installed for the fewa user, default CA = Let's Encrypt/ZeroSSL.
#   - A default :80 server block serving /.well-known/acme-challenge from
#     /var/www/html for ANY host (so HTTP-01 works before this vhost exists).
#   - The client has pointed an A record at this server's IP.
#   - This runs as a user allowed to `sudo systemctl reload nginx` + write
#     /etc/nginx + /etc/ssl/custom-domains without a password.
# =============================================================================
set -euo pipefail

# --- Args --------------------------------------------------------------------
if [[ $# -ne 1 || -z "${1:-}" ]]; then
    echo "usage: $0 <domain>" >&2
    exit 2
fi
DOMAIN="$1"

# Reject anything that is not a plausible bare hostname (defence in depth: this
# value is interpolated into file paths and an nginx config).
if ! [[ "$DOMAIN" =~ ^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+$ ]]; then
    echo "ERROR: '$DOMAIN' is not a valid hostname." >&2
    exit 2
fi

# --- Config (override via env if your layout differs) ------------------------
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
TEMPLATE="${TEMPLATE:-$SCRIPT_DIR/nginx-custom-domain.conf.tmpl}"
WEBROOT="${WEBROOT:-/var/www/html}"
CERT_BASE="${CERT_BASE:-/etc/ssl/custom-domains}"
NGINX_AVAILABLE="${NGINX_AVAILABLE:-/etc/nginx/sites-available}"
NGINX_ENABLED="${NGINX_ENABLED:-/etc/nginx/sites-enabled}"
ACME_SH="${ACME_SH:-$HOME/.acme.sh/acme.sh}"
DOCKER_APP="${DOCKER_APP:-fewaoms-app}"
# Skip re-issue if the existing cert is valid for at least this many more days.
RENEW_WINDOW_DAYS="${RENEW_WINDOW_DAYS:-30}"

CERT_DIR="$CERT_BASE/$DOMAIN"
FULLCHAIN="$CERT_DIR/fullchain.pem"
PRIVKEY="$CERT_DIR/privkey.pem"
VHOST="$NGINX_AVAILABLE/custom-$DOMAIN.conf"
VHOST_LINK="$NGINX_ENABLED/custom-$DOMAIN.conf"

# Use sudo only when not already root. The sudoers rule (docs) scopes exactly
# the commands this needs.
SUDO=""
if [[ "$(id -u)" -ne 0 ]]; then
    SUDO="sudo"
fi

log() { echo "[provision-tls][$DOMAIN] $*"; }

# --- 1. Issue cert (idempotent) ----------------------------------------------
# acme.sh runs as the current (fewa) user; it writes challenge files into the
# shared webroot. Skip when a cert already exists and is not near expiry.
need_issue=1
if [[ -f "$FULLCHAIN" ]]; then
    if openssl x509 -checkend "$(( RENEW_WINDOW_DAYS * 86400 ))" -noout -in "$FULLCHAIN" >/dev/null 2>&1; then
        log "existing cert valid for >${RENEW_WINDOW_DAYS}d; skipping issue."
        need_issue=0
    else
        log "existing cert within ${RENEW_WINDOW_DAYS}d of expiry; re-issuing."
    fi
fi

if [[ "$need_issue" -eq 1 ]]; then
    log "issuing cert via acme.sh HTTP-01 (webroot=$WEBROOT)"
    # --webroot needs the default :80 ACME block (see docs) to serve the token
    # for a domain that does not yet have its own vhost.
    #
    # acme.sh exit codes: 0 = issued/renewed; 2 = RENEW_SKIP (a valid cert
    # already exists in acme's state, "Domains not changed"). BOTH mean the cert
    # is available to install, so treat 2 as success — otherwise `set -e` aborts
    # before the install step on any re-provision where acme already holds a
    # current cert (e.g. recovering from a partial earlier failure, or if the
    # installed /etc/ssl copy was lost while acme state persisted).
    issue_rc=0
    "$ACME_SH" --issue --webroot "$WEBROOT" -d "$DOMAIN" --keylength ec-256 || issue_rc=$?
    if [[ "$issue_rc" -ne 0 && "$issue_rc" -ne 2 ]]; then
        echo "ERROR: acme.sh --issue failed for $DOMAIN (exit $issue_rc)" >&2
        exit "$issue_rc"
    fi
    [[ "$issue_rc" -eq 2 ]] && log "acme.sh reports cert already current (skip); proceeding to install."
fi

# --- 2. Install cert + reload hook (writes /etc/ssl/custom-domains, root only
#        for the nginx reload) --------------------------------------------------
# Run on every invocation: it is cheap and guarantees the install target tracks
# the latest issued/renewed cert. The --reloadcmd makes future acme.sh renewals
# reload nginx automatically.
#
# NO sudo on mkdir: $CERT_BASE (/etc/ssl/custom-domains) is owned by `fewa`, so
# fewa creates the per-domain subdir itself. acme.sh's --install-cert ALSO runs
# as fewa and writes fullchain/privkey here — if the subdir were created by root
# (sudo), that install would fail with "Permission denied". Only the nginx reload
# in --reloadcmd genuinely needs root (NOPASSWD sudoers).
mkdir -p "$CERT_DIR"
log "installing cert to $CERT_DIR"
"$ACME_SH" --install-cert -d "$DOMAIN" --ecc \
    --fullchain-file "$FULLCHAIN" \
    --key-file "$PRIVKEY" \
    --reloadcmd "$SUDO systemctl reload nginx"

# --- 3. Render + enable nginx vhost (ROOT: writes /etc/nginx) -----------------
if [[ ! -f "$TEMPLATE" ]]; then
    echo "ERROR: template not found at $TEMPLATE" >&2
    exit 1
fi

rendered="$(sed "s/__DOMAIN__/$DOMAIN/g" "$TEMPLATE")"
vhost_changed=1
if [[ -f "$VHOST" ]] && diff -q <(printf '%s\n' "$rendered") "$VHOST" >/dev/null 2>&1; then
    log "vhost already up to date."
    vhost_changed=0
else
    log "writing vhost $VHOST (root)"
    printf '%s\n' "$rendered" | $SUDO tee "$VHOST" >/dev/null
fi

if [[ ! -L "$VHOST_LINK" ]]; then
    log "enabling vhost symlink (root)"
    $SUDO ln -sfn "$VHOST" "$VHOST_LINK"
    vhost_changed=1
fi

# --- 4. Test + reload nginx (ROOT) -------------------------------------------
if [[ "$vhost_changed" -eq 1 ]]; then
    log "nginx -t (root)"
    $SUDO nginx -t
    log "reloading nginx (root)"
    $SUDO systemctl reload nginx
fi

# --- 5. Flip ssl_status to active in the app (no root) ------------------------
# Runs inside the app container; Domain model targets the central DB.
# No sudo: `fewa` is in the `docker` group, so `docker exec` needs no root. This
# also drops the dependency on the per-subcommand custom-domain sudoers rule, so
# the docker access mechanism is uniform with tls-watch.sh's read call.
log "activating TLS flag in app"
docker exec "$DOCKER_APP" php artisan domains:activate-tls "$DOMAIN"

log "done."
