# Sub-Orgs SP1 — Phases D/E/F Infra Approach (nested-host routing, TLS, `sotest` staging)

- **Date:** 2026-07-05
- **Status:** Design / investigation only — no app code changed. VPS inspected read-only over SSH (`vps_main`).
- **Feeds:** Phase D/E/F of `docs/superpowers/specs/2026-07-05-suborgs-sp1-content-and-routing-design.md` (§5, §8), building on the P0 skeleton (`docs/superpowers/specs/2026-07-03-sub-organizations-design.md`, PR #254, merge `e03d2d87`).
- **Goal of this note:** a concrete, file-level implementation approach for Phases D (nested-host routing + reserved-label guard), E (wildcard TLS + nginx), and F (`sotest` staging provisioning + teardown), so those phases can be built quickly once the content gate (Phase A/B/C) lands.

---

## 0. TL;DR for the implementer

1. **The actual bug is subtler than "stancl matches the leftmost label."** There are **two separate call sites** that both run stancl's domain/subdomain resolver for tenant-web traffic (`app/Http/Middleware/InitializeTenancyForWebRequests.php` **and** the middleware array baked into `routes/tenant.php`), and Laravel's `$middlewarePriority` sorting algorithm only reorders middleware that are *in* the priority list — our four custom "web"-group middlewares are not, so they always execute first regardless of `TenancyServiceProvider::makeTenancyMiddlewarePriority()`. Concretely: **`InitializeTenancyForWebRequests` always resolves the tenant first; `routes/tenant.php`'s copy of `InitializeTenancyByDomainOrSubdomain` is a redundant second pass** (harmless today only because both copies run the same buggy leftmost-label logic and agree). Fixing only one of the two call sites is not sufficient — see §1.3.
2. **DNS is a complete non-issue.** Verified live: the existing Cloudflare `*.fewaoms.com` wildcard **already resolves arbitrary-depth nested labels** (tested a random 2-level label, resolved to `37.60.244.220`). Nothing to change there.
3. **nginx already *routes* nested hosts correctly today** (proxies to the app, preserves `Host`) via the existing `server_name fewaoms.com *.fewaoms.com;` block — nginx's wildcard matching is multi-level. **But it presents the wrong TLS certificate** for a 2-level host: verified via `openssl s_client -servername uae.sotest.fewaoms.com` against the live VPS — it serves the `fewaoms.com` / `*.fewaoms.com` cert, whose SAN does not cover `uae.sotest.fewaoms.com` (X.509 wildcards are single-label; nginx's `server_name` wildcard is not). This is the real reason Task 3 is needed — not routing, TLS.
4. **`tenants.max_suborgs` and module-enablement have no superadmin UI yet** (P0 didn't ship one) — provisioning `sotest` needs one `tinker`/DB step for `max_suborgs`, and either the tenant's own App Store (`App\Livewire\Admin\AppStorePage`) or a direct `ModuleStateService::setInstalled()` call to turn `suborgs` on.

---

## 1. Nested-host tenant identification

### 1.1 Current architecture (verified, file:line)

- **Central routes** (`routes/web.php:24-34`) are registered under `Route::domain('{centraldomain}')->where(['centraldomain' => $centralPattern])` where `$centralPattern` is built from `config('tenancy.central_domains')`. This is a **route-level domain constraint** — these routes (superadmin, marketing) simply **do not match** any other host.
- **Everything else falls through to `routes/tenant.php`**, mapped by `App\Providers\TenancyServiceProvider::mapRoutes()` (`app/Providers/TenancyServiceProvider.php:176-184`) with **no domain constraint** — it matches any host. It wraps both route files with tenancy-init middleware directly:
  ```php
  // routes/tenant.php:20-31
  Route::middleware(['web', InitializeTenancyByDomainOrSubdomain::class, PreventAccessFromCentralDomains::class])
      ->group(base_path('routes/tenant-web.php'));
  Route::middleware(['api', InitializeTenancyByDomainOrSubdomain::class, PreventAccessFromCentralDomains::class, 'dry-run'])
      ->prefix('api')->group(base_path('routes/tenant-api.php'));
  ```
- **`TenancyServiceProvider::makeTenancyMiddlewarePriority()`** (`:186-202`) bumps stancl's `InitializeTenancyByDomain(OrSubdomain)` classes (+ `PreventAccessFromCentralDomains`) to the very front of Laravel's `$middlewarePriority` array via `prependToMiddlewarePriority()`.
- **`bootstrap/app.php:101-128`** separately prepends 4 custom middlewares to the **`web` group**: `SetCentralUrlDefaults`, `InitializeTenancyForWebRequests`, `RedirectToCanonicalDomain`, `EnsureTenantNotSuspended` — and appends 4 more: `IdentifySubOrg`, `SetLocaleFromCookie`, `InjectThemeVariables`, `EnsureSessionTenantMatches`.
- **`InitializeTenancyForWebRequests`** (`app/Http/Middleware/InitializeTenancyForWebRequests.php:29-44`) exists because Livewire's own `/livewire/update`/`/livewire/upload-file` routes are registered globally with only the `web` group (not through `routes/tenant.php`), so *something* in the `web` group itself must resolve tenancy for those. It delegates to the exact same stancl class: `app(InitializeTenancyByDomainOrSubdomain::class)->handle($request, $next)`.
- **stancl's resolution** (`vendor/stancl/tenancy/src/Middleware/InitializeTenancyByDomainOrSubdomain.php:19-26`): `isSubdomain()` = `Str::endsWith($hostname, config('tenancy.central_domains'))`. Verified production value (`docker exec fewaoms-app env`): `TENANCY_CENTRAL_DOMAINS=fewaoms.com,app.fewaoms.com,admin.fewaoms.com,superadmin.fewaoms.com`. `uae.sotest.fewaoms.com` ends with `fewaoms.com` → `isSubdomain()=true` → routed to `InitializeTenancyBySubdomain::makeSubdomain()` (`InitializeTenancyBySubdomain.php:59-76`), which does `explode('.', $hostname)` and returns `$parts[0]` = **`uae`** — the wrong label, resolved via `DomainTenantResolver` against a **bare-label** domain row that doesn't exist for a suborg → `TenantCouldNotBeIdentifiedOnDomainException` → the app's registered handler (`bootstrap/app.php:157-167`) renders a clean 404. This is the confirmed, reproducible bug.

### 1.2 The subtlety: which middleware actually resolves the tenant first?

I traced Laravel's `SortedMiddleware` algorithm (`vendor/laravel/framework/.../Routing/SortedMiddleware.php`) against the actual gathered middleware array for a `tenant-web.php` route, using the real default Laravel priority list (`vendor/laravel/framework/src/Illuminate/Foundation/Http/Kernel.php:103-115`) as mutated by `makeTenancyMiddlewarePriority()`.

**Finding:** `SortedMiddleware::sortMiddleware()` only ever *moves* a middleware that is itself present in `$middlewarePriority`. Middleware absent from that list (all four of `SetCentralUrlDefaults`, `InitializeTenancyForWebRequests`, `RedirectToCanonicalDomain`, `EnsureTenantNotSuspended`) act as **fixed anchors** — nothing bumped by priority can ever splice in front of them, because `moveMiddleware()`'s target index is always the position of the *previous priority-list item encountered*, and none of those four are ever such an item. Working through the actual gathered array (web group expansion + `routes/tenant.php`'s appended `InitializeTenancyByDomainOrSubdomain`/`PreventAccessFromCentralDomains`) confirms: **`InitializeTenancyForWebRequests` always executes before `routes/tenant.php`'s own copy of `InitializeTenancyByDomainOrSubdomain`**, regardless of the priority bump.

**Consequence for the fix:** `routes/tenant.php`'s `InitializeTenancyByDomainOrSubdomain` entries are not dead weight — they run *second*, and `IdentificationMiddleware::initializeTenancy()` (`vendor/stancl/tenancy/src/Middleware/IdentificationMiddleware.php:22-37`) has **no "already initialized" guard**, unlike our own `InitializeTenancyForWebRequests` (`if (tenancy()->initialized) return $next($request);`). So today, both copies run stancl's (buggy) resolver and agree. **If only `InitializeTenancyForWebRequests` is patched, the second, unguarded copy in `routes/tenant.php` still runs the old leftmost-label logic and will throw** even though tenancy was already correctly initialized by the first copy. Both call sites must be changed together, to the *same* logic.

For the **API** path (`routes/tenant-api.php`), there is no equivalent "web"-group wrapper — `routes/tenant.php`'s own `InitializeTenancyByDomainOrSubdomain` (line 26-30) is the *only* resolver, so only one call site needs changing there.

### 1.3 Design: a single new middleware, two swapped call sites

Add `App\Http\Middleware\InitializeTenancyByNestedHost` that tries an **exact full-host match** against the central `domains` table first; only falls back to stancl's leftmost-label/subdomain behavior when no such row exists. This is a narrow, additive wrapper — it changes behavior only for hosts that have a full-host row, which today is exactly: verified custom domains (already full-host rows, unaffected) plus the new nested suborg rows (previously nonexistent).

```php
<?php

namespace App\Http\Middleware;

use App\Models\Domain;
use Closure;
use Illuminate\Http\Request;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomain;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Symfony\Component\HttpFoundation\Response;

/**
 * Replaces stancl's InitializeTenancyByDomainOrSubdomain at BOTH call sites
 * (InitializeTenancyForWebRequests + the routes/tenant.php middleware
 * arrays). A host that has an EXACT full-host row in the central `domains`
 * table (a verified custom domain, OR — new — a nested sub-org host like
 * "uae.sotest.fewaoms.com") is resolved via stancl's InitializeTenancyByDomain
 * (exact-match resolver), bypassing the leftmost-label subdomain matcher
 * entirely. Everything else (plain tenant subdomains: "ncda.fewaoms.com",
 * stored as the bare label "ncda") falls through to stancl's original
 * behavior, unchanged.
 *
 * Idempotent / safe to run twice for the same request (mirrors today's
 * double-call already tolerated by Tenancy::initialize()).
 */
class InitializeTenancyByNestedHost
{
    public function __construct(
        protected InitializeTenancyByDomain $byDomain,
        protected InitializeTenancyByDomainOrSubdomain $byDomainOrSubdomain,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $host = $request->getHost();

        // Domain always targets stancl's CentralConnection, so this exact
        // match is safe to run before/without tenancy being initialized yet.
        $hasFullHostRow = Domain::query()->where('domain', $host)->exists();

        if ($hasFullHostRow) {
            return $this->byDomain->handle($request, $next);
        }

        return $this->byDomainOrSubdomain->handle($request, $next);
    }
}
```

Wiring changes:

1. **`routes/tenant.php:23` and `:30`** — replace `InitializeTenancyByDomainOrSubdomain::class` with `InitializeTenancyByNestedHost::class` in both the web and API middleware arrays.
2. **`app/Http/Middleware/InitializeTenancyForWebRequests.php:42`** — replace `return app(InitializeTenancyByDomainOrSubdomain::class)->handle($request, $next);` with `return app(InitializeTenancyByNestedHost::class)->handle($request, $next);`.
3. **`app/Providers/TenancyServiceProvider.php:188-197`** — add `InitializeTenancyByNestedHost::class` to the `$tenancyMiddleware` priority array (same position as `InitializeTenancyByDomainOrSubdomain`), so the `routes/tenant.php` copy keeps its existing elevated-priority behavior (harmless either way per §1.2, but keeps intent explicit).
4. **`routes/tenant-api.php`/`routes/tenant.php:26-30`** — also add `IdentifySubOrg::class` right after `InitializeTenancyByNestedHost::class` in the API middleware array. This is the deferred item from `IdentifySubOrg`'s own docblock (`app/Http/Middleware/IdentifySubOrg.php:104` "API wiring") and SP1 spec §5.4 — today `IdentifySubOrg` is only appended to the `web` group (`bootstrap/app.php:114-128`), never runs for `/api/*` tenant routes at all.

### 1.4 Central `domains` registration convention (what Task 4 will insert)

Register the **full literal host string** — e.g. `uae.sotest.fewaoms.com` — as `domains.domain`, with `tenant_id = 'sotest'` and `sub_org_id = <uae SubOrg id>`. This matches the existing storage discipline: `domains` already stores bare labels for platform subdomains (`ncda`) and full FQDNs for custom domains (`club.example.org`) — `domain` has a **global unique index** (`database/migrations/2019_09_15_000020_create_domains_table.php:15`), so this is a safe, collision-free registry by construction. `domains.sub_org_id` already exists, added nullable in P0 (`database/migrations/2026_07_03_000001_add_sub_org_id_to_domains_table.php`).

`App\Http\Middleware\IdentifySubOrg` (`app/Http/Middleware/IdentifySubOrg.php:60-78`) already does an exact-host lookup first (falling back to a `hostWithoutBaseDomain()` label match) and reads `sub_org_id` off whichever row matched — **no change needed there** once tenancy correctly boots `sotest` for the nested host; `IdentifySubOrg` runs after tenancy is live and will find the row and set `SubOrgContext`.

**P1 follow-up called out in `IdentifySubOrg`'s own docblock (`:50-55`) should ship as part of Phase D**, not be deferred further: gate the whole `domains` lookup on `Settings::isModuleEnabled('suborgs')` (`app/Support/Settings/Settings.php:183`) for the resolved tenant. Without this, the SP1 spec's own rollback drill (§8 step 6: "disable the module for `sotest`, confirm everything reverts") cannot fully pass — today `IdentifySubOrg` would still resolve the suborg context for `uae.sotest.fewaoms.com` even with the module toggled off, as long as the `sub_orgs`/`domains` rows still exist.

### 1.5 `CanonicalHost` + `RedirectToCanonicalDomain` — a real ordering bug to fix in Phase D

`bootstrap/app.php:101-112` **prepends** `RedirectToCanonicalDomain` to the `web` group, but `IdentifySubOrg` is only **appended** (`:114-119`) — i.e. today, `RedirectToCanonicalDomain` runs *before* `IdentifySubOrg`, so `current_sub_org()` is never set yet when it executes. This matters once `CanonicalHost`/`RedirectToCanonicalDomain` are taught about suborg hosts (SP1 spec §5.3): if a suborg's nested host is ever compared against the *tenant's own* canonical-custom-domain logic in `RedirectToCanonicalDomain::canonicalCustomHost()` (`app/Http/Middleware/RedirectToCanonicalDomain.php:116-139`, which only looks at `is_primary` rows — suborg nested-host rows must never be `is_primary`, so this is naturally safe *today*), any future per-suborg redirect logic needs suborg context available at that point.

**Design:** move `IdentifySubOrg::class` out of the `appendToGroup('web', …)` call and into the `prependToGroup('web', …)` list, positioned right after `InitializeTenancyForWebRequests` and before `RedirectToCanonicalDomain`/`EnsureTenantNotSuspended`:

```php
$middleware->prependToGroup('web', [
    SetCentralUrlDefaults::class,
    InitializeTenancyForWebRequests::class,
    IdentifySubOrg::class,           // moved here (was appended)
    RedirectToCanonicalDomain::class,
    EnsureTenantNotSuspended::class,
]);
$middleware->appendToGroup('web', [
    SetLocaleFromCookie::class,
    InjectThemeVariables::class,
    EnsureSessionTenantMatches::class,
]);
```
`IdentifySubOrg` doesn't depend on either of those two running first (it only needs `tenant()` to be resolved, which `InitializeTenancyForWebRequests` already guarantees), so this reorder is safe.

Then extend `CanonicalHost` with a suborg-aware accessor, additive (no change to `hostFor()`'s existing dot-heuristic, which stays exactly as-is for tenant-level canonical URLs):

```php
// app/Support/Domains/CanonicalHost.php — new method
public static function hostForSubOrg(SubOrg $subOrg, string $tenantId, string $baseDomain): ?string
{
    $row = Domain::query()
        ->where('tenant_id', $tenantId)
        ->where('sub_org_id', $subOrg->id)
        ->first();

    return $row?->domain; // the literal registered full host, or null if not yet registered
}
```
Consumers (notification deep-links, SDUI/HomeFeed URL building) call this when `current_sub_org()` is set, falling back to `CanonicalHost::hostFor()` when it isn't — this is a Phase B/D-adjacent wiring concern, out of scope for the routing/TLS/staging work itself, but the extension point is captured here per SP1 spec §5.1's explicit ask ("CanonicalHost extended so a suborg advertises its own nested host").

---

## 2. Reserved-label collision guard

### 2.1 Current state

- **`SubOrgForm`** (`app/Livewire/Admin/SubOrgs/SubOrgForm.php:35, 123-129`) already guards **one direction, partially**: a new suborg slug is rejected if it equals `app`/`admin`/`superadmin` or **the current parent tenant's own slug** (`tenant()?->slug`). It does **not** check against any *other* tenant's slug, nor against any *other* tenant's existing suborg slugs.
- **`TenantForm`** (`app/Livewire/Superadmin/Tenants/TenantForm.php:69-95`) has **no reserved-word check at all** — `rules()` only enforces `alpha_dash:ascii` + DB-uniqueness within `central.tenants`. A superadmin could today create a tenant literally named `app`, `admin`, or `superadmin`, which would collide with the reserved central hosts (`TENANCY_CENTRAL_DOMAINS=fewaoms.com,app.fewaoms.com,admin.fewaoms.com,superadmin.fewaoms.com`, confirmed live) — a **pre-existing gap**, not introduced by suborgs, but the natural place to close it while adding the suborg-direction check.

### 2.2 Why this matters concretely (not just hygiene)

Per §1.3, nested-host resolution is now **exact-full-host-first**, which by itself is unambiguous. The guard is defense-in-depth against the *fallback* path: if a nested host's full-host `domains` row is ever missing (mid-provisioning race, accidental deletion, cache staleness), the request falls through to stancl's **unmodified leftmost-label matcher** — which, for `uae.sotest.fewaoms.com`, resolves tenant slug `uae`. If a **live top-level tenant with slug `uae` happens to exist**, the request would **silently resolve to the wrong tenant** instead of cleanly 404ing — a cross-tenant data-leak class of bug matching the shape of the 2026-05-14 incident (`docs/superpowers/notes/...cross_tenant_incident` per project memory). The guard eliminates that failure mode by construction: if no tenant can ever have a slug equal to a live suborg's first label (and vice versa), the fallback path's worst case is a clean 404, never a wrong-tenant resolution.

### 2.3 Design: check against the central `domains` registry, not per-tenant DBs

Suborg rows live in **per-tenant databases** (`sub_orgs` table), so a naive "does any suborg anywhere have this slug" check would require iterating every tenant DB that has the `suborgs` module installed — expensive and awkward from a central (superadmin) context creating a brand-new tenant. **Avoid that entirely**: per §1.4, every *live, routable* suborg host is registered as a full-host row in the **central** `domains` table with a non-null `sub_org_id`. That means the central `domains` table is already the authoritative, cheap, single-query index of "every suborg slug currently in use platform-wide" — extract the first label of each such row.

```php
// app/Support/SubOrgs/ReservedLabelGuard.php (new)
namespace App\Support\SubOrgs;

use App\Models\Domain;
use App\Models\Tenant;
use Illuminate\Support\Str;

class ReservedLabelGuard
{
    /** Static, framework-level reserved words (mirrors SubOrgForm::RESERVED_SLUGS). */
    public const RESERVED_WORDS = ['app', 'admin', 'superadmin'];

    /** Every first-label of every currently-registered nested sub-org host, platform-wide. */
    public static function suborgLabelsInUse(): array
    {
        return Domain::query()
            ->whereNotNull('sub_org_id')
            ->pluck('domain')
            ->map(fn (string $domain) => Str::lower(explode('.', $domain)[0]))
            ->unique()
            ->values()
            ->all();
    }

    public static function tenantSlugCollidesWithSuborg(string $slug): bool
    {
        return in_array(Str::lower($slug), self::suborgLabelsInUse(), true);
    }

    public static function suborgSlugCollidesWithTenant(string $slug): bool
    {
        return in_array(Str::lower($slug), self::RESERVED_WORDS, true)
            || Tenant::query()->whereRaw('LOWER(slug) = ?', [Str::lower($slug)])->exists();
    }
}
```

**`TenantForm::rules()`** (`:79-94`) — add a closure rule on `slug`:
```php
'slug' => ['required', 'string', 'max:100', 'alpha_dash:ascii', $slugRule, $idRule,
    function (string $attribute, string $value, \Closure $fail): void {
        if (\App\Support\SubOrgs\ReservedLabelGuard::tenantSlugCollidesWithSuborg($value)) {
            $fail(__('A sub-organization already uses this label on another tenant.'));
        }
    },
],
```

**`SubOrgForm::isReservedSlug()`** (`:123-129`) — extend to also check globally, not just the current tenant:
```php
private function isReservedSlug(string $slug): bool
{
    $parentSlug = tenant()?->slug;
    $reserved = array_merge(self::RESERVED_SLUGS, array_filter([$parentSlug !== null ? strtolower($parentSlug) : null]));

    return in_array(strtolower($slug), $reserved, true)
        || \App\Support\SubOrgs\ReservedLabelGuard::suborgSlugCollidesWithTenant($slug);
}
```
(`suborgSlugCollidesWithTenant()` already covers the reserved-words + any-tenant-slug case; the existing local checks stay for clarity/backwards-compat with existing tests.)

**Completeness dependency:** this guard is only as good as the central `domains` registry being complete. Recommend Phase D also add a `SubOrgObserver::created()` hook (alongside the existing `creating()` cap-check in `app/Observers/SubOrgObserver.php:21-31`) that **immediately** creates the corresponding central `domains` row (`tenant_id`, `sub_org_id`, `domain = "{$subOrg->slug}.{$tenant->slug}.{$baseDomain}"`) at suborg-creation time — decoupling "the guard is airtight" from "an operator remembered to register the host." TLS for that host is a separate, async concern (Phase E); the row existing early is what makes both the guard and `IdentifySubOrg` correct immediately.

---

## 3. Wildcard TLS for `*.sotest.fewaoms.com`

All of the following was verified **read-only** against `vps_main` (`fewa-c1`, `37.60.244.220`) over SSH as user `fewa`.

### 3.1 Evidence gathered

**DNS already covers arbitrary depth — no DNS change needed.**
```
$ dig +short totally-random-test-label-xyz123.another-random-label-abc456.fewaoms.com A
37.60.244.220
```
A random, never-configured 2-level label resolves to the VPS IP — Cloudflare's `*.fewaoms.com` DNS-only wildcard record already matches nested labels (confirms P0 spec §11's claim, independently verified here).

**nginx already routes nested hosts — but presents the wrong certificate.**
```
$ curl -sk -H "Host: uae.sotest.fewaoms.com" https://37.60.244.220/ -o /dev/null -w "http_code=%{http_code}\n"
http_code=404   # nginx proxied it; the app 404'd (today's tenant-resolution bug, §1)

$ echo | openssl s_client -connect 37.60.244.220:443 -servername uae.sotest.fewaoms.com 2>/dev/null | openssl x509 -noout -subject -ext subjectAltName
subject=CN = fewaoms.com
X509v3 Subject Alternative Name:
    DNS:fewaoms.com, DNS:*.fewaoms.com
```
nginx's existing `server_name fewaoms.com *.fewaoms.com;` block (`/etc/nginx/sites-available/fewaoms.conf`, confirmed via `cat`) matches nested hosts for SNI selection too (nginx's `*.` wildcard is multi-level per its own docs), but the certificate it presents only has `fewaoms.com`/`*.fewaoms.com` in its SAN — which is a **single-label** wildcard per X.509/RFC 6125 browser matching rules. A real browser hitting `uae.sotest.fewaoms.com` would show a certificate-hostname-mismatch warning even after Task 1 is fixed. **This is the actual, confirmed reason a dedicated cert is required** — not routing.

**The existing wildcard cert setup (`docs/50-ops/custom-domains.md` + live inspection):**
- `~/.acme.sh/fewaoms.com_ecc/fewaoms.com.conf`: `Le_Domain='fewaoms.com'`, `Le_Alt='*.fewaoms.com'`, `Le_Webroot='dns_cf'` (i.e. DNS-01 via the `dns_cf` acme.sh provider), `Le_API='https://acme.zerossl.com/v2/DV90'` (ZeroSSL, not Let's Encrypt), installed to `Le_RealFullChainPath='/etc/ssl/fewaoms/fewaoms.com.pem'` / `Le_RealKeyPath='/etc/ssl/fewaoms/fewaoms.com.key'`, `Le_ReloadCmd` = base64 for `sudo systemctl reload nginx`.
- `~/.acme.sh/account.conf` has `SAVED_CF_Token=` / `SAVED_CF_Account_ID=` populated (values not read/printed) — acme.sh **automatically reuses these** for any future `--dns dns_cf` issuance in the same account; **no new Cloudflare credentials need to be supplied** for `*.sotest.fewaoms.com`.
- Renewal: `crontab -l` → `7 20 * * * "/home/fewa/.acme.sh"/acme.sh --cron --home "/home/fewa/.acme.sh"` (daily, renews all managed certs automatically — the new one included, once issued, no separate cron entry needed).
- `/etc/ssl/fewaoms/` and `/etc/ssl/custom-domains/` are both `fewa:fewa`-owned directories, but their **parent `/etc/ssl` is `root:root` `755`** — `fewa` cannot create a new top-level directory there without one-time root help (confirmed: `sudo -n true` → "a password is required"; `sudo -l` shows `fewa` has full `(ALL:ALL) ALL` access but password-gated, plus the existing narrow `NOPASSWD` rules scoped only to the custom-domain script/paths — nothing yet for a new `/etc/ssl/fewaoms-suborgs/` path).
- Docker: `fewaoms-app` (Laravel), `fewaoms-web` (nginx:alpine, container-internal), `fewaoms-mysql`, `fewaoms-redis` all confirmed running; host nginx proxies to `127.0.0.1:8094` exactly as documented.

### 3.2 Design: one dedicated `*.sotest.fewaoms.com` cert + a more-specific nginx block

Mirrors the existing wildcard exactly, scoped one level deeper, as its own cert/vhost pair (custom-domain-style, not folded into the existing `fewaoms.conf`).

**One-time root step (operator, interactive sudo — same shape as the existing custom-domain one-time setup in `docs/50-ops/custom-domains.md`):**
```bash
sudo mkdir -p /etc/ssl/fewaoms-suborgs
sudo chown fewa:fewa /etc/ssl/fewaoms-suborgs
```

**Issue + install the cert (as `fewa`, no new Cloudflare creds needed):**
```bash
~/.acme.sh/acme.sh --issue --dns dns_cf \
    -d "sotest.fewaoms.com" -d "*.sotest.fewaoms.com" \
    --keylength ec-256

~/.acme.sh/acme.sh --install-cert -d "sotest.fewaoms.com" --ecc \
    --fullchain-file /etc/ssl/fewaoms-suborgs/sotest.fewaoms.com.pem \
    --key-file       /etc/ssl/fewaoms-suborgs/sotest.fewaoms.com.key \
    --reloadcmd      "sudo systemctl reload nginx"
```
(Exactly parallels the live `fewaoms.com_ecc` config — `--issue --dns dns_cf` for the parent + wildcard SAN, `--install-cert --ecc` with a reload hook. `dns_cf` needs no `--webroot`; DNS-01 doesn't require serving a challenge over HTTP.)

**nginx server block** — new file `/etc/nginx/sites-available/sotest-suborgs.conf`, more specific than the general `*.fewaoms.com` block so nginx's SNI/`server_name` matching selects it for anything ending in `.sotest.fewaoms.com` (nginx picks the longest/most-specific `server_name` match when multiple blocks could match):

```nginx
server {
    listen 80;
    listen [::]:80;
    server_name *.sotest.fewaoms.com;
    location /.well-known/acme-challenge/ { root /var/www/html; }
    location / { return 301 https://$host$request_uri; }
}

server {
    listen 443 ssl http2;
    listen [::]:443 ssl http2;
    server_name *.sotest.fewaoms.com;

    ssl_certificate     /etc/ssl/fewaoms-suborgs/sotest.fewaoms.com.pem;
    ssl_certificate_key /etc/ssl/fewaoms-suborgs/sotest.fewaoms.com.key;
    ssl_protocols TLSv1.2 TLSv1.3;
    ssl_ciphers HIGH:!aNULL:!MD5;
    ssl_prefer_server_ciphers on;
    ssl_session_cache shared:SSL_sotest_suborgs:10m;
    ssl_session_timeout 1d;

    add_header Strict-Transport-Security "max-age=31536000; includeSubDomains" always;
    add_header X-Content-Type-Options "nosniff" always;
    add_header X-Frame-Options "SAMEORIGIN" always;

    client_max_body_size 100M;
    server_tokens off;

    location / {
        proxy_pass http://127.0.0.1:8094;
        proxy_set_header Host $host;
        proxy_set_header X-Real-IP $remote_addr;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto $scheme;
        proxy_buffer_size 32k;
        proxy_buffers 16 16k;
        proxy_read_timeout 300s;
        proxy_send_timeout 300s;
    }
}
```
(Verbatim structure of the live `fewaoms.conf`'s HTTPS block, per `cat /etc/nginx/sites-available/fewaoms.conf` above — same proxy target/headers, just its own cert paths + `server_name`.)

**Enable + reload:**
```bash
sudo ln -sfn /etc/nginx/sites-available/sotest-suborgs.conf /etc/nginx/sites-enabled/sotest-suborgs.conf
sudo nginx -t && sudo systemctl reload nginx
```

### 3.3 What's automatable vs one-time (Phase E automation target)

Following the exact precedent of `deploy/custom-domain/provision-tls.sh` + `tls-watch.sh` (`docs/50-ops/custom-domains.md`), the P0/SP1 spec's §11 "Enable-suborgs-for-tenant step" can become a `deploy/custom-domain/provision-suborg-wildcard-tls.sh <tenant-slug>` script following the identical idempotent pattern (skip re-issue if cert valid >30d; only reload nginx if the vhost changed), triggered from a `ModuleStateService`/`ProvisionTenantJob`-style hook when a tenant's `suborgs` module is first enabled. For SP1 itself (`sotest` only, one throwaway tenant), running the four commands above manually is the pragmatic path — building the general automation is explicitly out of scope for the SP1 demo per the spec's phase breakdown, but the script would be a near-verbatim adaptation of `provision-tls.sh` (swap HTTP-01 webroot issuance for `--dns dns_cf`, and the per-domain paths for per-tenant `/etc/ssl/fewaoms-suborgs/<tenant>.fewaoms.com.*`). The one-time root step (§3.2's `mkdir`/`chown`) would need to run once per server, same as the existing custom-domain setup — could be folded into the same sudoers drop-in (`/etc/sudoers.d/fewaoms-custom-domain`) with a new line: `fewa ALL=(root) NOPASSWD: /usr/bin/mkdir -p /etc/ssl/fewaoms-suborgs/*` (and a `tee`/`ln` rule scoped to `sotest-suborgs.conf`-shaped filenames), mirroring the existing narrow-scope entries exactly.

---

## 4. `sotest` provisioning + teardown

### 4.1 Provisioning

1. **Create the tenant** via superadmin `TenantForm` (`app/Livewire/Superadmin/Tenants/TenantForm.php:97-154`) — `slug=sotest`, any sector. This dispatches `ProvisionTenantJob` (`app/Jobs/ProvisionTenantJob.php`), which creates the tenant DB, migrates, seeds, creates the initial admin, and creates the primary `domains` row (`domain='sotest', is_primary=true`) — this is the **existing, unmodified path**, nothing suborg-specific here.
2. **Set `max_suborgs`** — **no superadmin UI field exists yet** (confirmed: `grep max_suborgs` across `app/Livewire` only hits the model cast + the `SubOrgObserver` comment, no form field). One-line fix via tinker:
   ```php
   \App\Models\Tenant::where('id', 'sotest')->update(['max_suborgs' => 5]);
   ```
   (`SubOrgObserver::creating()`, `app/Observers/SubOrgObserver.php:21-31`, throws `SubOrgLimitExceededException` at `existing >= cap`; default cap is 0, so this step is mandatory or suborg creation fails immediately.)
3. **Enable the `suborgs` module for `sotest`** — either via the tenant's own App Store (`App\Livewire\Admin\AppStorePage`, since `config/modules.php:615-631` sets `default_sectors => ['*']` so it's available regardless of sector), or directly:
   ```php
   app(\App\Services\Modules\ModuleStateService::class)->setInstalled($tenant, 'suborgs', true, $byAdminUserId);
   ```
4. **Create suborgs UAE + Japan** via `SubOrgForm` (`app/Livewire/Admin/SubOrgs/SubOrgForm.php`) logged in as `sotest`'s admin — `slug=uae`/`japan`. (Post-Phase-D, per §2.3's recommended `SubOrgObserver::created()` hook, this **automatically** creates the two central `domains` rows with the correct `tenant_id`/`sub_org_id`.)
5. **If that observer hook isn't built yet, register the two nested hosts manually** (central connection):
   ```php
   \App\Models\Domain::create([
       'domain' => 'uae.sotest.fewaoms.com',
       'tenant_id' => 'sotest',
       'sub_org_id' => $uaeSubOrgId,   // App\Models\SubOrg::where('slug','uae')->value('id'), run inside $tenant->run(...)
       'is_primary' => false,
       'is_verified' => true,
       'ssl_status' => 'active',        // set once §3's cert is live; 'pending' until then
   ]);
   // repeat for japan.sotest.fewaoms.com
   ```
6. **Issue the wildcard cert + nginx block** — §3.2's four commands, then flip the two rows' `ssl_status` to `active` directly: `Domain::whereIn('domain', ['uae.sotest.fewaoms.com', 'japan.sotest.fewaoms.com'])->update(['ssl_status' => 'active'])`.

   **Important, verified gotcha:** `ListPendingTlsDomainsCommand` (`app/Console/Commands/ListPendingTlsDomainsCommand.php:36-41`) selects `is_verified=true AND ssl_status != 'active' AND domain LIKE '%.%'` with **no `sub_org_id` exclusion** — a nested suborg host row (which does contain dots) sitting at `is_verified=true, ssl_status='pending'` would be picked up by the existing `tls-watch.sh` cron (runs **every minute**, confirmed via `crontab -l`) and handed to `provision-tls.sh`, which would attempt a **per-domain HTTP-01** issuance for `uae.sotest.fewaoms.com` specifically — the wrong mechanism (redundant with, and racing against, the wildcard cert from §3.2), even though it happens to be served by the same catch-all `:80` ACME block so it likely wouldn't outright fail. **Recommend Phase D/E add `->whereNull('sub_org_id')` to that query** (one-line change) so the two TLS pipelines (per-parent-tenant wildcard vs per-custom-domain HTTP-01) stay cleanly separated, and register suborg `domains` rows with `is_verified=true, ssl_status='active'` set together in the same write once §3.2's cert is confirmed live (never leave them sitting in `'pending'`, to avoid the race entirely regardless of the query fix).
7. **Seed content** (master + UAE-only + Japan-only news/notice) — depends on Phase A/B's content-gate work landing first; not an infra concern.
8. **Verify** — browser + `curl -H "Host: uae.sotest.fewaoms.com"` against the real HTTPS endpoint once DNS/TLS/routing (§1/§3) are live; confirm `japan.sotest.fewaoms.com` and the master host each show the right slice per SP1 spec §8 step 5.

### 4.2 Teardown (rollback drill, then full removal)

1. **Rollback drill first** (SP1 spec §8 step 6) — disable the module:
   ```php
   app(\App\Services\Modules\ModuleStateService::class)->setInstalled($tenant, 'suborgs', false, $byAdminUserId);
   ```
   Confirm `uae.sotest.fewaoms.com` (and the master host) revert to plain-tenant behavior with no suborg content leaking — **this assertion depends on the §1.4 module-off short-circuit landing in `IdentifySubOrg`**; without it, the nested host would still resolve a suborg context even with the module off, since the `sub_orgs`/`domains` rows still exist at this point in the drill.
2. **Delete the two `SubOrg` rows** (UAE/Japan) — `SubOrg::query()->withoutGlobalScopes()->find($id)->forceDelete()` (or soft-delete then force-delete; `SubOrgObserver`'s cap-check only counts non-trashed rows per its docblock, so a soft-delete alone already frees the slot).
3. **Revoke + remove the TLS cert:**
   ```bash
   ~/.acme.sh/acme.sh --revoke -d "sotest.fewaoms.com" --ecc   # best-effort; ZeroSSL revocation support varies, not load-bearing
   ~/.acme.sh/acme.sh --remove -d "sotest.fewaoms.com" --ecc   # stops future renewal / --cron from touching it
   rm -rf /etc/ssl/fewaoms-suborgs/sotest.fewaoms.com.pem /etc/ssl/fewaoms-suborgs/sotest.fewaoms.com.key
   rm -rf ~/.acme.sh/sotest.fewaoms.com_ecc
   ```
4. **Remove the nginx block:**
   ```bash
   sudo rm -f /etc/nginx/sites-enabled/sotest-suborgs.conf /etc/nginx/sites-available/sotest-suborgs.conf
   sudo nginx -t && sudo systemctl reload nginx
   ```
5. **Delete the tenant entirely** — mark for immediate deletion and purge now rather than waiting the normal 30-day grace window (`app/Livewire/Superadmin/Tenants/TenantDetail.php:1122-1131` sets `deletion_scheduled_at = now()->addDays(30)`; for a throwaway demo tenant, back-date it):
   ```php
   \App\Models\Tenant::where('id', 'sotest')->update([
       'status' => 'pending_deletion',
       'deletion_scheduled_at' => now(),
   ]);
   ```
   ```bash
   php artisan tenants:purge-expired --force
   ```
   `PurgeExpiredTenants` (`app/Console/Commands/PurgeExpiredTenants.php:106-158`) drops the tenant database, tenant storage directory, and — importantly — **`$tenant->domains()->delete()`** (`:151`), which removes the `sotest` primary row **and both nested `uae.sotest.fewaoms.com`/`japan.sotest.fewaoms.com` rows in one step**, satisfying "delete `domains` rows" automatically. No separate domains-row cleanup needed if this command is used.

---

## 5. Summary — files to add/modify per phase

| Phase | New files | Modified files |
|---|---|---|
| **D** — nested-host routing | `app/Http/Middleware/InitializeTenancyByNestedHost.php`, `app/Support/SubOrgs/ReservedLabelGuard.php` | `routes/tenant.php` (2 middleware arrays), `app/Http/Middleware/InitializeTenancyForWebRequests.php`, `app/Providers/TenancyServiceProvider.php` (`makeTenancyMiddlewarePriority`), `bootstrap/app.php` (move `IdentifySubOrg` earlier), `app/Http/Middleware/IdentifySubOrg.php` (module-off short-circuit), `app/Support/Domains/CanonicalHost.php` (add `hostForSubOrg`), `app/Livewire/Superadmin/Tenants/TenantForm.php`, `app/Livewire/Admin/SubOrgs/SubOrgForm.php`, `app/Observers/SubOrgObserver.php` (auto-register central `domains` row on suborg create) |
| **E** — wildcard TLS + nginx | `deploy/custom-domain/provision-suborg-wildcard-tls.sh` (future general automation; not required for the SP1 demo itself), `/etc/nginx/sites-available/sotest-suborgs.conf` (VPS, not repo) | `/etc/sudoers.d/fewaoms-custom-domain` (VPS, one new NOPASSWD line if automating), `app/Console/Commands/ListPendingTlsDomainsCommand.php` (add `->whereNull('sub_org_id')` so the custom-domain HTTP-01 poller never touches suborg nested hosts) |
| **F** — `sotest` staging | none (operational steps only) | central `domains` rows (2), `tenants.max_suborgs`, `tenant_module` pivot for `sotest` |

## 6. Open items / risks carried forward

- **Module-off short-circuit in `IdentifySubOrg`** (§1.4) is load-bearing for the rollback drill (SP1 spec §8 step 6) and should not slip past Phase D.
- **`SubOrgObserver::created()` auto-registering the central `domains` row** (§2.3/§4.1 step 4) removes a manual step from both provisioning and the reserved-label guard's completeness — recommended but not strictly required if the manual `Domain::create()` fallback (§4.1 step 5) is used instead.
- **No superadmin UI for `max_suborgs` or module-enable-per-tenant exists yet** — fine for the `sotest` throwaway demo (tinker/direct calls), but worth flagging as a real gap if suborgs is expected to onboard non-technical operators before SP2/SP3.
- **acme.sh `--revoke` against ZeroSSL** is best-effort in the teardown recipe — not all ACME CAs support/require it; `--remove` (stop local tracking/renewal) is the load-bearing step.
