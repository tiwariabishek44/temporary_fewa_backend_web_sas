# Custom Domains — automated TLS provisioning

This document describes the custom-domain system for FewaOMS tenants end-to-end:
the **Laravel application** layer (DNS verification, canonical redirect, SEO) and
the **host / ops** layer that provisions a per-domain TLS certificate and nginx
vhost and then flips the domain to canonical.

**Laravel still never issues TLS certificates itself.** Certs are issued on the
host by `acme.sh` (HTTP-01). What is new: the whole host-side flow is **automated**
by a poller + provisioning script, so once a tenant verifies a custom domain the
cert + vhost appear automatically within minutes. The only manual part is a
**one-time root setup** an operator runs once per server (sudoers rule, ACME
catch-all `:80` block, crontab entry).

## Mental model

A tenant's site is reachable on a platform subdomain (`<slug>.fewaoms.com`) out
of the box, covered by the `*.fewaoms.com` wildcard cert. A tenant may attach
their own **custom domain** (e.g. `www.my-org.org`). The custom domain becomes
the **canonical** host once it is:

1. **Verified** — the tenant proved DNS ownership / pointing (app layer), and
2. **SSL active** — a certificate has been provisioned for it (ops layer, now
   automated).

Domains live in the **central** `domains` table (one DB for all tenants).
Columns of interest:

| column               | owner    | meaning |
|----------------------|----------|---------|
| `domain`             | both     | bare hostname (`club.example.org`) or subdomain label (`acme`) |
| `is_primary`         | app      | the canonical host for the tenant (only one true per tenant) |
| `is_verified`        | app      | DNS ownership / pointing proven |
| `verification_token` | app      | secret for the TXT challenge |
| `verified_at`        | app      | timestamp of last successful verification |
| `ssl_status`         | **ops**  | `pending` → `active` (set by `domains:activate-tls` once a cert exists) |

## The VPS edge (ground truth)

- Host **nginx 1.24** (systemd) terminates TLS and reverse-proxies
  `fewaoms.com` + `*.fewaoms.com` to the docker app at **127.0.0.1:8094**
  (passing `Host` + `X-Forwarded-Proto`). Vhost:
  `/etc/nginx/sites-available/fewaoms.conf`.
- The `*.fewaoms.com` wildcard cert is `acme.sh` via **Cloudflare DNS-01** at
  `/etc/ssl/fewaoms/fewaoms.com.{pem,key}`.
- Client custom domains are **NOT** in our Cloudflare zone, so they use
  `acme.sh` **HTTP-01** (`--webroot /var/www/html`). Clients point an **A
  record** at the server IP (`config('custom_domain.server_ip')` =
  `37.60.244.220`).
- The app/docker run as the **`fewa`** user, which has **no general sudo**.
  Writing `/etc/nginx` + `/etc/ssl` and reloading nginx need root, granted via a
  narrow sudoers rule (below).

## App layer (this codebase)

### 1. Link domain (superadmin only)
`App\Livewire\Superadmin\Tenants\DomainsPane`, embedded in the Tenant Detail
**Domains** tab (`/superadmin/tenants/{tenant}` → Domains). Creates a single
`domains` row for the tenant with `is_primary=true`, `is_verified=false`,
`ssl_status=pending`, and generates a `verification_token`. The UI shows the
exact A record + TXT record to publish at the registrar. Tenant admins cannot
self-serve — this is intentionally an operator-mediated workflow so customer
support stays in the loop while DNS / TLS provisioning lands.

### 2. Verify ownership
`App\Services\Domains\DomainVerificationService`. EITHER proof passes:

- **TXT (recommended):** a TXT record at `_fewaoms-verify.<domain>` whose value
  contains `fewaoms-verify=<verification_token>`. Lets the tenant verify before
  fully cutting DNS over.
- **A record:** the domain's A record resolves to `CUSTOM_DOMAIN_SERVER_IP`.

On success: `is_verified=true`, `verified_at=now()`. **Note:** the A record is
still required regardless of which proof passed, because the HTTP-01 cert
challenge needs traffic for the domain to actually reach this server.

### 3. Canonical + redirect
- The linked custom domain is created with `is_primary=true` directly (single-
  custom-domain UX). Canonical-eligibility is gated by
  `Domain::isCanonicalEligible()` (verified **and** `ssl_status==='active'`), so
  the row is *primary in record* from the moment it's linked but only acts as
  canonical once both flags are satisfied.
- `App\Http\Middleware\RedirectToCanonicalDomain` 301-redirects any non-canonical
  tenant host to the canonical custom domain, forces https, applies www policy.
  Explicit no-op on central domains.

### 4. Canonical URL / SEO / assets
- `App\Support\Domains\CanonicalHost` is the single source of truth for a
  tenant's canonical base URL; `TenancyServiceProvider` wires it into `app.url`,
  `forceRootUrl()`, the asset disk URL, sitemap/robots, and SEO meta.

## Ops layer — automated TLS (NEW)

### Artisan commands (run inside the app container; central DB)

| command | purpose |
|---------|---------|
| `domains:list-pending-tls` | **read-only.** Emits JSON `[{"domain","tenant_id"}]` of `is_verified=true`, `ssl_status!='active'`, dotted (custom) hostnames. Consumed by the poller. |
| `domains:activate-tls <domain>` | Validates the row is verified, then sets `ssl_status='active'` (idempotent). This flips canonical-eligibility. Called at the end of `provision-tls.sh`. |
| `domains:deactivate-tls <domain>` | Rollback: reverts `ssl_status` to `pending` (removes canonical eligibility). |

Bare `*.fewaoms.com` subdomains are excluded from `list-pending-tls` (no dot) —
they are covered by the wildcard cert and seeded `ssl_status=active`.

### Host scripts (`deploy/custom-domain/`)

| file | role |
|------|------|
| `nginx-custom-domain.conf.tmpl` | nginx vhost template; `__DOMAIN__` token sed-replaced. HTTP→HTTPS + ACME webroot, HTTPS server block proxying to `127.0.0.1:8094` with the same headers/timeouts as `fewaoms.conf`. |
| `provision-tls.sh <domain>` | issue cert (acme.sh HTTP-01 webroot) → install to `/etc/ssl/custom-domains/<domain>/` with a reload hook → render+enable vhost → `nginx -t && systemctl reload nginx` → `docker exec fewaoms-app php artisan domains:activate-tls <domain>`. **Idempotent** (skips re-issue if cert valid >30d, only reloads on vhost change). |
| `tls-watch.sh` | poller: `domains:list-pending-tls` → run `provision-tls.sh` per pending domain. Single-instance `flock`. Runs from cron every few minutes. |

### File layout on the host

```
/etc/ssl/custom-domains/<domain>/fullchain.pem   # per-domain cert (root)
/etc/ssl/custom-domains/<domain>/privkey.pem      # per-domain key  (root)
/etc/nginx/sites-available/custom-<domain>.conf   # rendered vhost  (root)
/etc/nginx/sites-enabled/custom-<domain>.conf     # symlink         (root)
/var/www/html/.well-known/acme-challenge/...       # HTTP-01 webroot
~fewa/.acme.sh/                                    # acme.sh state (fewa user)
```

### End-to-end flow

```
tenant adds A record + verifies (app)        every few minutes (cron)
        │                                              │
        ▼                                              ▼
ssl_status=pending, is_verified=true   tls-watch.sh → domains:list-pending-tls
                                               │  finds the domain
                                               ▼
                                       provision-tls.sh <domain>
                                         1. acme.sh --issue --webroot
                                         2. install cert + reload hook   [root]
                                         3. render + enable vhost        [root]
                                         4. nginx -t && reload nginx     [root]
                                         5. domains:activate-tls <domain>
                                               │
                                               ▼
                                       ssl_status=active → canonical-eligible
```

---

## ONE-TIME ROOT SETUP (operator, once per server)

Everything above is automated **except** these steps, which need root once.
Run as a user with sudo (not `fewa`).

### (i) Default `:80` ACME catch-all block

HTTP-01 needs to answer challenges for a domain **before** that domain has its
own vhost. Add a catch-all `:80` server that serves the ACME webroot for any
host. Put it in its own file and enable it:

```bash
sudo tee /etc/nginx/sites-available/acme-challenge.conf >/dev/null <<'EOF'
server {
    listen 80 default_server;
    listen [::]:80 default_server;
    server_name _;

    location ^~ /.well-known/acme-challenge/ {
        root /var/www/html;
        default_type "text/plain";
        try_files $uri =404;
    }

    location / {
        return 301 https://$host$request_uri;
    }
}
EOF
sudo ln -sfn /etc/nginx/sites-available/acme-challenge.conf \
             /etc/nginx/sites-enabled/acme-challenge.conf

# Ensure the webroot exists and nginx can read it.
sudo mkdir -p /var/www/html/.well-known/acme-challenge
sudo chown -R www-data:www-data /var/www/html

sudo nginx -t && sudo systemctl reload nginx
```

(If `fewaoms.conf` already owns a `listen 80 default_server` block, drop
`default_server` from one of them — only one default per address is allowed.)

### (ii) Narrow sudoers rule for `fewa`

Let `fewa` run ONLY the provisioning script, `systemctl reload nginx`, and the
specific file operations the script needs — nothing else, no password.

```bash
# Create the cert parent dir once (root-owned; fewa cannot create under /etc/ssl).
sudo mkdir -p /etc/ssl/custom-domains

# Write the sudoers drop-in.
sudo tee /etc/sudoers.d/fewaoms-custom-domain >/dev/null <<'EOF'
# Allow the fewa user to provision tenant custom-domain TLS without a password.
# Scope: the provisioning script + the exact root actions it performs.
fewa ALL=(root) NOPASSWD: /home/fewa/projects/fewaoms-saas/scripts/custom-domain/provision-tls.sh
fewa ALL=(root) NOPASSWD: /usr/sbin/nginx -t
fewa ALL=(root) NOPASSWD: /bin/systemctl reload nginx
fewa ALL=(root) NOPASSWD: /usr/bin/tee /etc/nginx/sites-available/custom-*.conf
fewa ALL=(root) NOPASSWD: /bin/ln -sfn /etc/nginx/sites-available/custom-*.conf /etc/nginx/sites-enabled/custom-*.conf
fewa ALL=(root) NOPASSWD: /bin/mkdir -p /etc/ssl/custom-domains/*
fewa ALL=(root) NOPASSWD: /usr/bin/docker exec fewaoms-app php artisan domains\:activate-tls *
EOF

# Validate before trusting it, then lock down perms.
sudo visudo -c -f /etc/sudoers.d/fewaoms-custom-domain
sudo chmod 0440 /etc/sudoers.d/fewaoms-custom-domain
```

Notes:
- `provision-tls.sh` prefixes the root-only commands with `sudo` when not already
  root, so the operator runs the watcher as plain `fewa`.
- Adjust the repo path and binary paths (`which nginx systemctl tee ln mkdir
  docker`) to match the host.
- acme.sh runs as `fewa` (no root); only the cert **install target** (`/etc/ssl`)
  and nginx reload need root.

### (iii) Install `tls-watch.sh` in `fewa`'s crontab

```bash
# as the fewa user:
mkdir -p /home/fewa/logs
( crontab -l 2>/dev/null; \
  echo "*/5 * * * * /home/fewa/projects/fewaoms-saas/scripts/custom-domain/tls-watch.sh >> /home/fewa/logs/tls-watch.log 2>&1" \
) | crontab -
```

That is the entire one-time setup. After it, provisioning is hands-off.

### Manual run / debugging

```bash
# As fewa: provision a single domain now.
/home/fewa/projects/fewaoms-saas/scripts/custom-domain/provision-tls.sh club.example.org

# See what the poller would pick up.
docker exec fewaoms-app php artisan domains:list-pending-tls

# Roll a domain back (e.g. cert removed / domain retired).
docker exec fewaoms-app php artisan domains:deactivate-tls club.example.org
```

## What is automated vs what needs the one-time root step

| | Automated (no human) | One-time root (operator, once) |
|---|---|---|
| Cert issuance + install | yes — acme.sh HTTP-01 via cron poller | — |
| nginx vhost render + enable + reload | yes — provision-tls.sh | — |
| `ssl_status` → active (canonical) | yes — domains:activate-tls | — |
| Cert renewal | yes — acme.sh cron + `--reloadcmd` | — |
| Default `:80` ACME catch-all block | — | yes — once |
| sudoers rule for `fewa` | — | yes — once |
| `tls-watch.sh` crontab entry | — | yes — once |

## Config (`config/custom_domain.php`)

| key | env | purpose |
|-----|-----|---------|
| `server_ip` | `CUSTOM_DOMAIN_SERVER_IP` | A-record target shown to tenants + used for A-record verification (`37.60.244.220`) |
| `force_https` | `CUSTOM_DOMAIN_FORCE_HTTPS` | 301 http→https on tenant hosts (disable locally) |
| `www_policy` | `CUSTOM_DOMAIN_WWW_POLICY` | `strip` or `keep` |
| `redirect_to_canonical` | `CUSTOM_DOMAIN_REDIRECT_TO_CANONICAL` | enable subdomain→custom 301 |
| `ssl_provisioning` | `CUSTOM_DOMAIN_SSL_PROVISIONING` | informational label (`manual` \| `certbot` \| `cloudflare`); the live mechanism is acme.sh HTTP-01 via the scripts above |

## Sessions

`SESSION_DOMAIN` MUST stay null (host-only cookies). Each custom domain then gets
its own isolated session cookie — never add a shared cookie domain, which would
re-introduce the cross-tenant auth bypass fixed in the 2026-05-14 incident.
