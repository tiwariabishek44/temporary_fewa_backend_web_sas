# Phase E — Wildcard TLS for Nested Sub-org Subdomains (acme.sh DNS-01 / Cloudflare + nginx)

**Scope:** Give nested hosts `<suborg>.<tenant>.fewaoms.com` (e.g. `ktm.acme.fewaoms.com`) a valid TLS
certificate. This is a **HUMAN runbook + automatable task plan**. READ-ONLY analysis — nothing here was
executed. No prod/DNS access was used.

**Status of surrounding phases (context):**
- **DNS**: non-issue. The existing Cloudflare `*.fewaoms.com` **DNS-only** wildcard A-record already
  resolves *arbitrary-depth* labels to the VPS (`37.60.244.220`) — verified in the SP1 infra note. **No
  DNS record needs to be added for Phase E.**
- **nginx routing**: already multi-level correct (`server_name fewaoms.com *.fewaoms.com` proxies nested
  hosts to `127.0.0.1:8094`, `Host` preserved). The gap is **TLS only** — it presents the
  `fewaoms.com`/`*.fewaoms.com` cert, whose SAN does **not** cover a 2-level host.
- **App routing** (Phase D): the `InitializeTenancyByNestedHost` middleware + `domains`-row registration is
  a *separate* workstream. Phase E assumes the nested `domains` rows exist (or will) so the tenant resolves;
  TLS is independent of that and can be provisioned before/after.

---

## 1. Cert strategy — analysis & recommendation

### 1.1 The core X.509 constraint

An X.509 wildcard is **single-label, leftmost-only** (RFC 6125 / CA-B Forum). Therefore:

| Cert SAN | Covers | Does NOT cover |
|---|---|---|
| `*.fewaoms.com` | `acme.fewaoms.com`, `ncda.fewaoms.com` (one level) | `ktm.acme.fewaoms.com` (two levels) |
| `*.acme.fewaoms.com` | `ktm.acme.fewaoms.com`, `jp.acme.fewaoms.com` | `acme.fewaoms.com` (parent), `x.y.acme.fewaoms.com` (three levels) |

**There is no single cert that covers all nested suborg hosts.** `*.*.fewaoms.com` is **invalid** — a CA
will refuse to issue it, and browsers reject it. This is true even via Cloudflare (Cloudflare's edge is
**not** in the path here anyway — the zone is DNS-only/"grey cloud", A-record points straight at the VPS,
so **all TLS terminates on the VPS**, not at Cloudflare's edge). Conclusion: the cert must live on the VPS,
and it must be scoped per parent tenant.

### 1.2 Options

**Option (a) — per-tenant wildcard `*.<tenant>.fewaoms.com`, issued on demand. ✅ RECOMMENDED.**
Issue one cert per tenant that enables suborgs, SAN = `<tenant>.fewaoms.com` + `*.<tenant>.fewaoms.com`
(parent included for parity with the existing `fewaoms.com` cert; parent is already covered by the global
wildcard, so the wildcard SAN is the load-bearing one). Covers exactly the one level of nesting suborgs
need.
- **Pros:** minimal blast radius (a compromised key impersonates only *that tenant's* suborgs, not the
  whole platform); issued only when a tenant actually turns suborgs on (untouched tenants get zero server
  change); reuses the **already-working** acme.sh + Cloudflare DNS-01 mechanism verbatim; nginx picks the
  more-specific `*.<tenant>.fewaoms.com` block automatically over the general `*.fewaoms.com` block.
- **Cons:** N certs to track (one per suborg-enabled tenant); one acme.sh order + one nginx block per
  tenant; CA rate limits accrue against the single `fewaoms.com` registered domain (see §6).

**Option (b) — flatten to a single label `<tenant>-<suborg>.fewaoms.com`.** Covered by the *existing*
`*.fewaoms.com` cert → **zero new TLS work, zero new nginx**.
- **Pros:** no Phase E at all.
- **Cons:** breaks the product's nested-host UX (`ktm.acme.fewaoms.com` reads as hierarchy; `acme-ktm...`
  does not); collides the suborg label into the **tenant** namespace (`acme-ktm` could clash with a real
  tenant slug) — exactly the reserved-label hazard §2 of the infra note guards against, made worse. Only
  choose this if the nested-host requirement is negotiable. **Not recommended** given the spec explicitly
  wants `<suborg>.<tenant>.fewaoms.com`.

**Recommendation: Option (a).** It is what the SP1 spec §11 already prescribes ("issue
`*.<tenant>.fewaoms.com` via the existing acme.sh Cloudflare DNS-01 flow") and what the infra note
prototyped for `sotest`. Keep option (b) documented as the zero-ops escape hatch only.

### 1.3 How DNS-01 wildcard issuance works with Cloudflare (why it Just Works here)

- A **wildcard** cert **cannot** be validated by HTTP-01 (no single URL represents `*.tenant`). It **must**
  use **DNS-01**: the CA asks you to publish a TXT record at `_acme-challenge.<tenant>.fewaoms.com`.
- acme.sh's `dns_cf` provider calls the **Cloudflare API** to *create* that TXT record, waits for
  propagation, lets the CA validate, then *deletes* it — fully automatic, no human DNS edits.
- The Cloudflare API token/account are **already configured** for the existing `*.fewaoms.com` cert:
  `~/.acme.sh/account.conf` holds `SAVED_CF_Token=` / `SAVED_CF_Account_ID=` (populated). acme.sh
  **auto-reuses** these for any `--dns dns_cf` issuance in the same account. The token already has edit
  rights on the `fewaoms.com` zone (it manages the live wildcard), so `_acme-challenge.<tenant>.fewaoms.com`
  is writable **with no new credentials**.
- Because the zone is one flat `fewaoms.com` zone, the challenge record for **every** tenant wildcard lives
  in that same zone — nothing per-tenant to set up in Cloudflare.

---

## 2. Reuse map — what Phase E inherits from the existing custom-domain system

The custom-domain system (`deploy/custom-domain/`, `docs/50-ops/custom-domains.md`) is the template. Phase E
is a **near-verbatim fork** of it with three swaps:

| Concern | Existing custom-domain (HTTP-01, per FQDN) | Phase E suborg wildcard (DNS-01, per tenant) |
|---|---|---|
| Challenge | `acme.sh --issue --webroot /var/www/html` | `acme.sh --issue --dns dns_cf` (no webroot; DNS-01) |
| CA / creds | ZeroSSL, no extra creds | **same** ZeroSSL account + **same** reused `SAVED_CF_Token` |
| What's issued | `-d club.example.org` (one FQDN) | `-d <tenant>.fewaoms.com -d *.<tenant>.fewaoms.com` |
| Cert path | `/etc/ssl/custom-domains/<domain>/{fullchain,privkey}.pem` | `/etc/ssl/fewaoms-suborgs/<tenant>.fewaoms.com.{pem,key}` |
| nginx template | `nginx-custom-domain.conf.tmpl` (`__DOMAIN__`) | new `nginx-suborg-wildcard.conf.tmpl` (`__TENANT__`) |
| vhost file | `/etc/nginx/sites-available/custom-<domain>.conf` | `/etc/nginx/sites-available/suborg-<tenant>.conf` |
| Provisioner | `provision-tls.sh <domain>` | new `provision-suborg-wildcard-tls.sh <tenant-slug>` |
| Poller feed | `domains:list-pending-tls` (dotted FQDNs, custom domains) | new `suborgs:list-pending-wildcard-tls` (tenants w/ suborgs on) |
| Renewal | acme.sh cron `7 20 * * *` + `--reloadcmd` | **same cron** — new cert auto-renews once issued, no new entry |
| Reload safety | `nginx -t` then `systemctl reload nginx`, only on vhost change | **same** |

The existing `*.fewaoms.com` cert itself is the exact precedent for the acme.sh call shape:
`Le_Domain='fewaoms.com'`, `Le_Alt='*.fewaoms.com'`, `Le_Webroot='dns_cf'`,
`Le_API='https://acme.zerossl.com/v2/DV90'` (ZeroSSL), installed to `/etc/ssl/fewaoms/…` with
`--reloadcmd 'sudo systemctl reload nginx'`. Phase E mirrors this one level deeper.

**Critical de-conflict (must ship with Phase E, one-liner):** `ListPendingTlsDomainsCommand`
(`app/Console/Commands/ListPendingTlsDomainsCommand.php`) currently selects `is_verified=true AND
ssl_status!='active' AND domain LIKE '%.%'` with **no `sub_org_id` filter**. A nested suborg row
(`ktm.acme.fewaoms.com`, has dots) sitting `is_verified=true, ssl_status='pending'` would be grabbed by the
**custom-domain HTTP-01 poller** (`tls-watch.sh`, runs every minute) and issued a redundant per-FQDN cert —
racing the wildcard. **Add `->whereNull('sub_org_id')` to that query** so the two TLS pipelines never touch
each other's hosts. Independently, always write suborg `domains` rows straight to
`ssl_status='active'` once the wildcard is confirmed live (never leave them `'pending'`).

---

## 3. RUNBOOK

Legend: **[ROOT 1×]** = one-time VPS root setup (operator with sudo, once per server) ·
**[FEWA auto]** = runs unprivileged as `fewa`, automatable · **[APP]** = artisan/tinker in the app container.

Host facts (from the infra note / ops doc): VPS `fewa-c1` `37.60.244.220`, host **nginx 1.24** (systemd),
app at `127.0.0.1:8094`, container `fewaoms-app`. `fewa` has **no general sudo** — only narrow NOPASSWD
rules. `/etc/ssl` parent is `root:root 755` (fewa cannot `mkdir` a new top-level dir there without root).
Repo on VPS: `/home/fewa/projects/fewaoms-saas/` (note: scripts referenced there as
`scripts/custom-domain/…`; in this repo they live under `deploy/custom-domain/…` — reconcile the deployed
path when wiring sudoers, matching the existing custom-domain sudoers entries).

### 3.1 [ROOT 1×] One-time VPS setup (once per server, never per tenant)

```bash
# (a) Cert directory for suborg wildcards (fewa-owned so acme.sh --install-cert can write it).
sudo mkdir -p /etc/ssl/fewaoms-suborgs
sudo chown fewa:fewa /etc/ssl/fewaoms-suborgs
sudo chmod 0750 /etc/ssl/fewaoms-suborgs

# (b) Extend the existing custom-domain sudoers drop-in with suborg-scoped lines.
#     (Fold into /etc/sudoers.d/fewaoms-custom-domain — do NOT create a second file.)
#     Adjust binary paths to the host (`which nginx systemctl tee ln`).
sudo tee -a /etc/sudoers.d/fewaoms-custom-domain >/dev/null <<'EOF'

# --- Phase E: sub-org wildcard TLS (per-tenant *.<tenant>.fewaoms.com) ---
fewa ALL=(root) NOPASSWD: /home/fewa/projects/fewaoms-saas/scripts/custom-domain/provision-suborg-wildcard-tls.sh
fewa ALL=(root) NOPASSWD: /usr/bin/tee /etc/nginx/sites-available/suborg-*.conf
fewa ALL=(root) NOPASSWD: /bin/ln -sfn /etc/nginx/sites-available/suborg-*.conf /etc/nginx/sites-enabled/suborg-*.conf
# (nginx -t, `systemctl reload nginx`, and `docker exec fewaoms-app php artisan ...`
#  are already granted by the existing custom-domain lines — no duplication needed.)
EOF
sudo visudo -c -f /etc/sudoers.d/fewaoms-custom-domain
sudo chmod 0440 /etc/sudoers.d/fewaoms-custom-domain
```

Notes:
- **DNS-01 needs no `:80` ACME webroot** — unlike HTTP-01 there is no HTTP challenge to serve. The existing
  default `:80` catch-all (`acme-challenge.conf`, `return 301 https://…`) already handles HTTP→HTTPS
  redirects for nested hosts, so the suborg nginx block below can be **443-only**. (An explicit per-tenant
  `:80` redirect block is optional belt-and-suspenders; the template in §3.4 omits it.)
- **No new Cloudflare credentials** — `SAVED_CF_Token`/`SAVED_CF_Account_ID` in `~fewa/.acme.sh/account.conf`
  are reused automatically (§1.3).
- **No new renewal cron** — the existing `7 20 * * * .../acme.sh --cron` renews *all* acme-managed certs,
  including each new wildcard, and each cert's own `--reloadcmd` reloads nginx after renewal.
- (Automation only) install the new poller in `fewa`'s crontab — see §4.3.

### 3.2 [FEWA auto] Issue + install the wildcard cert (per tenant, on suborg-enable)

Run as `fewa` (acme.sh itself never needs root; only the nginx reload does, via the sudoers rule). Example
tenant slug `acme`:

```bash
ACME_SH=~/.acme.sh/acme.sh
TENANT=acme

# 1. Issue via Cloudflare DNS-01 (parent SAN + wildcard SAN). ec-256 to match the live setup.
#    dns_cf auto-creates/cleans _acme-challenge.acme.fewaoms.com TXT via the reused CF token.
"$ACME_SH" --issue --dns dns_cf \
    -d "${TENANT}.fewaoms.com" \
    -d "*.${TENANT}.fewaoms.com" \
    --keylength ec-256

# 2. Install to the fewa-owned dir with an auto-reload hook (mirrors the fewaoms.com_ecc install).
"$ACME_SH" --install-cert -d "${TENANT}.fewaoms.com" --ecc \
    --fullchain-file "/etc/ssl/fewaoms-suborgs/${TENANT}.fewaoms.com.pem" \
    --key-file       "/etc/ssl/fewaoms-suborgs/${TENANT}.fewaoms.com.key" \
    --reloadcmd      "sudo systemctl reload nginx"
```

acme.sh exit codes to tolerate in a script: `0` = issued/renewed, `2` = `RENEW_SKIP` (valid cert already in
acme state) — **both** mean "cert available to install"; treat `2` as success (same as `provision-tls.sh`
does). DNS-01 propagation: `dns_cf` sleeps ~20s by default; add `--dnssleep 30` if a validation flakes
(Cloudflare usually propagates in seconds).

### 3.3 [FEWA auto] nginx server block (per tenant)

Rendered from a template (§3.4) to `/etc/nginx/sites-available/suborg-<tenant>.conf`, symlinked into
`sites-enabled/`. It must be **more specific** than the general `*.fewaoms.com` block so nginx's
`server_name` matcher (longest leading-wildcard wins) selects it for `*.acme.fewaoms.com`. It does **not**
shadow the plain `acme.fewaoms.com` host — a wildcard requires ≥1 label to its left, so
`*.acme.fewaoms.com` never matches `acme.fewaoms.com` itself (that stays on the global block). Verified
logic, no regression to tenant-level hosts.

```bash
sudo ln -sfn /etc/nginx/sites-available/suborg-${TENANT}.conf \
             /etc/nginx/sites-enabled/suborg-${TENANT}.conf
sudo nginx -t && sudo systemctl reload nginx
```

### 3.4 nginx template — `deploy/custom-domain/nginx-suborg-wildcard.conf.tmpl` (new file, repo)

`__TENANT__` sed-replaced by the provisioner. Structurally identical to `nginx-custom-domain.conf.tmpl`'s
HTTPS block (same proxy target/headers/timeouts, `http2` parameter form for nginx 1.24), scoped to the
per-tenant wildcard and its own cert paths.

```nginx
# Rendered by provision-suborg-wildcard-tls.sh (__TENANT__ -> tenant slug).
# Terminates TLS for *.<tenant>.fewaoms.com and proxies to the docker app with Host intact
# (tenancy + IdentifySubOrg resolve the suborg from the nested Host). More specific than the
# general *.fewaoms.com block, so nginx selects it for nested hosts.
server {
    listen 443 ssl http2;
    listen [::]:443 ssl http2;
    server_name *.__TENANT__.fewaoms.com;

    ssl_certificate     /etc/ssl/fewaoms-suborgs/__TENANT__.fewaoms.com.pem;
    ssl_certificate_key /etc/ssl/fewaoms-suborgs/__TENANT__.fewaoms.com.key;

    ssl_protocols TLSv1.2 TLSv1.3;
    ssl_prefer_server_ciphers off;
    ssl_session_cache shared:SSL:10m;
    ssl_session_timeout 1d;

    server_tokens off;
    client_max_body_size 100M;

    add_header X-Frame-Options "SAMEORIGIN" always;
    add_header X-Content-Type-Options "nosniff" always;
    add_header Referrer-Policy "strict-origin-when-cross-origin" always;
    add_header Strict-Transport-Security "max-age=31536000; includeSubDomains" always;

    location / {
        proxy_pass http://127.0.0.1:8094;
        proxy_set_header Host              $host;
        proxy_set_header X-Real-IP         $remote_addr;
        proxy_set_header X-Forwarded-For   $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto $scheme;
        proxy_set_header X-Forwarded-Host  $host;
        proxy_http_version 1.1;
        proxy_set_header Connection "";
        proxy_connect_timeout 60s;
        proxy_send_timeout    300s;
        proxy_read_timeout    300s;
    }
}
```
(HTTP→HTTPS for nested hosts is handled by the existing default `:80` catch-all; no `:80` block needed
here.)

### 3.5 [APP] Flip the suborg `domains` rows to ssl_status=active

Once §3.2–3.3 confirm the cert is live, set the nested rows active (do it in the same write that creates
them if the cert is already live; never leave them `'pending'` — that would let the HTTP-01 poller grab them
unless the §2 `whereNull('sub_org_id')` guard is in place):

```bash
docker exec fewaoms-app php artisan tinker --execute="\
  \App\Models\Domain::whereIn('domain', ['ktm.acme.fewaoms.com','jp.acme.fewaoms.com'])\
     ->update(['is_verified'=>true,'ssl_status'=>'active']);"
```

### 3.6 [FEWA] Verify

```bash
# Cert SAN covers the nested host:
echo | openssl s_client -connect 37.60.244.220:443 -servername ktm.acme.fewaoms.com 2>/dev/null \
  | openssl x509 -noout -subject -ext subjectAltName
#   expect: subject=CN=acme.fewaoms.com ; SAN: DNS:acme.fewaoms.com, DNS:*.acme.fewaoms.com

# End-to-end over real TLS (no -k):
curl -sS -o /dev/null -w 'http=%{http_code}\n' https://ktm.acme.fewaoms.com/
```
Then load it in a real browser (no cert warning) once the Phase-D routing + a seeded suborg exist.

---

## 4. Automation task plan (what CAN be automated in-app vs manual VPS ops)

Design principle: **mirror the custom-domain poller model** — the app *derives and advertises* pending
state; a host-side `fewa` cron *reacts*. The app can never issue certs itself (DNS-01 + acme.sh + CF creds
live on the host), so the boundary is: **app = "which tenants need a wildcard"; host = "issue + wire it"**.
This keeps it idempotent and self-healing (a missed enable is picked up on the next poll), exactly like
`tls-watch.sh`.

### 4.1 [APP, automatable] Artisan: `suborgs:list-pending-wildcard-tls`
New command (sibling of `ListPendingTlsDomainsCommand`). Emits JSON
`[{"tenant":"acme","wildcard":"*.acme.fewaoms.com"}]` for every tenant where **both**: the `suborgs` module
is enabled (`tenant_module` / `Settings::isModuleEnabled('suborgs')`) **and** ≥1 central `domains` row has a
non-null `sub_org_id` for that tenant — i.e. a routable nested host exists but may lack a wildcard cert. (It
lists candidates; the host script is idempotent and skips a tenant whose cert is already valid >30d, so the
app doesn't need to know cert state.) Read-only, safe under cron.

### 4.2 [FEWA, automatable] Host script: `deploy/custom-domain/provision-suborg-wildcard-tls.sh <tenant-slug>`
Near-verbatim fork of `provision-tls.sh` with the swaps in §2:
1. Validate `<tenant-slug>` (strict `^[a-z0-9]([a-z0-9-]*[a-z0-9])?$` — it is interpolated into paths + an
   nginx config; reject dots/slashes).
2. Idempotent issue: skip if `/etc/ssl/fewaoms-suborgs/<tenant>.fewaoms.com.pem` is valid >30d
   (`openssl x509 -checkend`), else `acme.sh --issue --dns dns_cf -d <tenant>.fewaoms.com -d
   *.<tenant>.fewaoms.com --keylength ec-256` (tolerate exit 2).
3. `acme.sh --install-cert --ecc … --reloadcmd "sudo systemctl reload nginx"`.
4. Render `nginx-suborg-wildcard.conf.tmpl` (`__TENANT__`), write to
   `/etc/nginx/sites-available/suborg-<tenant>.conf` (via `sudo tee`), symlink, `nginx -t`, reload — **only
   when the vhost changed** (diff-guard, same as the original).
5. Flip the tenant's suborg `domains` rows to `ssl_status='active'`
   (`docker exec fewaoms-app php artisan …`) — add a small `domains:activate-suborg-tls <tenant>` artisan
   command, or reuse a tenant-scoped update.

### 4.3 [FEWA, automatable] Host poller: `deploy/custom-domain/suborg-tls-watch.sh`
Fork of `tls-watch.sh`: `flock` single-instance → `docker exec fewaoms-app php artisan
suborgs:list-pending-wildcard-tls` → run `provision-suborg-wildcard-tls.sh <tenant>` per entry, one bad
tenant not aborting the batch. Cron (as `fewa`, e.g. every 5 min):
```
*/5 * * * * /home/fewa/projects/fewaoms-saas/scripts/custom-domain/suborg-tls-watch.sh >> /home/fewa/logs/suborg-tls-watch.log 2>&1
```
DNS-01 issuance is slower than HTTP-01 (TXT propagation) — a 5-min poll with `flock` is comfortable.

### 4.4 [APP, optional] Event-driven trigger (tighten latency)
`ModuleStateService::setInstalled()` already dispatches `App\Events\ModuleStateChanged($tenant, $key,
$installed, $byAdminUserId)`. Add a listener that, on `key === 'suborgs' && installed === true`, is a
**no-op beyond logging** in the poller model (the poller derives state) — OR, to cut the up-to-5-min wait,
touch a sentinel the poller checks first, or enqueue a job that shells the provisioner via a queued host
runner. **Recommendation:** ship the poller (§4.1–4.3) as the reliable backstop first; add the
`ModuleStateChanged` listener later only if enable-latency matters. The poller alone fully satisfies the
requirement and is self-healing; the event is a latency optimization, not correctness.

### 4.5 Manual (NOT automatable) — the one-time VPS root steps only
§3.1 (dir + sudoers) and §4.3's crontab line. Everything else is hands-off after that. **DNS is fully
automatic** (acme.sh `dns_cf` manages the `_acme-challenge` TXT; the wildcard A-record already exists).

### 4.6 Suggested build order (small tasks)
1. App: add `->whereNull('sub_org_id')` to `ListPendingTlsDomainsCommand` (de-conflict, §2). *(tiny, ship
   with Phase D or E)*
2. App: `suborgs:list-pending-wildcard-tls` command + a `domains:activate-suborg-tls <tenant>` command.
3. Repo: `nginx-suborg-wildcard.conf.tmpl`, `provision-suborg-wildcard-tls.sh`, `suborg-tls-watch.sh`
   (forks of the custom-domain trio).
4. Docs: extend `docs/50-ops/custom-domains.md` with a "Sub-org wildcard TLS" section (the §3.1 one-time
   setup + the automated flow), mirroring its existing structure.
5. (optional) App: `ModuleStateChanged` listener for latency (§4.4).
6. VPS (human): run §3.1 once; install §4.3 cron.

---

## 5. For the SP1 `sotest` demo specifically (pragmatic shortcut)
For the single throwaway `sotest` tenant, **skip the general automation** and run §3.1 (one-time) + §3.2–3.3
manually with `TENANT=sotest` (issuing `*.sotest.fewaoms.com`), then §3.5 to activate the
`uae.sotest.fewaoms.com` / `japan.sotest.fewaoms.com` rows. Building §4's scripts is only worth it when real
tenants start enabling suborgs. Teardown (revoke best-effort + `acme.sh --remove` + delete cert files +
remove nginx block; `PurgeExpiredTenants` drops the `domains` rows) is covered in the infra note §4.2.

---

## 6. Risks & mitigations

| Risk | Detail | Mitigation |
|---|---|---|
| **CA rate limits** | If the default CA is ever switched from **ZeroSSL to Let's Encrypt**: LE caps **50 certs / registered domain / week**, and **all** `*.<tenant>.fewaoms.com` certs share the *one* registered domain `fewaoms.com`. A burst onboarding of >50 suborg-tenants in a week would hit the wall. Also 300 new-orders/account/3h. | **Stay on ZeroSSL** (current default, no per-registered-domain weekly cap of that shape) for suborg wildcards; the existing `*.fewaoms.com` cert already uses it. If moving to LE, throttle onboarding and monitor. Idempotent skip-if-valid-30d avoids re-issue churn. |
| **DNS-01 propagation flake** | Validation runs before the `_acme-challenge` TXT propagates → `--issue` fails. | Cloudflare propagates in seconds; `dns_cf` default sleep ~20s. Add `--dnssleep 30` on flakes. Poller retries next cycle (issuance is idempotent). |
| **Wildcard key compromise** | A stolen `*.<tenant>.fewaoms.com` key lets an attacker impersonate any suborg host **of that tenant**. | Per-tenant scope caps blast radius to one tenant (vs a hypothetical global `*.*`). Keys `fewa:fewa 0600` under `/etc/ssl/fewaoms-suborgs/` (0750); never in the repo/container; standard acme.sh renewal rotates them. |
| **nginx reload breaks the edge** | A malformed rendered vhost could fail reload and take down TLS for everyone. | Always `nginx -t` **before** reload; a bad config aborts the script *before* reload (live nginx untouched). Reload is graceful (no dropped conns). Reload only when the vhost actually changed (diff-guard). |
| **Wrong-block shadowing** | New `*.<tenant>.fewaoms.com` block accidentally capturing `<tenant>.fewaoms.com` or other tenants. | X.509/nginx wildcard is leftmost-single-label: `*.acme.fewaoms.com` cannot match `acme.fewaoms.com` (stays on global block) nor `x.other.fewaoms.com`. Longest-wildcard-wins selects the tenant block only for its own nested hosts. |
| **Dual-pipeline race** (HTTP-01 poller grabs a suborg host) | `ListPendingTlsDomainsCommand` has no `sub_org_id` filter → `tls-watch.sh` could issue a redundant per-FQDN cert for a nested host, racing the wildcard. | Add `->whereNull('sub_org_id')` (§2) **and** write suborg rows straight to `ssl_status='active'`, never `'pending'`. |
| **`/etc/ssl` perms** | `fewa` cannot create `/etc/ssl/fewaoms-suborgs` (parent root-owned). | One-time `sudo mkdir` + `chown fewa:fewa` (§3.1a) — same gate as the existing `/etc/ssl/custom-domains`. |
| **Stale wildcard after suborg teardown** | Cert lingers after a tenant disables suborgs. | Low risk (harmless, auto-renews). Cleanup optional: `acme.sh --remove`, delete cert + nginx block; `PurgeExpiredTenants` removes the `domains` rows on full tenant deletion. |

---

## 7. TL;DR
- **Strategy:** per-tenant `*.<tenant>.fewaoms.com` (+ parent SAN) via acme.sh **Cloudflare DNS-01**
  (ZeroSSL), issued on suborg-enable. A single cert covering all nested hosts is impossible (`*.*` invalid).
- **One-time VPS root:** `mkdir /etc/ssl/fewaoms-suborgs` + `chown fewa` ; add ~3 sudoers lines (scoped to
  the new script + `suborg-*.conf`); (for automation) one cron line. Renewal cron + CF creds are **already
  in place** and reused.
- **Automatable:** the whole per-tenant issuance — `suborgs:list-pending-wildcard-tls` (app) +
  `provision-suborg-wildcard-tls.sh` + `suborg-tls-watch.sh` (host), forks of the custom-domain trio; DNS is
  fully automatic. Optional `ModuleStateChanged` listener for latency.
- **Not automatable:** the one-time root setup only.
- **Biggest risks:** LE 50-certs/week/registered-domain cap **if** switched off ZeroSSL (all wildcards share
  `fewaoms.com`); the HTTP-01/DNS-01 dual-pipeline race (fix: `whereNull('sub_org_id')` + write rows
  `active`); wildcard key compromise (mitigated by per-tenant scope).
```
