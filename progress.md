# FewaOMS Multi-Tenant SaaS — Implementation Progress

> Auto-updated after each completed step. See [plan.md](plan.md) for full architecture plan.

## Overall Status

| Phase | Status | Progress |
|---|---|---|
| Phase 1: Foundation (Tenancy Layer) | COMPLETED | 9/9 |
| Phase 2: Superadmin Panel | COMPLETED | 6/6 |
| Phase 3: Tenant Isolation | COMPLETED | 5/5 |
| Phase 4: Billing & Usage | NOT STARTED | 0/5 |
| Phase 5: Landing Page CMS | NOT STARTED | 0/4 |
| Phase 6: Advanced Features | NOT STARTED | 0/4 |
| Phase 7: Flutter Mobile | NOT STARTED | 0/4 |
| Phase 8: Infrastructure | NOT STARTED | 0/5 |

---

## Phase 1: Foundation (Tenancy Layer)

- [x] **1.1** Install stancl/tenancy package (v3.10.0)
- [x] **1.2** Create central database migrations (18 migrations: tenants, domains, superadmin_users, plans, subscriptions, invoices, payments, usage, impersonation_logs, landing CMS tables, seed_templates, jobs, sessions, cache)
- [x] **1.3** Move 141 existing migrations to `database/migrations/tenant/`
- [x] **1.4** Route separation — `tenant.php` (orchestrator), `tenant-web.php` (all web routes), `tenant-api.php` (all API routes), `superadmin.php` (placeholder), `marketing.php` (placeholder), `web.php` (central-only), `api.php` (central-only with OrgLookup)
- [x] **1.5** Configuration changes — `database.php` (added `central` connection), `auth.php` (added `superadmin` guard+provider), `tenancy.php` (custom Tenant/Domain models, central domains from env), `queue.php` (central DB for jobs/batches/failed), `bootstrap/app.php` (registered TenancyServiceProvider)
- [x] **1.6** Created `Tenant` model (extends stancl BaseTenant, HasDatabase, HasDomains, SoftDeletes, custom columns) and `Domain` model (extends stancl BaseDomain)
- [x] **1.7** Created `SuperadminUser` model (Authenticatable, hardcoded `central` connection) + auth guard configured
- [x] **1.8** Created `FirstTenantSeeder` (bypasses TenantCreated events to register existing `oms_20` as tenant `org1`), `SuperadminUserSeeder`, `CentralDatabaseSeeder` — all ran successfully
- [x] **1.9** Verified: Tenant resolves `org1` -> `oms_20` DB, tenancy initialization switches DB connection, 58 users queryable, all 314 routes registered (web + API), `route:list` shows all existing routes intact

### Phase 1 Verification Summary
- Central DB `fewaoms_central`: 18 tables created
- Tenant `org1`: status=active, DB=oms_20, domain=org1.localhost
- Superadmin: superadmin@fewaoms.com created
- Tinker test: `tenancy()->initialize()` switches to tenant DB, User::count() = 58
- Route count: 314 routes (all existing routes preserved)

## Phase 2: Superadmin Panel

- [x] **2.1** Superadmin auth (login controller, middleware, views)
- [x] **2.2** Superadmin layout + sidebar navigation
- [x] **2.3** Tenant CRUD + provisioning (TenantTable, TenantForm, TenantDetail, ProvisionTenantJob) — 2026-04-09
- [x] **2.4** Domain management (DomainTable, DomainForm) — 2026-04-09
- [x] **2.5** Superadmin user management (SuperadminUserTable, SuperadminUserForm) — 2026-04-09
- [x] **2.6** Superadmin dashboard with live stats (Livewire Dashboard component) — 2026-04-09

## Phase 3: Tenant Isolation

- [x] **3.1** Tenant-aware file storage (FilesystemTenancyBootstrapper + file migration) — 2026-04-27
- [x] **3.2** Tenant-aware queue jobs — verified stancl v3 auto-attaches `tenant_id` to job payload (no interface needed) — 2026-04-27
- [x] **3.3** Cache isolation via dynamic connection switch in `TenancyBootstrapped` listener; sessions remain in central DB (domain-scoped cookies prevent cross-tenant access) — 2026-04-27
- [x] **3.4** `CheckModuleEnabled` now enforces plan + tenant toggle; `Tenant::planAllowsModule()` reads from `tenant_subscriptions` join `plans.included_modules` — 2026-04-27
- [x] **3.5** `Tenant::getBranding()` reads from central `tenants.data` JSON (stancl virtual column); exposed via `OrgLookupController` for mobile app — 2026-04-27

## Phase 4: Billing & Usage

- [ ] **4.1** Billing models (Plan, Subscription, Invoice, Payment, UsageRecord)
- [ ] **4.2** Usage tracking service + integrations
- [ ] **4.3** Plan enforcement middleware
- [ ] **4.4** Invoice generation (service + scheduled command)
- [ ] **4.5** Billing dashboard in superadmin panel

## Phase 5: Landing Page CMS

- [ ] **5.1** Marketing layout (layouts/marketing.blade.php)
- [ ] **5.2** Marketing routes + controllers
- [ ] **5.3** CMS editor components in superadmin
- [ ] **5.4** Marketing site views (home, pricing, features, about, contact, blog)

## Phase 6: Advanced Features

- [ ] **6.1** Superadmin impersonation flow
- [ ] **6.2** Tenant data export
- [ ] **6.3** Soft delete with retention + purge command
- [ ] **6.4** Analytics dashboard

## Phase 7: Flutter Mobile

- [ ] **7.1** Org selector screen
- [ ] **7.2** Dynamic API base URL
- [ ] **7.3** White-label build configuration
- [ ] **7.4** Deep link handling for tenant resolution

## Phase 8: Infrastructure

- [ ] **8.1** Wildcard SSL setup
- [ ] **8.2** Let's Encrypt automation for custom domains
- [ ] **8.3** Nginx multi-domain configuration
- [ ] **8.4** Per-tenant backup strategy
- [ ] **8.5** Security audit + rate limiting

---

## Change Log

| Date | Step | Description |
|---|---|---|
| 2026-04-09 | - | Plan finalized and approved |
| 2026-04-09 | 1.1 | Installed stancl/tenancy v3.10.0 |
| 2026-04-09 | 1.2 | Created 18 central DB migrations (tenants, domains, superadmin_users, plans, subscriptions, invoices, payments, usage, impersonation_logs, CMS tables, jobs, sessions, cache, seed_templates) |
| 2026-04-09 | 1.3 | Moved 141 existing migrations to `database/migrations/tenant/` |
| 2026-04-09 | 1.4 | Split routes: `web.php` (central), `api.php` (central), `tenant.php` (orchestrator), `tenant-web.php` (all web), `tenant-api.php` (all API), `superadmin.php`, `marketing.php` |
| 2026-04-09 | 1.5 | Updated database.php (central connection), auth.php (superadmin guard), tenancy.php (custom models), queue.php (central jobs), bootstrap/app.php (TenancyServiceProvider) |
| 2026-04-09 | 1.6 | Created Tenant model (HasDatabase, HasDomains, SoftDeletes) and Domain model |
| 2026-04-09 | 1.7 | Created SuperadminUser model with `central` connection + auth guard |
| 2026-04-09 | 1.8 | Ran CentralDatabaseSeeder: created superadmin user + registered oms_20 as tenant org1 with domain org1.localhost |
| 2026-04-09 | 1.9 | Verified: tenancy init works, DB switches correctly, all 314 routes intact, User::count()=58 in tenant context |
| 2026-04-09 | - | Set up local dev: dnsmasq wildcard `*.oms.saas` -> 127.0.0.1, central at `oms.saas:8000`, tenant at `org1.oms.saas:8000` |
| 2026-04-09 | - | Fixed: CacheTenancyBootstrapper disabled (database cache doesn't support tags; with separate DBs, cache is already isolated) |
| 2026-04-09 | - | Fixed: Central domain routes use explicit domain constraints to avoid route collision with tenant routes |
| 2026-04-09 | - | Fixed: Domains table stores subdomain only (`org1`) for subdomain-based tenants, per stancl convention |
| 2026-04-09 | - | All tests passing: central home 200, org lookup 200, tenant home 200, tenant API 200, admin login 200, news 200 |
| 2026-04-09 | 2.1 | Superadmin auth: SuperadminLoginController (email/password + is_active check + last_login_at), EnsureSuperadmin middleware, dark-themed login view, routes wired in superadmin.php, bootstrap/app.php updated with middleware alias + guest/auth redirects |
| 2026-04-09 | 2.3 | Tenant CRUD: TenantTable (search, status filter, suspend/reactivate/delete actions), TenantForm (create/edit with slug auto-gen, module selection), TenantDetail (tabbed overview/domains/settings, stats from tenant DB), ProvisionTenantJob (runs seeders + creates admin user) |
| 2026-04-09 | 2.4 | Domain management: DomainTable (list all domains across tenants, delete non-primary), DomainForm (add subdomain or custom domain, DNS verification flag, primary toggle) |
| 2026-04-09 | 2.5 | Superadmin user management: SuperadminUserTable (search, activate/deactivate with self-protection), SuperadminUserForm (create/edit with password confirmation) |
| 2026-04-09 | 2.6 | Dashboard: Livewire component with live stats (tenant counts by status, total members aggregated across tenant DBs, domain count), recent tenants table, quick action cards |
| 2026-04-27 | 3.1 | File storage isolation: re-enabled FilesystemTenancyBootstrapper, added `private` disk to tenancy disks, fixed root_override to match Laravel 12 disk roots (`app/private/`, `app/public/`), switched public disk URL to stancl tenant asset route (`/tenancy/assets`), wrote `tenants:migrate-files` command, migrated org1 files (membership_requests + placeholders) into `storage/tenantorg1/app/`, full backup at `storage/app.backup-20260427150139/` |
| 2026-04-27 | 3.2 | Queue isolation verified: stancl v3 `QueueTenancyBootstrapper` auto-attaches `tenant_id` to every job dispatched in tenant context, auto-restores tenancy on processing — no `TenantAware` interface to add. Tinker test confirmed tenant payload contains `tenant_id=org1`, central dispatch omits it. |
| 2026-04-27 | 3.3 | Cache isolation: `TenancyBootstrapped` switches `cache.stores.database.connection` to null (default db = tenant) and forgets the cached driver; `RevertedToCentralContext` restores it to `central`. Tinker round-trip verified org1 cache key invisible from central context and vice-versa. Sessions stay in central (domain-scoped cookies provide isolation). |
| 2026-04-27 | 3.4 | `CheckModuleEnabled` now requires both plan and tenant toggle: `Tenant::planAllowedModules()` reads active subscription's `plans.included_modules` from central; `planAllowsModule()` returns true when no plan exists (legacy/unbilled tenants). Returns 403 (API) or 404 (web) with reason. |
| 2026-04-27 | 3.5 | `Tenant::getBranding()` reads `app_name` / `logo_url` / `primary_color` / `secondary_color` / `accent_color` via stancl virtual column on `tenants.data`; defaults fall back to tenant name and slate palette. Exposed in `OrgLookupController` so the Flutter org selector receives branding before the tenant DB is reachable. |
| 2026-04-27 | 3.1-fix | Phase 3 testing surfaced `/tenancy/assets/*` returning 500 — stancl's `TenantAssetsController` hardcodes `InitializeTenancyByDomain` middleware, which fails when domains are stored as bare subdomains. Override in `TenancyServiceProvider::boot()` swaps it for `InitializeTenancyByDomainOrSubdomain`. Verified: `curl -I /tenancy/assets/placeholders/.../agm-2081-cover.jpg` → 200, `Content-Type: image/png`. |
| 2026-04-28 | 3.1-fix-2 | Retest revealed Livewire uploads on tenant subdomains landing in central storage (`storage/app/public/news-hero/...`) — Livewire registers `/livewire/update`, `/livewire/upload-file`, `/livewire/preview-file` globally with only the `web` group, so tenancy was never initialized for those calls. Added `InitializeTenancyForWebRequests` middleware (skips when already initialized or when host is a central domain, otherwise delegates to stancl), prepended to the `web` group in `bootstrap/app.php`. |
| 2026-04-28 | 3.1-fix-3 | Livewire upload then 500'd: `file_put_contents(storage/tenantorg1/framework/cache/...): No such file or directory`. Once `storage_path()` is suffixed per-tenant, the `framework/{cache,sessions,views,testing}` dirs Laravel relies on (facade cache, blade cache, file sessions) must exist per-tenant. Created them for `org1` and updated `MigrateTenantFiles` + `ProvisionTenantJob` to ensure they're created for any current/future tenant. |

## Files Created/Modified

### New Files (Phase 1)
- `app/Models/Tenant.php` — Custom tenant model
- `app/Models/Domain.php` — Custom domain model
- `app/Models/SuperadminUser.php` — Superadmin auth model (central DB)
- `app/Providers/TenancyServiceProvider.php` — Tenancy event wiring + route loading
- `app/Http/Controllers/Api/V1/Central/OrgLookupController.php` — Mobile app org resolution
- `config/tenancy.php` — Tenancy configuration
- `routes/tenant.php` — Tenant route orchestrator (web + API)
- `routes/tenant-web.php` — All existing web routes (copied from original web.php)
- `routes/tenant-api.php` — All existing API routes (copied from original api.php)
- `routes/superadmin.php` — Placeholder for Phase 2
- `routes/marketing.php` — Placeholder for Phase 5
- `database/migrations/2019_09_15_000010_create_tenants_table.php` — Customized
- `database/migrations/2019_09_15_000020_create_domains_table.php` — Customized
- `database/migrations/2026_04_09_200000_create_superadmin_users_table.php`
- `database/migrations/2026_04_09_200050_create_central_jobs_tables.php`
- `database/migrations/2026_04_09_200055_create_central_cache_table.php`
- `database/migrations/2026_04_09_200060_create_central_sessions_table.php`
- `database/migrations/2026_04_09_200100_create_plans_table.php`
- `database/migrations/2026_04_09_200200_create_tenant_subscriptions_table.php`
- `database/migrations/2026_04_09_200300_create_tenant_invoices_table.php`
- `database/migrations/2026_04_09_200400_create_tenant_payments_table.php`
- `database/migrations/2026_04_09_200500_create_usage_records_table.php`
- `database/migrations/2026_04_09_200600_create_impersonation_logs_table.php`
- `database/migrations/2026_04_09_200700_create_landing_pages_table.php`
- `database/migrations/2026_04_09_200710_create_landing_page_sections_table.php`
- `database/migrations/2026_04_09_200720_create_landing_blog_posts_table.php`
- `database/migrations/2026_04_09_200730_create_landing_testimonials_table.php`
- `database/migrations/2026_04_09_200740_create_landing_faqs_table.php`
- `database/migrations/2026_04_09_200750_create_seed_templates_table.php`
- `database/seeders/CentralDatabaseSeeder.php`
- `database/seeders/SuperadminUserSeeder.php`
- `database/seeders/FirstTenantSeeder.php`

### Modified Files (Phase 1)
- `composer.json` — Added stancl/tenancy dependency
- `config/database.php` — Added `central` MySQL connection, changed default to mysql
- `config/auth.php` — Added `superadmin` guard and `superadmin_users` provider
- `config/queue.php` — Queue/batching/failed jobs use `central` connection
- `bootstrap/app.php` — Registered TenancyServiceProvider
- `routes/web.php` — Replaced with central-only routes
- `routes/api.php` — Replaced with central-only API (OrgLookup endpoint)
- `.env` — Added central DB, tenancy, and first tenant config vars

### New Files (Phase 2)
- `app/Jobs/ProvisionTenantJob.php` — Tenant provisioning (seeders + admin user creation)
- `app/Livewire/Superadmin/Dashboard.php` — Dashboard with live stats
- `app/Livewire/Superadmin/Tenants/TenantTable.php` — Tenant list with search, filters, actions
- `app/Livewire/Superadmin/Tenants/TenantForm.php` — Create/edit tenant with module selection
- `app/Livewire/Superadmin/Tenants/TenantDetail.php` — Tabbed tenant detail (overview, domains, settings)
- `app/Livewire/Superadmin/Domains/DomainTable.php` — Domain list across all tenants
- `app/Livewire/Superadmin/Domains/DomainForm.php` — Add/edit domain (subdomain or custom)
- `app/Livewire/Superadmin/Users/SuperadminUserTable.php` — Superadmin user list
- `app/Livewire/Superadmin/Users/SuperadminUserForm.php` — Create/edit superadmin user
- `resources/views/livewire/superadmin/dashboard.blade.php` — Dashboard view
- `resources/views/livewire/superadmin/tenants/tenant-table.blade.php` — Tenant table view
- `resources/views/livewire/superadmin/tenants/tenant-form.blade.php` — Tenant form view
- `resources/views/livewire/superadmin/tenants/tenant-detail.blade.php` — Tenant detail view
- `resources/views/livewire/superadmin/domains/domain-table.blade.php` — Domain table view
- `resources/views/livewire/superadmin/domains/domain-form.blade.php` — Domain form view
- `resources/views/livewire/superadmin/users/superadmin-user-table.blade.php` — User table view
- `resources/views/livewire/superadmin/users/superadmin-user-form.blade.php` — User form view

### Modified Files (Phase 2)
- `routes/superadmin.php` — Full route wiring for all Phase 2 Livewire components

### Removed Files (Phase 2)
- `resources/views/superadmin/dashboard.blade.php` — Replaced by Livewire Dashboard component

### Moved Files (Phase 1)
- 141 migration files moved from `database/migrations/` to `database/migrations/tenant/`

### New Files (Phase 3)
- `app/Console/Commands/MigrateTenantFiles.php` — `tenants:migrate-files {tenant} [--dry-run] [--backup]`

### Modified Files (Phase 3)
- `config/tenancy.php` — re-enabled `FilesystemTenancyBootstrapper`; added `private` disk; fixed `root_override` paths
- `app/Providers/TenancyServiceProvider.php` — public disk URL → `/tenancy/assets`; cache connection switching on initialize/revert
- `app/Models/Tenant.php` — added `planAllowedModules()`, `planAllowsModule()`, `getBranding()`
- `app/Http/Middleware/CheckModuleEnabled.php` — enforces plan-level allowlist before tenant toggle
- `app/Http/Controllers/Api/V1/Central/OrgLookupController.php` — returns `branding` block

### Filesystem Changes (Phase 3)
- Backup: `storage/app.backup-20260427150139/`
- Tenant org1 files now under `storage/tenantorg1/app/private/membership_requests/` and `storage/tenantorg1/app/public/placeholders/`

---

## QA Pass — 2026-05-12 (xyz.fewaoms.com)

End-to-end API + Tenant Admin UI verification against production tenant `xyz`. Reports live in `web/docs/`.

### API surface — `docs/api-test-report-2026-05-12.md`
- **Coverage:** 109 endpoint calls across public / registered-user / member auth tiers — 98 pass, 11 fail (1 real bug, 3 expected-error shapes, 6 missing-required-query-param 422s that pass once you supply the param, 1 throttle).
- **Captured fixtures:** 98 successful 2xx response bodies saved as `api_endpoint_fixtures` rows so they render under each endpoint's Docs tab → Example Response section at <https://fewaoms.com/superadmin/system/apis>.
- **Test users:** `api-registered-xyz@fewaoms.com` (user 15, non-member) and `api-member-xyz@fewaoms.com` (user 17, member XYZ001). Sanctum tokens rotated, stored encrypted on `tenant_test_credentials`.

### Tenant admin UI — `docs/admin-ui-test-report-2026-05-12.md`
- Logged in as `admin` / `tttttttttt`. Surveyed 47 admin pages + ran 9 deep CRUD flows with image/file uploads against the running `fewaoms-app` container, tail-ing Laravel logs for stack traces.
- **Passing CRUD:** News (with cropped image upload + edit), Notice, Event, Press Release, Download (with file upload), Media Album, Settings save.
- **Bugs found and fixed in this session (deploy on next push to `production`):**
  1. `POST /api/v1/auth/google` returned 500 on malformed token — wrapped `verifyIdToken` in try/catch ([web/app/Services/Auth/GoogleAuthService.php:74](app/Services/Auth/GoogleAuthService.php#L74)). Now surfaces 422 `id_token` validation error.
  2. `/admin/emergency-contacts` returned 500 (`components.layouts.app not found`) — added `->layout('layouts.dashboard', ...)` to `App\Livewire\Admin\EmergencyContacts\Index::render()`.
  3. `/admin/legal` returned 500 (`Route [admin.legal.documents.create] not defined`) — added 4 missing routes (documents.create/edit, categories.create/edit) in [routes/tenant-web.php:648](routes/tenant-web.php#L648), wired to existing `LegalDocumentForm` / `LegalCategoryForm` page components.
  4. Tenant-admin "Create member" returned 500 (`Column 'user_name' cannot be null` on `membership_requests`) — fixed in `AdminOnboardService::*` and `RegistrationService::*` to fall back to `$user->name` (sister `MembershipApplicationService` already did this).
- **Bugs found, still open (low priority):**
  - Ad Banners index pagination shows `0–0 of 4` despite 4 rows existing — broken query in `AdBannerManagerPage` Livewire component.
  - Page-title fallback: `/admin/renewals`, `/admin/business-directory`, `/admin/alerts`, `/admin/downloads/create` all render `<title>Dashboard — FewaOMS</title>` instead of their proper titles. Needs `->title()` on the respective render() returns.
  - `/admin/downloads/create` back-link shows raw i18n key `common.back` — missing translation entry.
- **Memory update:** `project_plan_gate_unbilled.md` was rewritten — `Tenant::planAllowsModule()` now returns true unconditionally; the prior 403-everywhere symptom is resolved, not pending fix.
