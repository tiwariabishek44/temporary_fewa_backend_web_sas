# FewaOMS Multi-Tenant SaaS Architecture Plan

> **Progress tracking:** See [progress.md](progress.md) for real-time implementation status.
> **Update rule:** Every completed step must be logged in `progress.md` immediately.

## Context

FewaOMS is a single-organization Laravel 12 + Livewire 3 membership management platform with a Flutter mobile app (141 migrations, 104+ models, bilingual EN/NE, MySQL). It needs to become a multi-tenant SaaS where:
- Each tenant gets their own database and subdomain/custom domain
- A new superadmin panel manages tenants, billing, and a marketing site
- Current UI/features become tenant-facing
- A new landing page CMS serves the root domain as a marketing site

## Architecture Decisions Summary

| Decision | Choice |
|---|---|
| DB isolation | Separate MySQL database per tenant |
| Tenant resolution | Subdomain (`tenant.fewaoms.com`) + custom domains |
| Tenancy package | `stancl/tenancy` v3 |
| Existing data | Becomes tenant #1 + seed template |
| Superadmin auth | Separate `superadmin_users` table, own guard |
| Shared data | Everything per-tenant (full DB isolation) |
| Onboarding | Superadmin-only (no self-service) |
| Customization | Branding + feature toggles per tenant |
| Landing CMS | Global marketing site only (tenants keep existing public pages) |
| CMS stack | Laravel + Livewire (same stack) |
| Mobile app | Single app with org selector + white-label option |
| Billing | Internal custom: fixed plans + usage charges (SMS, AI) |
| File storage | Local with tenant prefix now, abstracted for S3 later |
| SSL | Wildcard `*.fewaoms.com` + Let's Encrypt for custom domains |
| Migration approach | Incremental (8 phases) |
| Data policy | Export + soft delete (30-90 day retention) |
| Scale | 50-100 tenants, 1K-100K users per tenant |
| Deployment | Single VPS + automation |

---

## Phase 1: Foundation (Tenancy Layer)

**Goal:** Install stancl/tenancy, create central DB, split routes, make existing app work under tenancy with `oms_20` as Tenant #1.

### 1.1 Install stancl/tenancy

- `composer require stancl/tenancy`
- `php artisan tenancy:install` (publishes config, creates models, route files)
- Customize published files

### 1.2 Central Database Schema (`fewaoms_central`)

**Central migrations** (in `database/migrations/`):

```
tenants
  id (BIGINT PK), name, slug (unique), database_name (unique),
  status (enum: active/suspended/trial/pending_deletion),
  admin_email, admin_name, enabled_modules (JSON),
  settings (JSON), data (JSON), storage_used_bytes,
  trial_ends_at, suspended_at, suspended_reason,
  deletion_requested_at, deletion_scheduled_at,
  created_by (FK superadmin_users), timestamps, soft_deletes

domains
  id (PK), domain (unique), tenant_id (FK), is_primary,
  is_verified, ssl_status, timestamps

superadmin_users
  id (PK), name, email (unique), password, is_active,
  last_login_at, remember_token, timestamps

plans (Phase 4, but schema designed now)
  id (PK), name, slug, description, price_monthly, price_yearly,
  currency (NPR), max_members, max_admins, max_storage_gb,
  sms_quota_monthly, ai_calls_monthly, included_modules (JSON),
  sms_overage_rate, ai_overage_rate, storage_overage_rate,
  is_active, is_featured, sort_order, timestamps

tenant_subscriptions
  id (PK), tenant_id (FK), plan_id (FK), status, billing_cycle,
  current_period_start, current_period_end, cancelled_at, timestamps

tenant_invoices
  id (PK), tenant_id (FK), subscription_id (FK), invoice_number (unique),
  period_start, period_end, subtotal, usage_charges, tax, total,
  currency, status, due_date, paid_at, line_items (JSON), notes, timestamps

tenant_payments
  id (PK), tenant_id (FK), invoice_id (FK), amount, currency,
  method, reference_number, status, verified_by (FK), verified_at,
  notes, timestamps

usage_records
  id (PK), tenant_id (FK), date, sms_sent, ai_calls,
  storage_bytes, api_calls, active_members, timestamps
  UNIQUE(tenant_id, date)

impersonation_logs
  id (PK), superadmin_id (FK), tenant_id (FK),
  started_at, ended_at, ip_address, user_agent, created_at

-- Landing CMS tables (Phase 5, schema designed now)
landing_pages
  id (PK), slug (unique), title, meta_title, meta_description,
  is_published, is_system, sort_order, updated_by (FK), timestamps

landing_page_sections
  id (PK), page_id (FK), type (enum: hero/features_grid/pricing_table/
  testimonials/cta/text_block/image_text/faq_accordion/stats/custom_html),
  title, subtitle, content (JSON), settings (JSON), sort_order,
  is_visible, timestamps

landing_blog_posts
  id (PK), title, slug (unique), excerpt, body (longtext),
  featured_image_path, meta_title, meta_description,
  publish_status, published_at, author_id (FK), timestamps

landing_testimonials
  id (PK), name, organization, role, quote, avatar_path,
  sort_order, is_active, timestamps

landing_faqs
  id (PK), question, answer, category, sort_order, is_active, timestamps

seed_templates
  id (PK), name, description, is_default, config (JSON), timestamps
```

### 1.3 Split Migrations

- **Move** all existing migrations to `database/migrations/tenant/`
- **Central** migrations stay in `database/migrations/`
- Configure `config/tenancy.php`: migration path points to `tenant/`
- No existing migration files are modified, only relocated

### 1.4 Route Separation

**Current `routes/web.php`** content moves to `routes/tenant.php`
**Current `routes/api.php`** content moves to `routes/tenant-api.php`

New route structure:
```
routes/
  web.php            -- Central only: superadmin routes, marketing routes
  tenant.php         -- All existing web routes (public + admin + user dashboard)
  tenant-api.php     -- All existing API v1 routes
  superadmin.php     -- Superadmin panel routes (included by web.php)
  marketing.php      -- Marketing site routes (included by web.php)
  console.php        -- Unchanged
```

Tenant routes wrapped with stancl's `InitializeTenancyByDomain` middleware in `bootstrap/app.php`.

### 1.5 Configuration Changes

**`config/database.php`:**
- Rename default connection or add `central` connection for central DB
- Add tenant connection template used by stancl

**`config/auth.php`:**
- Add `superadmin` guard (driver: session, provider: superadmin_users)
- Add `superadmin_users` provider (driver: eloquent, model: SuperadminUser)

**`config/tenancy.php`:**
- Central domains: `['fewaoms.com', 'www.fewaoms.com', 'localhost']`
- Enable bootstrappers: Database, Cache, Filesystem, Queue
- Tenant model, domain model configuration

**`config/queue.php`:**
- Queue `database` connection set to `central` (single queue worker for all tenants)
- `QueueTenancyBootstrapper` restores tenant context per job

**`bootstrap/app.php`:**
- Register TenancyServiceProvider
- Tenant route group with InitializeTenancyByDomain middleware
- Central route group for superadmin + marketing

### 1.6 Migrate oms_20 as Tenant #1

1. Create `fewaoms_central` database
2. Run central migrations
3. Insert tenant record pointing to existing `oms_20` database
4. Insert domain record (`org1.fewaoms.com`)
5. Since `oms_20` already has all tables, `tenants:migrate` is a no-op
6. Test all existing functionality works at `org1.fewaoms.com`

**New seeder:** `TenantMigrationSeeder.php`

### 1.7 Key Files

| Action | Files |
|---|---|
| Create | `config/tenancy.php`, `app/Models/Tenant.php`, `app/Models/Domain.php`, `app/Models/SuperadminUser.php`, `routes/tenant.php`, `routes/tenant-api.php`, `routes/superadmin.php`, `routes/marketing.php`, `app/Providers/TenancyServiceProvider.php`, ~14 central migrations, `TenantMigrationSeeder.php` |
| Modify | `composer.json`, `config/database.php`, `config/auth.php`, `config/queue.php`, `bootstrap/app.php`, `routes/web.php` (gutted), `routes/api.php` (gutted), `tests/TestCase.php` |
| Move | All existing migrations to `database/migrations/tenant/` |

### 1.8 Testing

- [ ] `org1.fewaoms.com` resolves tenant and uses `oms_20` database
- [ ] All existing routes work identically under subdomain
- [ ] Admin login, user login, API auth all work
- [ ] Queue jobs dispatch and execute in correct tenant context
- [ ] Cache is isolated (CacheTenancyBootstrapper prefixes keys)
- [ ] Module toggle middleware works
- [ ] All existing PHPUnit tests pass (with tenant init in TestCase)

### 1.9 Risks

- **HIGH:** Route separation — any missed route = 404. Mitigate: compare `route:list` before/after
- **MEDIUM:** Cache key isolation — misconfigured bootstrapper leaks settings across tenants
- **LOW:** Migration relocation is mechanical

---

## Phase 2: Superadmin Panel

**Goal:** Build superadmin auth, dashboard, tenant CRUD with DB provisioning.
**Depends on:** Phase 1

### 2.1 Superadmin Auth

- `SuperadminUser` model (hardcoded `$connection = 'central'`)
- `SuperadminLoginController` (clone pattern from existing `AdminLoginController`)
- `EnsureSuperadmin` middleware (checks `auth('superadmin')`)
- Login page at `/superadmin/login`

### 2.2 Superadmin Layout

New `layouts/superadmin-dashboard.blade.php` (clone from `dashboard.blade.php`, modify for superadmin):

**Sidebar Navigation:**
```
Dashboard                          ph-squares-four
─────────────────────────────────
TENANT MANAGEMENT
  Tenants                          ph-buildings
  Domains                          ph-globe
  Templates                        ph-copy
─────────────────────────────────
BILLING & PLANS
  Subscription Plans               ph-tag
  Billing & Invoicing              ph-receipt
─────────────────────────────────
ANALYTICS
  Analytics                        ph-chart-line-up
─────────────────────────────────
MARKETING SITE
  Pages                            ph-browser
  Blog                             ph-article
  Testimonials                     ph-quotes
  FAQs                             ph-question
─────────────────────────────────
SYSTEM
  Superadmin Users                 ph-users-three
  Platform Settings                ph-gear-six
```

### 2.3 Tenant CRUD & Provisioning

**Livewire Components:**
- `Superadmin/Tenants/TenantTable` — List with search, status/plan filters
- `Superadmin/Tenants/TenantForm` — Create/edit (org name, slug, admin email, plan, modules)
- `Superadmin/Tenants/TenantDetail` — Tabbed: Overview, Billing, Usage, Settings, Audit Log

**Tenant Creation Flow (via `ProvisionTenantJob`):**
1. Create `tenants` record in central DB
2. stancl creates MySQL database (`tenant_{id}`)
3. Run all tenant migrations
4. Run seed template (selected seeders from existing set):
   - `RolesAndPermissionsSeeder`, `AppSettingsSeeder`, `ThemeSettingsSeeder`
   - `DocumentTypeSeeder`, `RegistrationFieldSeeder`, `BannerSlotSeeder`
   - `SeoMetaSeeder`, `NepalAdministrativeDivisionsSeeder`, `StaticPagesSeeder`
5. Create initial `AdminUser` in tenant DB with provided email
6. Create `Domain` record (`slug.fewaoms.com`)
7. Create `TenantSubscription` record
8. Send welcome email with temp password

**Suspend/Reactivate:** Set `status`, tenant middleware shows suspension page
**Soft Delete:** Set `status = pending_deletion`, `deletion_scheduled_at = now + 30 days`
**Purge:** Scheduled command drops DB after retention period

### 2.4 Domain Management

- `Superadmin/Domains/DomainTable` — All domains across tenants
- `Superadmin/Domains/DomainForm` — Add subdomain (auto-verified) or custom domain (DNS verification)

### 2.5 Superadmin User Management

- `Superadmin/Users/SuperadminUserTable`
- `Superadmin/Users/SuperadminUserForm`

### 2.6 Key Files

~25 new files: model, controllers, middleware, Livewire components, views, job, seeders

---

## Phase 3: Tenant Isolation & Enhancement

**Goal:** File storage, queues, cache, sessions, module/branding per tenant.
**Depends on:** Phase 1. Can overlap with Phase 2.

### 3.1 File Storage

- `FilesystemTenancyBootstrapper` auto-prefixes disk roots with `tenant_{id}/`
- One-time migration: move existing files to `storage/app/*/tenant_org1/`
- New command: `MigrateTenantFiles`
- **Backup existing files before migration**

### 3.2 Queue Jobs

- All existing job classes add `implements TenantAware` (from stancl)
- ~15 job files modified (one-line interface addition each)
- Jobs table stays in central DB (single queue worker)

### 3.3 Cache & Sessions

- `CacheTenancyBootstrapper` auto-prefixes cache keys — no code changes needed
- Sessions table is in tenant DB (already in tenant migrations) — naturally isolated
- Consider switching to Redis/file cache for performance (optional)

### 3.4 Module Toggle Enhancement

- Modify `CheckModuleEnabled` middleware to also check plan's `included_modules`
- Flow: Plan allows module -> Tenant admin enables module -> Users can access

### 3.5 Branding

- Existing `ThemeSetting` model in tenant DB already supports per-tenant branding
- Each tenant admin customizes via their own `/admin/settings/theme`
- Add tenant-level branding in central `tenants.data` JSON for pre-auth display

### Key Files

| Action | Files |
|---|---|
| Create | `MigrateTenantFiles` command, `TenantBranding.php` |
| Modify | ~15 job classes (add TenantAware), `CheckModuleEnabled.php`, `config/queue.php` |

---

## Phase 4: Billing & Usage

**Goal:** Plan enforcement, usage tracking, invoice generation.
**Depends on:** Phases 1-2

### 4.1 Models (Central DB)

- `Plan`, `TenantSubscription`, `TenantInvoice`, `TenantPayment`, `UsageRecord`
- All use `$connection = 'central'`

### 4.2 Usage Tracking

- `UsageTrackingService` — records SMS, storage, AI calls, member counts
- Integration: hook into SMS sending, file uploads, member activation
- Daily `RecalculateTenantUsage` scheduled command

### 4.3 Plan Enforcement

- `EnforcePlanLimits` middleware — checks member/admin/storage limits
- `CheckModuleEnabled` enhanced to check plan modules (from Phase 3)

### 4.4 Billing

- `BillingService` — generates invoices, calculates overage
- `GenerateMonthlyInvoices` scheduled command
- Payment recording (bank transfer, eSewa, Khalti, manual)

### 4.5 Superadmin Billing Dashboard

- `Superadmin/Plans/PlanTable`, `PlanForm`
- `Superadmin/Billing/BillingPage` (tabs: Overview, Invoices, Payments, Usage)
- `Superadmin/Billing/TenantBillingDetail`

~25 new files

---

## Phase 5: Landing Page CMS

**Goal:** Marketing website at root domain (`fewaoms.com`).
**Depends on:** Phase 1. Can run parallel with Phases 3-4.

### 5.1 Marketing Layout

- New `layouts/marketing.blade.php` — modern SaaS design, separate from tenant layouts
- Navbar: Logo, Features, Pricing, Blog, Contact, Login dropdown

### 5.2 Marketing Routes (`routes/marketing.php`)

```
GET /                    MarketingHomeController
GET /pricing             MarketingPricingController
GET /features            MarketingFeaturesController
GET /about               MarketingAboutController
GET /contact             MarketingContactController
POST /contact            MarketingContactController@submit
GET /blog                MarketingBlogController@index
GET /blog/{slug}         MarketingBlogController@show
GET /pages/{slug}        MarketingCustomPageController
```

### 5.3 CMS Editor (Superadmin)

- `Superadmin/Cms/LandingCmsPage` — Tab container for system pages
- `Superadmin/Cms/HomePageEditor` — Hero, features, pricing preview, testimonials, CTA
- `Superadmin/Cms/PricingPageEditor` — Pricing table layout
- `Superadmin/Cms/BlogPostTable`, `BlogPostForm` — Blog management
- `Superadmin/Cms/TestimonialTable`, `FaqTable` — Inline editing

### 5.4 Routing Logic

Root domain (`fewaoms.com`) serves marketing site. Subdomains/custom domains serve tenant apps. The `InitializeTenancyByDomain` middleware only activates on non-central domains.

~20 new files

---

## Phase 6: Advanced Features

**Goal:** Impersonation, data export, templates, analytics.
**Depends on:** Phases 1-3

### 6.1 Impersonation Flow

1. Superadmin clicks "Impersonate" on tenant
2. Generate one-time token in `impersonation_logs`
3. Redirect to `https://{slug}.fewaoms.com/admin/impersonate?token=xxx`
4. Tenant-side controller validates token, logs in as tenant's primary admin
5. Session stores `impersonation_active = true`
6. **Yellow banner** at top of tenant admin: "Impersonating: {org} — [Return to Superadmin]"
7. Return link clears admin session, redirects to superadmin panel

**Security:** Time-limited tokens (5 min), logged with IP/UA, cannot change passwords or RBAC while impersonating.

### 6.2 Data Export

- `TenantExportService` — SQL dump + file ZIP
- Triggered from tenant detail page
- Queued job, download link via signed URL (7-day expiry)

### 6.3 Soft Delete with Retention

- `PurgeExpiredTenants` scheduled command (daily)
- Checks `deletion_scheduled_at < now()`
- Drops tenant DB, removes files, hard-deletes tenant record
- Auto-export before purge

### 6.4 Analytics Dashboard

- `Superadmin/Analytics/AnalyticsPage` (tabs: Overview, Tenants, Usage, Growth)
- Aggregate stats across tenants: total members, MRR, growth charts

~15 new files

---

## Phase 7: Flutter Mobile Updates

**Goal:** Org selector, dynamic API base URL, tenant branding, white-label support.
**Depends on:** Phase 1 deployed

### 7.1 Org Selector Screen

New feature module: `features/org_selector/`
- `OrgSelectorPage` — user enters org slug or selects from recent
- Resolves to `https://{slug}.fewaoms.com`
- Stores selected org in `SecureStorage`

### 7.2 Dynamic API Base URL

- `AppConfiguration.baseUrl` becomes mutable, sourced from selected org
- `HttpApiClient` Dio base URL updated on org change
- New central API endpoint: `GET fewaoms.com/api/v1/orgs/{slug}` — returns org metadata

### 7.3 White-Label Builds

- Compile-time `--dart-define=ORG_SLUG=myorg` skips org selector
- Parameterized `applicationId` in Gradle and bundle ID in Info.plist
- Build script: `scripts/build_whitelabel.sh`

### 7.4 Key Files

| Action | Files |
|---|---|
| Create | ~8 Flutter files (org_selector feature), `OrgLookupController.php`, build script |
| Modify | `app_configuration.dart`, `http_api_client.dart`, `auth_bloc.dart`, router config, Android/iOS manifests |

---

## Phase 8: Infrastructure & Security

**Goal:** Production-grade SSL, web server, backups, rate limiting.
**Depends on:** Phase 1

### 8.1 SSL

- Wildcard cert for `*.fewaoms.com` (DNS-01 challenge)
- Let's Encrypt per custom domain (certbot/acme.sh automation)
- `SslProvisioningService` triggered on custom domain verification

### 8.2 Nginx

- Central domain config (`fewaoms.com` -> marketing + superadmin)
- Wildcard tenant config (`*.fewaoms.com` -> Laravel app)
- Custom domain template (generated per domain)
- All point to same Laravel app; tenant resolution in PHP

### 8.3 Backups

- `BackupTenantDatabase` command — daily per-tenant DB dumps
- Central DB backed up separately
- Retention: 30 daily, 12 monthly

### 8.4 Rate Limiting

- Per-tenant rate limits based on plan tier
- `TenantRateLimiter` considers tenant ID + plan

### 8.5 Security Checklist

- [ ] No cross-tenant data leaks (DB, cache, files, sessions)
- [ ] Superadmin auth fully separate from tenant auth
- [ ] Sanctum tokens scoped per tenant (in tenant DB)
- [ ] CORS configured per tenant domain
- [ ] No raw tenant input in DB names (SQL injection prevention)

~10 new files

---

## Phase Dependencies & Parallelism

```
Phase 1 (Foundation) ─────┬──> Phase 2 (Superadmin) ──┬──> Phase 4 (Billing)
                           |                            |
                           ├──> Phase 3 (Isolation) ────┼──> Phase 6 (Advanced)
                           |                            |
                           ├──> Phase 5 (Landing CMS)   |
                           |                            |
                           ├──> Phase 8 (Infra)         |
                           |                            |
                           └──> Phase 7 (Flutter) ──────┘
```

**Parallel opportunities:** Phases 2, 3, 5, 8 can all start after Phase 1.

## Minimum Viable Multi-Tenant

**Required for first launch:**
- Phase 1: Full
- Phase 2: Superadmin login + tenant CRUD + provisioning (skip analytics)
- Phase 3: File + queue isolation (skip branding customization)
- Phase 7: Org selector + dynamic base URL (skip white-label)
- Phase 8: Wildcard SSL + Nginx (skip custom domain automation)

**Defer to later:** Phases 4 (billing), 5 (marketing CMS), 6 (impersonation/export/analytics)

## Verification Plan

1. **Phase 1 verification:** Create tenant #1 from existing DB, verify all 60+ routes work at subdomain, run full test suite
2. **Phase 2 verification:** Create a new tenant via superadmin, verify DB created + migrations run + seeded + accessible at subdomain
3. **End-to-end:** Register as user on tenant #2, apply for membership, admin approves, verify complete flow isolated from tenant #1
4. **Mobile:** Install app, select org, login, verify API calls hit correct tenant
5. **Security:** Attempt cross-tenant access (use tenant #1 token on tenant #2 API) — must fail

## Critical Files Reference

| File | Significance |
|---|---|
| `web/bootstrap/app.php` | Route config, middleware, provider registration — most impactful change |
| `web/config/database.php` | Add central connection, tenant connection template |
| `web/config/auth.php` | Add superadmin guard and provider |
| `web/config/tenancy.php` | Primary tenancy configuration (new) |
| `web/routes/web.php` | Gutted to central-only; content moves to tenant.php |
| `web/routes/api.php` | Gutted; content moves to tenant-api.php |
| `web/app/Http/Middleware/CheckModuleEnabled.php` | Add plan-level module enforcement |
| `web/app/Support/Settings/Settings.php` | Cache key isolation (auto via bootstrapper) |
| `web/tests/TestCase.php` | Must init tenant context for all existing tests |
| `app/lib/core/config/app_configuration.dart` | Dynamic base URL for Flutter |
| `app/lib/core/api/http_api_client.dart` | Dio base URL per tenant |
