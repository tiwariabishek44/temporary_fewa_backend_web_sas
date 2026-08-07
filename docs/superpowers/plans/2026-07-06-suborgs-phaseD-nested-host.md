# Sub-Orgs SP1 — Phase D Implementation Plan: Nested-Host Routing + Reserved-Label Guard + API-Group Wiring

- **Date:** 2026-07-06
- **Scope:** Phase D only (the code that *activates* real sub-org viewers on nested hosts). READ-ONLY planning; no repo code changed.
- **Builds on:** P0 skeleton (`domains.sub_org_id`, `SubOrg`, `SubOrgContext`, `IdentifySubOrg`, `ResolveSubOrgFromHeader`, `SubOrgScope`) + SP1 spec §5 + the infra note (`docs/superpowers/notes/2026-07-05-sp1-infra-approach.md`, which already file-level-designs most of this).
- **Repo:** `web/` on `main`. Target worktree/branch per SP1: `feature/suborgs-sp1` (Phase D commits).

---

## 0. What Phase D delivers (definition of done)

After Phase D, a request to `uae.sotest.fewaoms.com` (web **or** `/api/*`):
1. boots the **parent tenant** `sotest` (not the leftmost label `uae`), and
2. sets the **UAE sub-org context**, on **both** the web and tenant-API middleware groups,
3. while a plain tenant subdomain (`ncda.fewaoms.com`), a verified custom domain (`club.example.org`), the apex/central hosts, and unknown hosts all behave **exactly as today** (custom = exact match, subdomain = leftmost label, unknown = clean 404, central = never hijacked),
4. it is **impossible to create** a tenant slug that collides with a live sub-org's first label, or a sub-org slug that collides with a tenant slug / reserved central label (defense-in-depth against wrong-tenant boot on the fallback path),
5. with the `suborgs` module **off**, the whole path is zero-cost and resolves **no** sub-org (rollback-drill-critical),
6. no new `/api/v1/*` routes → **no** `ApiEndpointDescriptionsSeeder` change; no new migrations → **no** schema-dump regen.

---

## 1. Verified current architecture (file:line)

- **`InitializeTenancyByDomain`** (`vendor/stancl/.../Middleware/InitializeTenancyByDomain.php`) resolves via `$request->getHost()` → `DomainTenantResolver` does an **exact** `where('domain', $host)` against `domains` (verified `.../Resolvers/DomainTenantResolver.php:32-43`). ⇒ Registering the **full literal host** `uae.sotest.fewaoms.com` as a `domains` row (`tenant_id='sotest'`, `sub_org_id=<uae>`) makes the exact-match resolver boot the correct parent tenant. This is the whole trick.
- **`InitializeTenancyByDomainOrSubdomain`** (stancl) routes to the **leftmost-label subdomain matcher** when `Str::endsWith($host, central_domains)` — for `uae.sotest.fewaoms.com` that returns `uae` (the bug). This stays as the **fallback** only.
- **Two call sites run the resolver for tenant-web traffic** (infra note §1.1–1.2, re-verified):
  - `app/Http/Middleware/InitializeTenancyForWebRequests.php:42` — prepended to the `web` group (`bootstrap/app.php:103`); **has** an `if (tenancy()->initialized) return $next()` guard (`:31`) + a central-host skip (`:38`). Runs **first**.
  - `routes/tenant.php:24` (web array) and `:31` (API array) — raw `InitializeTenancyByDomainOrSubdomain::class`, **no** already-initialized guard on the stancl side. The web copy runs **second** and today re-resolves + agrees; **if only the wrapper is patched, this second copy still runs the old leftmost logic** → must patch **both**.
  - The **API** path (`routes/tenant.php:29-38`) has **no** web-group wrapper — `routes/tenant.php`'s own copy is the **only** resolver there.
- **`IdentifySubOrg`** (`app/Http/Middleware/IdentifySubOrg.php`) runs **after** tenancy booted (appended to `web` group, `bootstrap/app.php:114-119`). It already: resets context, skips when `tenant()===null` (central), does an **exact full-host** `Domain::where('domain',$host)` lookup then a `hostWithoutBaseDomain()` label fallback, reads `sub_org_id`, loads `SubOrg::find()` from the tenant DB, 403/404s a suspended sub-org, else `SubOrgContext::set()`. **It is NOT wired into the API group** (that's Phase D §5.4) and **has no module-off short-circuit** (P1 follow-up in its own docblock `:50-55`).
- **`ResolveSubOrgFromHeader`** (`routes/tenant.php:37`, API array) — dev/test `X-Sub-Org` header hook; already module-gated (`Settings::isModuleEnabled('suborgs')`). Phase D adds real host resolution *alongside* it (header stays for tests).
- **`ReservedLabelGuard`** — does **not exist yet**. `SubOrgForm::isReservedSlug()` (`app/Livewire/Admin/SubOrgs/SubOrgForm.php:123-129`) guards only `app|admin|superadmin` + the **current** parent tenant's own slug. `TenantForm::rules()` (`app/Livewire/Superadmin/Tenants/TenantForm.php:79-94`) has **no** reserved-word check at all.
- **`SubOrgObserver`** (`app/Observers/SubOrgObserver.php`) has only `creating()` (cap check). **No `created()`** → sub-org creation does **not** register a central `domains` row today. The reserved-label guard's central-registry lookup depends on this being added.
- **No new migration needed:** `domains.sub_org_id` shipped in P0 (`database/migrations/2026_07_03_000001_add_sub_org_id_to_domains_table.php`); `domains.domain` has a global unique index.

---

## 2. Design — the nested-host resolver

### 2.1 `App\Http\Middleware\InitializeTenancyByNestedHost` (new)

A narrow, additive wrapper that tries **exact full-host match first**, falling back to stancl's unchanged leftmost-label behavior:

```php
final class InitializeTenancyByNestedHost
{
    public function __construct(
        protected InitializeTenancyByDomain $byDomain,                       // exact host match
        protected InitializeTenancyByDomainOrSubdomain $byDomainOrSubdomain, // today's behavior
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        // Idempotent: on the web path this runs twice (wrapper, then the
        // routes/tenant.php copy). Once tenancy is live, the 2nd pass no-ops
        // instead of re-querying — strictly better than today's double-resolve.
        if (tenancy()->initialized) {
            return $next($request);
        }

        // Domain targets stancl's CentralConnection, so this exact lookup is
        // correct even before tenancy is initialized.
        if (Domain::query()->where('domain', $request->getHost())->exists()) {
            return $this->byDomain->handle($request, $next);          // full-host row wins
        }

        return $this->byDomainOrSubdomain->handle($request, $next);   // subdomain/central/404 unchanged
    }
}
```

Behavior matrix (the routing contract this middleware must satisfy — one test each):

| Host | `domains` row | Resolves to | Path |
|---|---|---|---|
| `uae.sotest.fewaoms.com` | full-host row, `sub_org_id=uae` | tenant `sotest` | exact match (`byDomain`) |
| `club.example.org` (custom) | full-host row, `sub_org_id=null` | that tenant | exact match — **unchanged** (custom domains were already full-host rows) |
| `ncda.fewaoms.com` | bare label `ncda` | tenant `ncda` | fallback subdomain — **unchanged** |
| `fewaoms.com` / `app.fewaoms.com` (central) | none | central (skipped/PreventAccess) | fallback — **unchanged** |
| `typo.fewaoms.com` (unknown) | none | clean **404** (`TenantCouldNotBeIdentified` → render handler) | fallback — **unchanged** |
| `uae.sotest.fewaoms.com` with the full-host row **missing** (race/deleted) | none | leftmost label `uae` → **404 iff no tenant `uae` exists** (the guard guarantees it can't) | fallback |

The **only** hosts whose behavior changes are those with a full-host row that stancl's subdomain matcher would have mis-resolved — i.e. exactly the new nested sub-org rows. Custom domains already resolved via exact match, so they're untouched.

### 2.2 Wiring (both call sites + priority + API group)

1. `routes/tenant.php:24` (web array) & `:31` (API array) — replace `InitializeTenancyByDomainOrSubdomain::class` with `InitializeTenancyByNestedHost::class`.
2. `InitializeTenancyForWebRequests.php:42` — delegate to `InitializeTenancyByNestedHost` instead of `InitializeTenancyByDomainOrSubdomain`.
3. `TenancyServiceProvider::makeTenancyMiddlewareHighestPriority()` (`:188-197`) — add `InitializeTenancyByNestedHost::class` to the `$tenancyMiddleware` priority list (same slot as the OrSubdomain class) so the `routes/tenant.php` copy keeps its elevated priority intent.
4. `routes/tenant.php` **API array** (`:29-38`) — insert `IdentifySubOrg::class` immediately after `InitializeTenancyByNestedHost::class` (before `PreventAccessFromCentralDomains`/`dry-run`/`ResolveSubOrgFromHeader`). This is SP1 §5.4 + `IdentifySubOrg`'s own docblock deferral — today it never runs for `/api/*` at all.

### 2.3 `IdentifySubOrg` module-off short-circuit (rollback-drill-critical)

Add, right after the existing `tenant()===null` central guard (`IdentifySubOrg.php:56`):

```php
if (! Settings::isModuleEnabled('suborgs')) {
    return $next($request);   // strict zero-cost for every off tenant; SubOrgContext already cleared
}
```

This is the load-bearing bit for SP1 §8 step 6 ("disable the module, confirm everything reverts") — without it, `uae.sotest…` still sets sub-org context while the module is off, as long as the `sub_orgs`/`domains` rows exist. Keep the `SubOrgContext::clear()` at the top so the off-path returns a **clean master** context. (Entangles with `Settings::isModuleEnabled` + the RefreshTwoDatabases tenant-connection leak — see §6 dependency on Phase C.)

### 2.4 `CanonicalHost::hostForSubOrg()` + middleware ordering (secondary, SP1 §5.1/§1.5)

- Add an additive `CanonicalHost::hostForSubOrg(SubOrg $s, string $tenantId, string $baseDomain): ?string` returning the registered full host from `domains` (or null). `hostFor()`'s dot-heuristic is untouched.
- Move `IdentifySubOrg::class` from `appendToGroup('web', …)` into `prependToGroup('web', …)`, positioned **after** `InitializeTenancyForWebRequests` and **before** `RedirectToCanonicalDomain`/`EnsureTenantNotSuspended`, so `current_sub_org()` is available if/when redirect logic ever needs it. Safe because `IdentifySubOrg` only needs `tenant()` resolved (guaranteed by `InitializeTenancyForWebRequests`), and `EnsureSessionTenantMatches` still runs after `StartSession`. **Lower priority / higher regression surface** — gate behind its own green regression run; can defer to a follow-up if it destabilizes.

### 2.5 `ListPendingTlsDomainsCommand` boundary fix (ops hygiene, Phase D/E seam)

Add `->whereNull('sub_org_id')` to the pending-TLS query (`app/Console/Commands/ListPendingTlsDomainsCommand.php:36-41`) so the per-custom-domain HTTP-01 poller (`tls-watch.sh`, every minute) never picks up a nested sub-org host (served by the per-tenant **wildcard** cert in Phase E). Keeps the two TLS pipelines cleanly separated.

---

## 3. Design — the reserved-label collision guard (security-critical)

### 3.1 The exact cross-tenant failure it prevents

**Setup:** tenant `acme` has sub-org `uae` → nested host `uae.acme.fewaoms.com` registered as a full-host `domains` row.

**Attack/accident:** a superadmin later creates a **new top-level tenant** with slug `uae` (primary domain = bare label `uae`, its own tenant DB `tenantuae`).

**Failure trigger:** the full-host row for `uae.acme.fewaoms.com` goes **missing** — mid-provisioning race, accidental delete, or cache staleness. The nested resolver's exact-match misses → **fallback** to stancl's leftmost-label matcher → `explode('.')[0] = 'uae'` → `DomainTenantResolver` matches the bare-label row `domain='uae'` → **boots tenant `uae`'s database** for a request aimed at `acme`'s sub-org host. A visitor of `acme`'s UAE branch is silently served **another tenant's data** — the 2026-05-14 cross-tenant-incident failure class.

**Reverse direction:** tenant `uae` already exists; someone creates sub-org `uae` under `acme` → same collision, same fallback hazard.

**Guard invariant (defense-in-depth):** *no tenant slug may equal a live sub-org's first label, and no sub-org slug may equal any tenant slug or reserved central label.* With this invariant, the fallback path's worst case is a clean **404**, never a wrong-tenant boot. (Exact-match-first already makes the happy path unambiguous; the guard secures the degraded path.)

### 3.2 `App\Support\SubOrgs\ReservedLabelGuard` (new) — central-registry lookup

Sub-org rows live in **per-tenant DBs**, so a "does any sub-org anywhere have this slug" check would need to iterate every tenant DB — expensive/awkward from the central superadmin context that creates tenants. Instead, use the **central `domains` table** as the authoritative, single-query index of every *live, routable* sub-org label (each registered as a full-host row with non-null `sub_org_id`, per §4):

```php
class ReservedLabelGuard
{
    public const RESERVED_WORDS = ['app', 'admin', 'superadmin']; // == central host labels

    /** First label of every registered nested sub-org host, platform-wide (central, one query). */
    public static function suborgLabelsInUse(): array
    {
        return Domain::query()->whereNotNull('sub_org_id')->pluck('domain')
            ->map(fn (string $d) => Str::lower(explode('.', $d)[0]))->unique()->values()->all();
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

**Completeness dependency (load-bearing):** the guard is only airtight if the central `domains` registry is complete. So Phase D **must** add `SubOrgObserver::created()` to register the nested host at sub-org-create time (§4). No backfill needed — suborgs is not live anywhere except the throwaway `sotest`.

### 3.3 Wiring

- `TenantForm::rules()` — closure rule on `slug` failing with `tenantSlugCollidesWithSuborg($value)` (+ this closes the pre-existing gap where a tenant could be named `app`/`admin`/`superadmin`; fold reserved-words in here too).
- `SubOrgForm::isReservedSlug()` — `|| ReservedLabelGuard::suborgSlugCollidesWithTenant($slug)` (keep existing local checks for backward-compat with P0 tests).

---

## 4. `SubOrgObserver::created()` — auto-register the central `domains` row

New `created(SubOrg $subOrg)`:
```php
$base = (string) config('app.domain');
Domain::create([
    'tenant_id'   => tenant()->getTenantKey(),
    'domain'      => "{$subOrg->slug}.".tenant()->slug.".{$base}",
    'sub_org_id'  => $subOrg->id,
    'is_primary'  => false,          // MUST be false — never canonical (RedirectToCanonicalDomain only looks at is_primary)
    'is_verified' => true,
    'ssl_status'  => 'active',       // Phase D: 'pending' until Phase E cert; set 'active' together with the cert to avoid the tls-watch race (§2.5)
]);
```
- Decouples "guard is airtight" and "`IdentifySubOrg` finds the row" from "an operator remembered to register the host."
- Also add sub-org **hard-delete** cleanup (remove the row) so a deleted sub-org's label frees up — but note `Domain` is central and `SubOrg` is tenant-DB; the observer's `deleted()`/`forceDeleted()` can `Domain::where('sub_org_id', $s->id)->where('tenant_id', tenant()->getTenantKey())->delete()`. (Optional in D; note it.)
- `TLS: ssl_status` — for the SP1 `sotest` demo, set the row `active` in the same write as the Phase E cert going live (never leave it `pending`, per §2.5).

---

## 5. TDD task plan (numbered; test-first)

> Ordering: **Phase C (test-isolation trait fix) should land first** (SP1 §10) so the feature/HTTP tests below are order-independent and the `Settings::isModuleEnabled` module-off test is stable. If C slips, use the existing `DB::table('sub_orgs')->delete()` cleanup idiom (see `IdentifySubOrgMiddlewareTest`) as the fallback.

### D1 — Nested-host resolver middleware
- **New:** `app/Http/Middleware/InitializeTenancyByNestedHost.php`.
- **Test (new):** `tests/Feature/SubOrgs/InitializeTenancyByNestedHostTest.php` (use `CreatesTenant` + `RefreshTwoDatabases`). Assert, per §2.1 matrix, that after the middleware runs `tenant()?->id` is the expected tenant:
  - full-host sub-org row → parent tenant booted (`sotest`, not `uae`);
  - custom-domain full-host row → that tenant (regression, unchanged);
  - bare-label subdomain → that tenant (regression, unchanged);
  - unknown host → throws `TenantCouldNotBeIdentifiedException` (clean-404 source);
  - **idempotency:** calling twice for the same nested host leaves the same tenant and doesn't throw.
- **DoD:** all rows of the matrix green; no change to custom/subdomain/central resolution.

### D2 — Wire the resolver into both web call sites + priority
- **Edit:** `routes/tenant.php` (web array `:24`), `InitializeTenancyForWebRequests.php:42`, `TenancyServiceProvider.php:188-197`.
- **Test (new):** `tests/Feature/SubOrgs/NestedHostRoutingTest.php` — **full HTTP** via `$this->get('http://uae.sotest.fewaoms.com/')` (Laravel sets Host from URL; no TLS needed):
  - nested host renders as tenant `sotest` (assert a tenant-scoped marker / 200);
  - **regression:** `ncda.fewaoms.com` subdomain still resolves; central host (`fewaoms.com`) still 200 and un-hijacked; unknown host → 404 `errors.tenant-not-found`.
  - **critical:** prove the **second, unpatched call site would throw** — i.e. a test that fails if only the wrapper is patched (hit a route that goes through `routes/tenant.php`'s copy and assert no `TenantCouldNotBeIdentified`).
- **DoD:** nested host boots parent tenant end-to-end through the real pipeline; no routing regressions.

### D3 — `IdentifySubOrg` in the tenant-API group
- **Edit:** `routes/tenant.php` API array (`:29-38`) — add `IdentifySubOrg::class` after the resolver.
- **Test (new):** `tests/Feature/SubOrgs/ApiNestedHostSubOrgTest.php`:
  - `GET http://uae.sotest.fewaoms.com/api/v1/<a public list route>` with module on → `current_sub_org()` resolves to `uae` during the request (assert via a scoped payload difference, or a lightweight route/closure asserting context);
  - master API host → context null;
  - `X-Sub-Org` header path still works (no regression to `ResolveSubOrgFromHeader`).
- **API-tester sync:** **none** — no new `/api/v1/*` route added (middleware only). Note this explicitly in the PR.
- **DoD:** API group resolves sub-org from host; header hook intact.

### D4 — `IdentifySubOrg` module-off short-circuit + tenant()-booted guard
- **Edit:** `app/Http/Middleware/IdentifySubOrg.php` (add `Settings::isModuleEnabled('suborgs')` bail after the `tenant()===null` guard).
- **Test (add to `IdentifySubOrgMiddlewareTest`):**
  - **module OFF** + sub-org + full-host `domains` row present → `current_sub_org()` **null** (zero-cost / rollback-drill assertion);
  - **module ON** → resolves (existing tests still green);
  - central host (`tenant()===null`) → still short-circuits without touching `sub_orgs`.
- **DoD:** off tenants are strictly zero-cost and never resolve a sub-org.

### D5 — `ReservedLabelGuard` support class
- **New:** `app/Support/SubOrgs/ReservedLabelGuard.php`.
- **Test (new):** `tests/Unit/SubOrgs/ReservedLabelGuardTest.php` (central-only writes; `connectionsToTransact = [null,'central']`):
  - `suborgLabelsInUse()` extracts first labels from `domains` rows with non-null `sub_org_id`, lowercased/unique; ignores rows with null `sub_org_id`;
  - `tenantSlugCollidesWithSuborg('uae')` true when `uae.acme.fewaoms.com` registered, false otherwise; **case-insensitive** (`'UAE'`);
  - `suborgSlugCollidesWithTenant()` true for reserved words + any existing tenant slug (case-insensitive), false otherwise.
- **DoD:** guard predicates correct and cheap (single central query).

### D6 — Wire guard into `TenantForm` (tenant-create direction)
- **Edit:** `TenantForm::rules()` — closure rule on `slug`.
- **Test (new):** `tests/Feature/SubOrgs/TenantSlugCollisionGuardTest.php` (Livewire):
  - register `uae.acme.fewaoms.com` (sub-org label) → creating tenant slug `uae` → validation error, **no tenant/DB created**;
  - non-colliding slug → passes;
  - reserved words `app|admin|superadmin` → rejected (closes pre-existing gap).
- **DoD:** cannot mint a tenant that collides with a live sub-org label or central label.

### D7 — Wire guard into `SubOrgForm` (sub-org-create direction)
- **Edit:** `SubOrgForm::isReservedSlug()` — add `ReservedLabelGuard::suborgSlugCollidesWithTenant()`.
- **Test (new):** `tests/Feature/SubOrgs/SubOrgSlugCollisionGuardTest.php` (Livewire, tenant context):
  - existing OTHER tenant slug `uae` → creating sub-org `uae` rejected;
  - reserved word → rejected; parent's own slug → rejected (existing P0 behavior preserved);
  - unique slug → created.
- **DoD:** cannot mint a sub-org that collides with any tenant slug / reserved label.

### D8 — `SubOrgObserver::created()` auto-registers central `domains` row *(order BEFORE D6/D7 for guard completeness)*
- **Edit:** `app/Observers/SubOrgObserver.php` (add `created()`; optionally `deleted()`/`forceDeleted()` cleanup).
- **Test (new):** `tests/Feature/SubOrgs/SubOrgDomainAutoRegistrationTest.php`:
  - creating sub-org `uae` under tenant `acme` → central `domains` row `uae.acme.<app.domain>` exists with `tenant_id=acme`, `sub_org_id=<uae>`, `is_primary=false`;
  - the row makes `ReservedLabelGuard::suborgLabelsInUse()` include `uae` (ties D8→D6);
  - (if cleanup added) force-deleting the sub-org removes the row.
- **DoD:** every new sub-org is immediately routable + visible to the guard, with no manual step.

### D9 — Security regression: cross-tenant fallback cannot leak
- **Test (new):** `tests/Feature/SubOrgs/NestedHostCrossTenantSafetyTest.php` — the crown-jewel test:
  - **exact-match wins even when a colliding tenant exists:** create tenant `acme` + sub-org `uae` (full-host row) AND (bypassing the guard, direct insert) a tenant `uae`; request `http://uae.acme.fewaoms.com/` → boots **`acme`**, sub-org `uae` — never tenant `uae`;
  - **missing-row fallback fails safe:** delete the full-host row; with **no** tenant `uae` present, request `http://uae.acme.fewaoms.com/` → clean **404**, `current_sub_org()` null, no tenant `uae` booted (proves the guard's invariant is what keeps this a 404 not a wrong-tenant boot);
  - **central never hijacked:** `http://fewaoms.com/` and `http://superadmin.fewaoms.com/` unaffected by any sub-org row.
- **DoD:** documents and locks the failure mode the guard exists to prevent.

### D10 — (secondary) `CanonicalHost::hostForSubOrg()` + `IdentifySubOrg` prepend-ordering
- **Edit:** `CanonicalHost.php` (add method), `bootstrap/app.php` (move `IdentifySubOrg` to prepend group).
- **Test:** `tests/Unit/Support/Domains/CanonicalHostTest.php` (add `hostForSubOrg` cases) + a middleware-ordering regression asserting `EnsureSessionTenantMatches`/`RedirectToCanonicalDomain` still behave (existing CustomDomain + session tests stay green).
- **DoD:** sub-org can advertise its host; no ordering regression. *Split out / defer if it destabilizes.*

### D11 — (ops seam) `ListPendingTlsDomainsCommand` excludes sub-org rows
- **Edit:** add `->whereNull('sub_org_id')`.
- **Test (add to `tests/Feature/CustomDomain/ListPendingTlsCommandTest.php`):** a `sub_org_id`-bearing pending row is **not** listed; a normal custom-domain pending row still is.
- **DoD:** the HTTP-01 poller never touches wildcard-covered sub-org hosts.

---

## 6. Risks, dependencies, testability

### Risks (cross-tenant first)
1. **Wrong-tenant boot on the fallback path (cross-tenant leak)** — headline risk. Mitigated by exact-match-first (D1) + the reserved-label guard both directions (D5–D8) + the D9 regression. Guard completeness depends on D8's auto-registration (order D8 before D6/D7).
2. **Patching only one of the two web call sites** — the unguarded `routes/tenant.php` copy would still throw leftmost-label. D2 has an explicit test that fails if the second site is missed. **This is the #1 implementation footgun.**
3. **Central-host hijack / regression** — nested resolver must never grab `fewaoms.com`/`*.fewaoms.com` central hosts. It won't (no `domains` row → fallback → today's central handling), but D2/D9 assert it. Never redirect/blackout central.
4. **Idempotency / double-init** on the web path — new middleware short-circuits on `tenancy()->initialized` (D1 idempotency test).
5. **Module-off short-circuit entanglement** — `Settings::isModuleEnabled('suborgs')` (D4) touches the sector pivot + app_settings; historically flaky under the RefreshTwoDatabases tenant-connection leak → **depends on Phase C**.
6. **`IdentifySubOrg` prepend reordering (D10)** — higher regression surface (session/canonical middleware order); keep behind its own green run or defer.
7. **Migration fan-out** — **none** in Phase D (`domains.sub_org_id` already exists); **no schema-dump regen** for D.

### Dependencies
- **Phase C (test-isolation trait fix): strongly recommended FIRST** — makes D's feature/HTTP tests order-independent and stabilizes the D4 module-off test. Fallback: the `DB::table('sub_orgs')->delete()` idiom.
- **Phase A/B (content gate): NOT required to build or test D** — routing is orthogonal to content scoping. (A/B are needed for the *demo* content in Phase F, not for D's tests.)
- **P0 `domains.sub_org_id`** — already shipped.
- **API-tester sync** — no-op for D (no new routes).

### Testability without production TLS — **YES, fully**
- Phase D routing + guard are **completely testable in PHPUnit via Host headers**: Laravel's test client (`$this->get('http://uae.sotest.fewaoms.com/…')`) sets the `Host` header from the URL and runs the **entire** real middleware pipeline in-process — **no DNS, no TLS, no VPS**. The existing `tests/Feature/CustomDomain/*` suite already proves this exact pattern for host-based routing/redirects.
- **Phase E (wildcard `*.sotest.fewaoms.com` TLS) is NOT a prerequisite to test Phase D.** TLS/DNS only matter for a **live browser over HTTPS** on the VPS — that's Phase F's manual verify, not D's automated gate.
- **Local manual browser check (optional, no prod cert):** `nip.io` or `/etc/hosts` (`uae.sotest.fewaoms.com.<ip>.nip.io`) + `php artisan serve` + a central `domains` row + `CUSTOM_DOMAIN_FORCE_HTTPS=false` (per the `reference_run_tenant_site_locally` memory) exercises the full nested path over plain HTTP.

### Effort estimate
| Task | Size | Notes |
|---|---|---|
| D1 resolver + tests | S–M | small class, matrix of ~6 tests |
| D2 wiring (both sites) + HTTP tests | M | the footgun; needs the "second site" regression |
| D3 API-group wiring + tests | S | one-line array edit + tests |
| D4 module-off short-circuit + tests | S | small edit; Phase-C-sensitive |
| D5 guard class + unit tests | S | pure central-query logic |
| D6 TenantForm guard + Livewire test | S | closure rule |
| D7 SubOrgForm guard + Livewire test | S | one predicate |
| D8 observer auto-register + tests | S–M | load-bearing for the guard |
| D9 cross-tenant safety regression | M | multi-tenant setup, the crown jewel |
| D10 CanonicalHost + reorder (secondary) | S–M | defer-able |
| D11 TLS-poller exclusion | XS | one-liner + one test |

**Total: ~2–3 focused subagent sessions (~1.5–2.5 engineering-days)** incl. adversarial review + the security tests. Roster: 1 implementer + 1 adversarial reviewer (mandatory given cross-tenant surface) + optionally a browser-preview agent for the local nip.io check. No merge/deploy without the D9 + D2-footgun tests green and the review gate passed.

### Suggested build order
**Phase C** → D5 → D8 → D1 → D2 → D3 → D4 → D6 → D7 → D9 → D11 → (D10 optional). Rationale: guard predicates + auto-registration (D5/D8) before the form wiring that depends on them (D6/D7); resolver (D1) before its wiring (D2/D3); module-off (D4) once the resolver path is live; the cross-tenant regression (D9) last as the locking gate.
