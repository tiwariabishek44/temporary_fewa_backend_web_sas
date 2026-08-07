# Sub-Organizations ("Suborgs") — Design Spec

- **Date:** 2026-07-03
- **Status:** Approved design (pre-implementation)
- **Author:** Orchestrated design session (research agents: tenancy, content, infra, repo-topology)
- **Repo:** `fewaoms_web_saas` (`web/`) — Laravel 12 + Livewire 3 + stancl/tenancy v3 (DB-per-tenant)
- **Feeds:** an implementation plan (writing-plans) → phased delivery P0–P4

---

## 1. Problem & goal

Each tenant (organization) needs to run **sub-organizations ("suborgs" / branches)** — e.g. a federation with district branches, or a head-office with regional chapters. Each suborg gets:

- its **own subdomain** (nested `branch.parent.fewaoms.com`) and optionally its **own custom domain**;
- its **own CMS/content** (news, notices, events, pages, …) that it authors itself;
- participation in a **single, configurable content gate** that controls what flows **master → suborg**, **suborg → suborg**, and **suborg → master**, per module;
- **its own admins, roles and permissions**, scoped to that suborg;
- all of it **gated behind a `suborgs` module** that is **OFF by default** — when off, every existing tenant behaves **byte-identically to today**.

The reference is the older **`fngsgja`** app, which implemented suborgs as **shared-DB + `sub_org_id` columns + "master-scoped content" + an `EnsureSubOrgModuleEnabled` gate**. We adopt that model (Model A) deliberately, because it makes "master broadcasts to all branches" trivial and adds **zero new databases**.

### Non-goals (this spec)
- No billing/plan re-tiering ("gold/silver" was only a verbal reference — dropped).
- No move away from DB-per-tenant for the *parent* tenant; suborgs live *inside* the parent tenant DB.
- No per-suborg finance ledgers in v1 (T3 modules stay master-only until explicitly requested).
- No flat-subdomain scheme (product chose nested + custom domains).

---

## 2. Confirmed decisions (from the brainstorming session)

| # | Decision | Choice |
|---|---|---|
| D1 | Data-isolation model | **Model A** — shared parent-tenant DB + nullable `sub_org_id` (fngsgja-style). `NULL` = master-owned. |
| D2 | Subdomain shape | **Nested** `branch.parent.fewaoms.com` **+ custom-domain support** for suborgs. |
| D3 | Content gate granularity | **Policy matrix + per-item override.** Per `(module, direction)` default; individual items may narrow/widen within policy. |
| D4 | Module scope for suborgs | **Plan each module** (tiered, §7). Membership is suborg-scoped *if enabled*; content/CMS first. |
| D5 | Control model | **Master creates & governs; suborg self-runs its content.** |
| D6 | Superadmin limit | **`max_suborgs` per tenant only.** Suborgs inherit the tenant's enabled module set; master picks which each suborg runs. |
| D7 | Zero-impact when off | **Hard requirement** — structurally guaranteed, not best-effort (§8). |

---

## 3. Current architecture (baseline — what we build on)

Verified against the codebase. Key facts and anchor files:

- **Tenancy:** stancl/tenancy v3, **one MySQL DB per tenant**, DB name `tenant<slug>` (`config/tenancy.php:38-51`). Tenant `id` = slug = subdomain label = DB suffix (`app/Livewire/Superadmin/Tenants/TenantForm.php:113-123`). Central connection = `central`; central models set `protected $connection='central'`.
- **Domains:** central `domains` table (stancl `App\Models\Domain`). A platform subdomain is stored as a **bare label** (`ncda` → `ncda.fewaoms.com`); a custom domain is a full FQDN. Added at tenant creation (`TenantForm.php:126-131`). **No hierarchy anywhere** — `parent_id` exists only in unrelated taxonomies.
- **Host → tenant:** `InitializeTenancyByDomainOrSubdomain` + custom `app/Http/Middleware/InitializeTenancyForWebRequests.php`; `TenancyServiceProvider` swaps stancl's asset controller middleware because tenants are identified by **subdomain label**. **`app/Support/Domains/CanonicalHost.php`** is the single source of a tenant's canonical URL and uses a **dot heuristic** (`hostFor()` :48-66): no-dot ⇒ subdomain, has-dot ⇒ treated as custom FQDN. `RedirectToCanonicalDomain` enforces it.
- **Module system:** manifest `config/modules.php` → `App\Support\Modules\ModuleRegistry` → central pivots `sectors`, `module_sector`, `tenant_module` (canonical install state) + `app_settings.modules.*` (per-tenant-DB mirror). Single install path `App\Services\Modules\ModuleStateService::setInstalled()`. Request gate `app/Http/Middleware/CheckModuleEnabled.php` (alias `module:`) → `Settings::isModuleEnabled()` (`app/Support/Settings/Settings.php:183-210`) → 403 (API) / 404 (web). **Gating is sector-based, not plan-based** (the old "plan-gate 403 for unbilled tenants" bug is already fixed).
- **Module visibility fans out to three consumers that must agree:** routes (`module:` middleware in `routes/tenant-web.php`), admin sidebar/mobile grids (`app/Support/Navigation/AdminNavBuilder.php` — single source, do not fork), public nav/footer (`app/Support/Cms/MenuTree.php` + `NavLinkResolver.php`). Enabling a module does **not** grant its `<key>.*` permissions — those are seeded per module.
- **RBAC (custom, not spatie):** per-tenant `AdminUser` (`app/Models/AdminUser.php`) with `roles()` + direct `permissions()`; `hasPermission()` short-circuits `true` for the `superadmin` role (:77). Check path: `admin.permission:` middleware → `PermissionHelper::adminCan()`. Central `SuperadminUser` is separate (guard `superadmin`).
- **Content pipeline (author once, two renderers):**
  - Public Blade: `app/Support/Theme/PageSectionLayout.php` (`resolve($page)` merges code manifest `config/home_sections.php` with per-tenant overlay `theme.sections.{page}`), rendered by `resources/views/public/home.blade.php`.
  - Mobile: legacy `app/Services/Mobile/HomeFeedService.php` (fixed-shape, module-gated, cached via `TenantCache` + `versionHash()`), and **SDUI** `app/Services/Sdui/SduiComposer.php` + `SduiScreenController` — **SDUI layouts are central/shared** (`SduiLayout` `connection=central`), selected per tenant via `platform_settings['sdui.layout_key']`.
- **News/Notice flow (the reference):** admin Livewire (`app/Livewire/Admin/Cms/NoticeForm.php` etc.) → `NoticePublished` event → `SendNoticePublishedNotification` listener → **`app/Services/Notifications/NotificationDispatcher.php`** (channel bitmask IN_APP=1/PUSH=2/SMS=4/EMAIL=8, membership-gated) → `SendPush/Sms/EmailNotificationJob`; read via `/api/v1/notices` → `NoticeController` → `app/Services/PublicSite/NoticeBoard.php`; mobile deep-link via `notification_router.dart`.
- **Superadmin limits:** `Plan` (central) has `max_members/max_admins/max_storage_gb/…` but **only storage is runtime-enforced** (`app/Observers/TenantStorageObserver.php:61-70`). This is the pattern `max_suborgs` copies.
- **Provisioning engine:** `app/Jobs/ProvisionTenantJob.php` (async, instrumented, `$tenant->run()` context switch) — reusable for any "provision suborg assets" step.
- **Existing latent scaffolding to reuse:** chat `origin` = `head_office`/`branch` enum (`database/migrations/tenant/2026_04_21_140000_add_origin_and_write_mode_to_chats.php`); Alerts module `suborg.alerts.moderate` permissions + "master keys / per-sub-org overrides"; mobile `sub_orgs` feature scaffold (org picker, suspended-org screens, **master-broadcast badge**, sub-org selector) currently enabled only for `fgea`.

**fngsgja** is not code in this repo — it survives as the design doc `docs/superpowers/specs/2026-05-18-compliance-regulation-module-completion-design.md`, and the **`legal_documents` (Compliance) module is a 1:1 port of an fngsgja suborg module with `sub_org_id` stripped out** → it is the cleanest template to re-add scoping to first.

---

## 4. Data model (Model A)

### 4.1 New table — `sub_orgs` (tenant DB)
Lives in **each parent tenant's** database (tenant migration).

| Column | Type | Notes |
|---|---|---|
| `id` | bigint PK | |
| `slug` | string, unique | used in nested host label |
| `name_en`, `name_ne` | string | bilingual |
| `status` | enum(`active`,`suspended`) default `active` | suspended → public shows suspended screen (mobile scaffold already has it) |
| `sdui_layout_key` | string nullable | per-suborg SDUI layout; falls back to tenant's |
| `settings` | json nullable | theme overlay, colors, contact, logo path |
| `created_by` | fk admin_users nullable | |
| timestamps, softDeletes | | |

### 4.2 Scoping column — `sub_org_id` (nullable) on suborg-capable content tables
`NULL` = **master-owned**. Added as an **additive, nullable, indexed** column per T1/T2 table (see §7). No backfill; existing rows stay `NULL` (= master), preserving today's behavior.

### 4.3 Global scope — `App\Support\SubOrgs\SubOrgScope`
- Applied to every suborg-capable model (via a `BelongsToSubOrg` trait `booted()` hook).
- Reads `currentSubOrg()` (request singleton, §5) and the **`ContentSharingGate`** (§6) to build the `WHERE` clause:
  - **In a suborg context:** `sub_org_id = <current> OR sub_org_id IN (<shared-down/lateral owner ids resolved by the gate>) OR (sub_org_id IS NULL AND policy allows master→suborg)`.
  - **In master context (no current suborg):** master admin sees all (or filters by a chosen suborg in admin UI); public master site shows `sub_org_id IS NULL` + anything policy surfaces to master.
  - **When the `suborgs` module is OFF / no suborg rows:** scope is a **no-op** — returns rows exactly as an unscoped query does today.
- **Writers stamp `sub_org_id`** on create (from `currentSubOrg()`), analogous to how tenancy stamps the connection. A suborg admin's writes are auto-stamped; a master admin's writes default to `NULL` (master) unless they target a suborg.

### 4.4 Request context — `currentSubOrg()`
A request-scoped singleton (`app()->instance('currentSubOrg', SubOrg|null)`), set by `IdentifySubOrg` middleware (§5). Mirrors stancl's `tenant()` helper. `null` = master context.

---

## 5. Routing & host resolution (nested + custom domains)

### 5.1 Central host registry
Add a **nullable `sub_org_id`** column to the central `domains` table. One registry now maps `host → (tenant_id, sub_org_id?)`:
- `ncda` → (tenant `ncda`, suborg `NULL`) — master, unchanged.
- `ktm.ncda` (or full host `ktm.ncda.fewaoms.com`) → (tenant `ncda`, suborg `ktm`).
- `branch.example.org` (custom) → (tenant `ncda`, suborg `ktm`).

> `sub_orgs` rows live in the tenant DB but `domains.sub_org_id` is central — this is a soft reference (an int/slug), resolved *after* tenancy boots, exactly like `tenant_module` references tenants across the central boundary. No cross-DB FK.

### 5.2 `IdentifySubOrg` middleware (new)
Runs **after** tenancy initialization in the web + API middleware stacks:
1. Look up the **full request host** against `domains` (exact match) → obtain `sub_org_id`.
2. If present, `$subOrg = SubOrg::find($id)` **inside the now-booted tenant DB**; set `currentSubOrg`. If suspended → render suspended page (public) / 403 (admin) per policy.
3. If absent → master context (no-op), identical to today.

This **deliberately bypasses stancl's leftmost-label subdomain matcher**, which only matches one label and would misread `ktm.ncda.fewaoms.com`. We resolve the full host ourselves.

### 5.3 `CanonicalHost` + redirect
- Extend `CanonicalHost` so a suborg advertises **its own** canonical host (nested subdomain or its custom domain), not the parent's. The **dot heuristic must be replaced/augmented** for suborg hosts (a nested host has dots but is not a "custom domain") — resolve via the `domains` registry rather than counting dots.
- `RedirectToCanonicalDomain` updated to keep a suborg on its canonical host.
- **Reserved-label blocklist:** `app`, `admin`, `superadmin` (central domains) + the parent tenant's own label must be rejected as suborg slugs.

### 5.4 Server/TLS (see §11)
Nested hosts need a per-parent `*.<tenant>.fewaoms.com` wildcard cert; suborg custom domains reuse the existing HTTP-01 flow. Automated as provisioning steps.

---

## 6. The single content gate (policy matrix + per-item override)

### 6.1 Policy matrix — `sub_org_sharing_policies` (tenant DB)
Rows: `(module_key, direction, mode)`.
- `direction` ∈ { `master_to_suborg`, `suborg_to_suborg`, `suborg_to_master` }.
- `mode` ∈ { `allow`, `deny`, `on_approval` }.
- Seeded with per-module defaults (§7 table). Editable by master admin in a **Sharing Policy** admin screen.

### 6.2 Per-item override
Suborg-capable content rows carry a `share_scope` (json/enum):
- Master-owned item: `master_all` (default, broadcast to all suborgs) | `master_selected:[suborg ids]` | `master_only` (not shared down).
- Suborg-owned item: `suborg_private` (default) | `suborg_shared:[sibling suborg ids]` (if S→S policy allows) | `submitted_up` (if S→M `on_approval`/`allow`).
An item may only widen/narrow **within** what the matrix permits.

### 6.3 Resolver — `App\Support\SubOrgs\ContentSharingGate`
`visibleOwnerScope(string $module, ?SubOrg $viewer): array` returns the set of owner-suborg-ids (+ master flag) visible to `$viewer` for `$module`, by combining the matrix and per-item scopes. **`SubOrgScope` calls this** to build the query `WHERE`. The **same resolver** is consulted by:
- `HomeFeedService` + `SduiComposer` (mobile feed),
- public web controllers (`NoticeBoard`, `Newsroom`, `PublicHomeController`, …),
- `/api/v1/*` list/detail controllers,
- admin sidebar visibility + `MenuTree`/`NavLinkResolver`.

One resolver, every surface — this is the "single gate for content."

### 6.4 Approval flow (`on_approval`)
`suborg_to_master` = `on_approval` (default) → a suborg "submits up"; a master admin approves before the item becomes master-visible/broadcastable. Reuses the existing `draft → published → archived` publishing-state pattern with an added `pending_master_approval` state on submitted items.

---

## 7. Per-module plan

Treatment classes:
- **T1 — Suborg content (Phase 1):** `sub_org_id` on all rows; suborg authors its own, master can broadcast down.
- **T2 — People/Membership (Phase 2):** members belong to a suborg *if enabled*; member-bound modules inherit.
- **T3 — Finance/Ops (Phase 3, opt-in):** default master-only (tenant-wide).
- **T4 — Messaging/Productivity:** branch-aware where it already fits; per-admin tools unscoped.

| Module (key) | Tier | Suborg treatment | Default matrix (M→S / S→S / S→M) |
|---|---|---|---|
| `cms_pages` (incl. News, Notices) | T1 | Suborg authors own pages/news/notices; master broadcasts. **News/Notice flow is the reference.** | allow / deny / on_approval |
| `events` | T1 | Per-suborg events; master events broadcast. | allow / deny / on_approval |
| `media_gallery` | T1 | Per-suborg albums. | allow / deny / on_approval |
| `activities` | T1 | Per-suborg "Our Works". | allow / deny / on_approval |
| `downloads` | T1 | Per-suborg files; master shared. | allow / deny / on_approval |
| `ad_banner`, `announcement_banner`, `app_slider` | T1 | Per-suborg banners; master banners broadcast. | allow / deny / deny |
| `press_releases` | T1 | Per-suborg + master broadcast. | allow / deny / on_approval |
| `community_alerts` | T1 | Master broadcast primary; suborg local. | allow / deny / on_approval |
| `legal_documents` (Compliance) | T1 | **Built first** — the fngsgja template. Master policies broadcast; suborg local docs. | allow / deny / deny |
| `services` | T1 | Per-suborg service catalog. | allow / deny / deny |
| `remittance` | T1 | Per-suborg provider list. | allow / deny / deny |
| `price_list` | T1 | Per-suborg rate sheets. | allow / deny / deny |
| `business_directory` | T1 | Per-suborg listings. | allow / allow / on_approval |
| `product_listings` (req. business_directory) | T1 | Per-suborg products. | allow / allow / on_approval |
| `members` | T2 | **Suborg-based if enabled** — `sub_org_id` on members/memberships; member belongs to a suborg. | allow / deny / deny |
| `board_members`, `founding_members`, `emergency_contacts` | T2 | Per-suborg boards; master shared. | allow / deny / deny |
| `professionals` | T2 | Per-suborg registry. | allow / deny / on_approval |
| `certificates`, `id_cards`, `training`, `voting`, `adr_reporting` | T2-dep | Inherit member's `sub_org_id` (already `requires: members`). | inherit member |
| `accounting`, `loans`, `saving_schemes`, `payments`, `fund_raiser` | T3 | **Master-only (tenant-wide) v1.** Per-suborg books only on explicit later demand. | master-only |
| `recall_reporting`, `medicines` | T3 | Master-broadcast (recalls fan out to all). | allow / n/a / n/a |
| `form_generator`, `projects`, `gps_tracking` | T3 | Master-only v1. | master-only |
| `chats` | T4 | Branch groups map to suborgs via existing `origin` = `head_office`/`branch`. | branch-aware |
| `admin_mailbox`, `bulk_sms` | T4 | Master-level; recipient audience may filter by suborg. | master-level |
| `admin_todos`, `admin_notes` | T4 | Per-admin; **no suborg scoping**. | n/a |

**Manifest change:** add `'suborg_capable' => true|false` (and optional `'suborg_default_policy' => [...]`) to each `config/modules.php` entry. The gate/scope only engage for `suborg_capable` modules; everything else is untouched.

---

## 8. Zero-impact guarantee (module OFF = today)

Every dangerous property is a **default**, not a guard you must remember:

1. **`suborgs` module** ships `default_install => false`, sector-gated → invisible unless a superadmin enables it per tenant + sector.
2. **No `sub_orgs` rows** for an un-enabled tenant → `currentSubOrg()` is always `null` → `SubOrgScope` returns unscoped results (identical query) → `IdentifySubOrg` short-circuits (no suborg domain rows).
3. **`sub_org_id` is `NULL`** on all existing rows (additive nullable columns, **no backfill**) → master context sees exactly what it sees today.
4. **Migrations are additive + reversible** (nullable columns, new tables) — no destructive change, `down()` drops the additions.
5. **Regression lock:** a test asserts that for a tenant **without** the module, `HomeFeedService::build()`, the public controllers, and representative `/api/v1/*` lists return **identical** output to a pre-change baseline (snapshot). CI gate before any T1 merge.

---

## 9. Roles, permissions & control hierarchy

### 9.1 Admin scoping
- Add **nullable `admin_users.sub_org_id`**: `NULL` = **master admin** (spans all suborgs); set = **suborg admin** (scoped).
- `AdminUser::hasPermission()` unchanged for master admins; for suborg admins, permission checks additionally constrain to their `sub_org_id` (enforced by `SubOrgScope` on reads and a policy check on writes). `superadmin` role short-circuit is preserved for master.

### 9.2 New permissions
- `suborgs.manage` (create/suspend suborgs, assign modules, edit sharing policy, appoint suborg admins), `suborgs.view`.
- Existing `<module>.*` permissions are **reused**, auto-scoped by the acting admin's `sub_org_id`.

### 9.3 Control split
| Actor | Controls |
|---|---|
| **Superadmin** (central) | Enables the `suborgs` module per tenant + sector; sets `tenants.max_suborgs`. |
| **Master admin** (parent, `NULL` sub_org_id) | Creates/suspends suborgs; picks each suborg's modules (from the tenant's enabled set); edits the sharing matrix; appoints suborg admins; may override/edit any suborg's content; broadcasts master content. |
| **Suborg admin** (scoped) | Manages only its suborg's content in granted modules; opts items into share-up/lateral if policy allows. |

---

## 10. Superadmin limit (D6)

- Add **`tenants.max_suborgs`** (int, default 0) — a single per-tenant cap.
- Enforced at **suborg-create** by a `SubOrgObserver`/service check, mirroring `TenantStorageObserver` (throw/deny past the cap; surface a clear admin error).
- Suborgs **inherit the tenant's enabled module set**; master picks which each suborg runs (a `sub_org_modules` pivot in the tenant DB, or a json on `sub_orgs.settings` for v1 simplicity). No separate per-plan module allow-list in v1.

---

## 11. Server / infrastructure work

Verified live on `vps_main` (`fewa-c1`):

| Capability | State today | Suborg need |
|---|---|---|
| Wildcard DNS `*.fewaoms.com` | ✅ live (Cloudflare, DNS-only) → resolves any label incl. nested, zero change | ✅ covered |
| Wildcard TLS `*.fewaoms.com` | ✅ but **one label only** (ZeroSSL via acme.sh Cloudflare DNS-01) | ⚠️ nested `ktm.ncda.fewaoms.com` needs a **per-parent `*.<tenant>.fewaoms.com`** cert |
| nginx wildcard block routing | ✅ `server_name fewaoms.com *.fewaoms.com` → app; preserves `Host` | ✅ routes nested too; add per-parent cert binding |
| Suborg custom domains | existing `scripts/custom-domain/` (HTTP-01 + `tls-watch.sh` + per-domain vhost) | reuse, keyed to `(tenant, suborg)` |
| One app container, host-based routing | ✅ | ✅ unchanged |
| DB naming `tenant<slug>` | ✅ (22 tenant DBs) | ✅ unchanged (suborgs are rows, not DBs) |

**New automation (provisioning steps, no new infrastructure):**
1. **Enable-suborgs-for-tenant step:** issue `*.<tenant>.fewaoms.com` via the existing acme.sh **Cloudflare DNS-01** flow; drop/extend an nginx server block binding that cert (proxy → `127.0.0.1:8094`); reload nginx.
2. **Add-suborg-custom-domain step:** reuse `provision-tls.sh` (HTTP-01) + per-domain vhost, mapping the host to `(tenant, suborg)` in `domains`.

**These run only when a tenant enables the module / adds a suborg host** — untouched tenants get no server change.

---

## 12. Mobile impact

- The **`fgea` `sub_orgs` scaffold** (org picker, suspended-org screen, **master-broadcast badge**, sub-org selector) is generalized into the white-label master app + client apps.
- API resolves the suborg from **host** (custom domain / subdomain) or an explicit `X-Sub-Org` header; `HomeFeedService`/`SduiComposer` gain a **suborg dimension in cache keys + `versionHash()`** (else a suborg serves the master's cached feed).
- Notice/News deep-links (`notification_router.dart`) resolve within the suborg host.

---

## 13. Caching, notifications, search — cross-cutting

- **Cache:** every `TenantCache` key in `HomeFeedService::buildSharedBody`, `Newsroom::cacheKey()`, `NoticeBoard::cacheKey()`, and `versionHash()` gains a **suborg dimension**. Master content changes must bust suborg caches that broadcast it.
- **Notifications:** `NotificationDispatcher` audience resolution scopes to the suborg's members (or master broadcast to all suborg members) and produces a suborg-aware deep link.
- **SEO/sitemaps:** per-suborg canonical URLs; suborg pages carry their own metadata.

---

## 14. Risks & mitigations

| Risk | Mitigation |
|---|---|
| **Cross-tenant/suborg auth bypass** (cf. 2026-05-14 incident: wildcard cookie + shared Redis + colliding IDs) | `SESSION_DOMAIN=null` stays; suborg cookies host-scoped; re-verify `EnsureSessionTenantMatches` covers parent↔child; add a suborg-context assertion. |
| **Host-resolution regressions** (dot-heuristic, leftmost-label) | Resolve full host via `domains` registry, not dot-counting; comprehensive host-resolution tests incl. master, nested, custom, reserved labels. |
| **Content leak across suborgs** (query discipline) | Enforce via a **global scope** (not ad-hoc `where`s) so every model inherits; audit each suborg-capable model has the trait; leak tests per module. |
| **Silent truncation when module off** | Regression snapshot test (§8.5) as a hard CI gate. |
| **Nested TLS mis-issue** | Per-parent cert issuance is idempotent + logged; `tls-watch.sh`-style poller; fail closed (no host activation until cert valid). |
| **Cache bleed (suborg sees master's cache)** | Suborg dimension in all keys + versionHash; test a suborg feed ≠ master feed. |
| **Migration fan-out (286 tenant migrations)** | Additive nullable columns only; batch per tier; dump-schema regenerated via `tenants:dump-schema` (never hand-edited). |

---

## 15. Phased rollout

- **P0 — Skeleton (no content behavior yet).** `suborgs` module (default off) + `sub_orgs` table + `domains.sub_org_id` + `IdentifySubOrg` + `currentSubOrg()` + `SubOrgScope` (no-op path) + `admin_users.sub_org_id` + master **Suborg management UI** (CRUD, suspend, appoint admin) + `max_suborgs` enforcement + **zero-impact regression tests**. No suborg-capable content wired yet.
- **P1 — T1 content + gate.** `sub_org_id` + `BelongsToSubOrg` trait on T1 tables (**legal_documents first**), `sub_org_sharing_policies` + per-item `share_scope`, `ContentSharingGate`, **Sharing Policy admin UI**, wire public/API/mobile reads through the gate, suborg content authoring UI, approval flow. Nested-subdomain routing end-to-end.
- **P2 — Membership & people.** `members`/memberships `sub_org_id`; member-bound modules inherit; suborg member portals.
- **P3 — Finance/Ops (opt-in).** Per-suborg books for T3 modules where a tenant requests it.
- **P4 — Domains & mobile polish.** Per-parent nested-cert automation; suborg custom domains; generalize the mobile master-app suborg scaffold; SEO/sitemaps.

Each phase ends with: PR → adversarial review → tests green (incl. zero-impact snapshot) → merge/deploy gate (confirm with user) → deploy-verify.

---

## 16. Extension-point map (where implementers hook in)

| Concern | File(s) |
|---|---|
| Module manifest (add `suborgs` + `suborg_capable`) | `config/modules.php`, `ModuleSectorSeeder`, per-module permission seeder |
| Host resolution | `app/Http/Middleware/InitializeTenancyForWebRequests.php`, new `IdentifySubOrg`, `app/Support/Domains/CanonicalHost.php`, `RedirectToCanonicalDomain`, central `domains` migration |
| Scope + context | new `app/Support/SubOrgs/{SubOrgScope,ContentSharingGate,BelongsToSubOrg}.php`, `currentSubOrg()` helper |
| Gate consumers | `HomeFeedService`, `SduiComposer`, `PublicSite/*` services, `Api/V1/*` controllers, `AdminNavBuilder`, `MenuTree`/`NavLinkResolver` |
| RBAC | `AdminUser` (+ `sub_org_id`), `PermissionHelper`, `RequireAdminPermission` |
| Superadmin | `TenantForm`/`TenantDetail` (`max_suborgs`), `SubOrgObserver` (cap enforcement, mirror `TenantStorageObserver`) |
| Provisioning/infra | `ProvisionTenantJob` (suborg asset step), `scripts/custom-domain/*`, acme.sh Cloudflare DNS-01 wrapper for `*.<tenant>.fewaoms.com` |
| Mobile | white-label master app + client apps `sub_orgs` feature (generalize from `fgea`) |

---

## 17. Open / deferred questions (resolve during planning)

1. **Per-suborg module selection storage:** `sub_org_modules` pivot vs json on `sub_orgs.settings` — recommend pivot for queryability; confirm in plan.
2. **Master admin authoring UX:** when a master admin creates content, default owner = master (`NULL`) with a "also/instead assign to suborg(s)" control — confirm exact UX.
3. **Suborg theme/colors:** inherit parent by default, override via `sub_orgs.settings` — confirm scope for P1 vs P4.
4. **`submitted_up` approval:** dedicated queue screen vs inline in each module's table — confirm.
5. **Members-as-suborg + existing members:** existing members stay `sub_org_id = NULL` (master) on enable; assignment tool in P2 — confirm migration/backfill policy for tenants adopting T2.
