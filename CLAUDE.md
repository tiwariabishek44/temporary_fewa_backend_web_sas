# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Standing Operating Protocol (read first)

- **Subagent-orchestration model (manager → workers).** The user chats only with the **main agent** (orchestrator), which scopes and decides but does **not** implement inline. All feature code is **delegated to context-rich subagents**. Flow per task: brainstorm/scope with the user → agree → dispatch subagent(s) → integrate + report. One task → ≥1 subagent; multiple independent tasks → fan out concurrent subagents. Scale the roster to task size — add a **review** agent (adversarial diff review), a **ui-mockup** agent (open designs, via `frontend-design`), a **browser-preview** agent (Playwright/Chrome DevTools screenshot-verify), and a **github** agent (PR → merge → `production→main` ff-sync → deploy + verify). When **>2 subagents run in parallel**, add a **tracking/coordination** agent (or orchestrator-track via TodoWrite + Monitor). Every subagent gets the best prompt we can write: full "what & why" context, this file's conventions (API-tester sync, design tokens, envelope helpers), exact paths, and an explicit definition of done — agents must *reason* about context, not just follow literally.

- **Notify the user when a task completes, needs input, or hard-fails.** Follow the full spec in `~/.claude/CLAUDE.md` (`## Desktop notifications: signal when a task completes or needs the user`). Default tool `notify-send -i <icon> "<title>" "<body>"`; escalate to `nsay` only for true urgency. Icons: `dialog-information` (done), `dialog-warning` (need input), `dialog-error` (failure). Title ≤50 chars, body ≤2 lines, lead with the result not the task name.

- **Verify the branch in the same bash invocation as every commit**, and stage explicit paths only (never `git add -A`/`.`). Full rule + recovery steps in `~/.claude/CLAUDE.md` (`## Git: verify the branch immediately before every commit`). Branch can swap mid-session from external processes/IDE/terminals.

### Subagent-driven execution (established 2026-06-02)

How work is run in fix/build sessions — chat happens with the main agent; **execution is done by dispatched subagents**, not inline.

1. **Two layers.** The user converses with the **main agent** for discussion, scoping, and decisions. The main agent orchestrates and integrates results; it does **not** implement the task itself — agreed work is **carried out by dispatched subagents**.
2. **Discuss → delegate.** Each task: agree scope in chat → dispatch subagent(s) → main agent reports back and drives the next decision.
3. **Parallelism.** One task → one subagent. Multiple independent tasks given together → multiple subagents fanned out concurrently (single message, multiple `Agent` calls).
4. **Scale the roster to task size.** Beyond a trivial fix, dispatch specialists alongside the implementer:
   - **Review agent** — adversarial review of the diff (bugs, conventions, regressions).
   - **UI-mockup agent** — visual design when the look is open.
   - **Browser-preview agent** — load the change in a real browser (Playwright / Chrome DevTools MCP) and verify visually before merge.
   - **GitHub agent** — PR, merge, ff-sync `production→main`, deploy + verify.
5. **Smartest possible prompts.** Each subagent gets full context (what we're building and why), the relevant conventions (this file, `AGENTS.md`, API-tester sync, tenant design tokens, envelope helpers), and an explicit definition of done. Agents reason about context; the main agent answers their questions.
6. **Tracking agent when >2 run in parallel.** Once more than two subagents run concurrently, spin up a dedicated tracking/coordination agent to surface consolidated progress so visibility isn't lost.

**Isolation.** The user runs multiple parallel Claude sessions against this repo, so each session/effort works in its **own git worktree** (one per session — more added on request) to avoid clobbering a shared checkout. See `feedback_fix_batch_workflow` + `feedback_parallel_worktree_testing` for the per-worktree `vendor`/`.env`/test-DB setup. This protocol pairs with the superpowers `dispatching-parallel-agents` and `subagent-driven-development` skills.

**Per-task completion flow.** When one task is finished and verified: open a **PR** → **merge to `main`** → **sync to local** (ff-sync `production→main` keeping SHAs identical, update local `main`/`production` refs, push `production` so the runner deploys, then re-sync the working branch from `main` for the next task). Merge+deploy hits production (outward-facing, hard to reverse), so **confirm at the merge/deploy gate** ("PR #X ready — merge + deploy?") unless the user has authorized auto-merge; routine in-worktree steps proceed without asking.

## Account & data removal (Google Play data-deletion compliance)

- Public pages `/account-deletion` + `/data-deletion` (one `PublicRemovalRequestController`, gated by `removal.*` AppSetting toggles + `module:cms_pages`) write a `removal_requests` row; admins action it from `App\Livewire\Admin\Cms\RemovalRequestTable` (perms `cms.removal-requests.view|manage`).
- The two FK-safe transactional actions live in `app/Actions/Account/`: `AnonymizeUserAction` (account removal — strips PII, nulls phone to free it, **tombstones email** since `users.email` is NOT NULL, soft-deletes, kills notifications) and `DeactivatePublicDataAction` (data removal — unlists business listings, keeps account active). `User::canBeNotified()` + the SMS/push guards stop delivery to removed users.

## Project Overview

This is the **Fewa Organization Management System (Fewa OMS)** membership management platform - a bilingual (English/Nepali) Laravel + Livewire application with a REST API for a Flutter mobile app.

**Tech Stack:**
- Backend: Laravel 12, Livewire 3, Sanctum (API auth)
- Frontend: Vite, Tailwind CSS 4
- Database: MySQL
- Queues: Laravel queues for async processing
- Special: Nepali date conversion, certificate generation, payment processing

## Development Commands

### Starting Development Environment
```bash
# Run all services concurrently (server, queue, logs, vite)
composer dev

# Alternative: Start individually
php artisan serve
php artisan queue:listen --tries=1
php artisan pail --timeout=0
npm run dev
```

### Building Assets
```bash
npm run build  # Vite build for production
```

### Testing
```bash
composer test  # Clears config cache and runs PHPUnit test suite
php artisan test  # Run PHPUnit tests directly
```

### Database Operations
```bash
php artisan migrate
php artisan migrate:status
php artisan db:seed --class=RolesAndPermissionsSeeder
php artisan db:seed --class=SuperAdminSeeder
```

### Code Quality
```bash
vendor/bin/pint  # Laravel Pint (PHP CS Fixer)
```

### Useful Tinker Commands
```bash
php artisan tinker

# Generate Sanctum token for API testing
>>> $u = \App\Models\User::where('email','admin@example.com')->first();
>>> $token = $u->createToken('dev')->plainTextToken;
>>> $token  # Use: Authorization: Bearer <token>

# Inspect database schema
>>> Schema::getColumnListing('memberships');
>>> DB::table('membership_types')->take(5)->get();
```

### Route Inspection
```bash
php artisan route:list --name=api --columns=Method,URI,Name,Action,Middleware
php artisan route:list --columns=Method,URI,Name,Action,Middleware
```

## Architecture

### Dual-Stack Design

**CRITICAL RULE:** Admin and User interfaces serve different purposes:
- **Admin Panel**: Server-rendered Laravel routes + Livewire components (NO REST endpoints for admin UX)
- **User/Mobile API**: RESTful `/api/v1/*` endpoints following the API envelope convention
- Both interfaces are bilingual with `_en` and `_ne` suffixes for content fields

### Directory Structure

```
app/
├── Console/Commands/          # Artisan commands
├── Http/
│   ├── Controllers/
│   │   ├── Admin/            # Admin panel controllers (non-API)
│   │   ├── Api/V1/           # REST API v1 controllers (for Flutter app)
│   │   └── Web/              # Public web controllers
│   ├── Middleware/           # Custom middleware
│   └── Requests/             # Form request validation
├── Jobs/                     # Queue jobs (e.g., Membership renewal)
├── Livewire/
│   └── Admin/                # Admin panel Livewire components
├── Mail/                     # Mailable classes
├── Models/                   # Eloquent models
├── Providers/                # Service providers
├── Services/                 # Business logic services
│   ├── Admin/
│   ├── Auth/
│   ├── Certificates/         # Certificate generation
│   ├── Documents/
│   ├── Membership/
│   ├── Payments/
│   ├── Pricing/
│   └── PublicSite/
└── Support/                  # Helper utilities
    ├── Api/                  # API envelope helpers
    ├── Calendar/             # Nepali date conversion
    ├── Content/              # Content helpers
    ├── Media/
    ├── Membership/
    ├── Permissions/          # RBAC helpers
    ├── Pricing/
    ├── Reports/
    ├── Settings/
    ├── Sms/
    └── Theme/

routes/
├── api.php                   # API routes (/api/v1/*)
├── web.php                   # Web routes (admin, public, user dashboard)
└── console.php               # Artisan commands

resources/
├── views/
│   ├── admin/                # Admin panel Blade views
│   ├── public/               # Public website views
│   ├── user/                 # User dashboard views
│   ├── livewire/admin/       # Livewire component views
│   └── components/           # Blade components
├── css/
└── js/

database/
├── migrations/
├── seeders/
└── factories/

tests/
├── Feature/                  # Feature tests (HTTP, Livewire)
└── Unit/                     # Unit tests

docs/                         # Comprehensive project documentation
├── findings/                 # Agent analysis files
├── plan/                     # Implementation plans
└── implementations/          # Completed task documentation
```

### Core Domain Models

**Users & Membership:**
- `User` - Authentication (both web and API via Sanctum)
- `Member` - Membership profile linked to User (`users.is_member` flag)
- `Membership` - Term-based membership records (per renewal cycle)
- `MembershipType` - Admin-defined membership categories
- `MembershipRequest` - New/renewal membership applications

**Documents & Requirements:**
- `DocumentType` - System document types (Pan, Registration, etc.)
- `MembershipTypeDocumentRequirement` - Required docs per membership type
- `MemberDocument` - Member's uploaded documents
- `MembershipRequestDocument` - Documents attached to requests

**Payments & Invoicing:**
- `Invoice` - Auto-generated invoices (renewal D-30, configurable)
- `Payment` - Payment records (manual slips, online payments)
- `PaymentMethod` - Available payment channels

**Content Management:**
- `News`, `Notice` - Bilingual announcements
- `HomePage`, `AboutPage`, `ContactPage`, `PrivacyPolicyPage`, `TermsPage` - CMS pages
- `Banner`, `BannerSlot` - Dynamic banners
- `MediaAlbum`, `MediaItem` - Photo galleries

**Pricing:**
- `PriceCategory`, `PriceItem`, `PriceItemTier` - Price catalog (NPR only)

**Board & Governance:**
- `BoardMember`, `VisionPage` - Organization leadership

**RBAC:**
- `AdminUser` - Admin panel users
- `Role`, `Permission` - Permissions-first RBAC (roles bundle permissions)

**Certificates:**
- `CertificateTemplate`, `CertificateTemplateField`, `CertificateIssue` - PDF certificate generation

**Notifications:**
- `Notification`, `NotificationRead`, `DeviceToken` - In-app + push notifications (optional SMS via Fewatech Teams)

### Key Patterns

1. **Bilingual Content**: Models with translatable fields use `_en` and `_ne` suffixes (e.g., `title_en`, `title_ne`)
2. **API Envelope**: All API responses use a consistent envelope format (see `app/Support/Api/`)
3. **Service Layer**: Business logic lives in `app/Services/`, not controllers
4. **RBAC**: Permissions are checked via middleware `admin.permission:permission.name`
5. **Private Files**: Gated through signed URL controller (`files.private` route)
6. **Publishing States**: Content follows `draft → published → archived` workflow
7. **Membership Lifecycle**: Users → Membership Requests (with docs) → Admin Approval → Payment → Active Membership
8. **Renewal Queue**: Auto-invoice generation at D-30 with reminders at D-14, D-3, D0 (admin-configurable)

### Module Registry & Sectors (added 2026-05-08)

Modules and sectors are managed by `config/modules.php` (manifest) + `App\Support\Modules\ModuleRegistry` + DB pivots `sectors`, `module_sector`, `tenant_module`. All install/uninstall transitions go through `App\Services\Modules\ModuleStateService::setInstalled`. See `docs/30-modules/module-registry.md` for the full mental model.

Key invariants:
- Module existence is code-defined; sector membership is DB-defined.
- `tenant_module` is the canonical install state; `app_settings.modules.*` is a mirror for the fast middleware path.
- `CheckModuleEnabled` middleware: plan ∧ tenant_module → allow; otherwise 404.
- Provisioning is async and instrumented via `tenant_provisioning_logs`. The Livewire `TenantProvisioningPage` polls every 2s.

## API Conventions

### Base Path
All API routes: `/api/v1/*`

### Authentication
- Uses Laravel Sanctum with Bearer tokens
- Public endpoints: No auth required
- Protected endpoints: `Authorization: Bearer <token>`

### Response Envelope
All API responses use `App\Support\Api\ApiResponse` and follow this structure.
There is **NO** top-level `success` boolean and **NO** top-level `errors` array —
on success `error` is `null`:
```json
{
  "data": { ... },
  "meta": { ... },
  "error": null
}
```
On failure `data` is `null` and `error` is populated:
```json
{
  "data": null,
  "meta": { "request_id": "..." },
  "error": { "code": "VALIDATION_ERROR", "message": "...", "details": { } }
}
```

### Localization
- Request locale via `?lang=en` or `?lang=ne` query parameter
- Fallback to user's preferred locale or app default
- All bilingual fields return appropriate `_en` or `_ne` values

### Pagination
- Cursor-based pagination for lists, built via `ApiResponse::paginated($data, $paginator, $meta)`.
- Every cursor list emits BOTH cursor shapes for backward compatibility: flat
  `meta.next_cursor` / `meta.prev_cursor` AND nested `meta.cursors.{next,prev}`.
  (Older callers shipped only one of the two; the helper now always emits both.)

### Error Responses
Follow the same envelope with `data: null` and a populated `error` object
(`error.code`, `error.message`, `error.details`).

## Testing

### Test Organization
- `tests/Feature/Admin/` - Admin panel Livewire and policies
- `tests/Feature/Api/V1/` - API endpoint tests (envelope, JSON structure)
- `tests/Unit/` - Service layer tests (MemberCodeService, InvoicingService, etc.)
- `tests/Feature/Auth/` - Authentication flows
- `tests/Feature/Storage/` - Private file access control

### Test Conventions
- Use factories and minimal seeders (roles/permissions)
- Assert API envelope shape, keys, and types
- Test both `?lang=en` and `?lang=ne` for bilingual content
- Mock external services (SMS, payment gateways)

### Running Tests
PHPUnit configuration in `phpunit.xml` uses MySQL database `lak_100` for testing.

## Local dev & test environment (standing rules)

Hard-won rules for this box. Each one has already cost a session real time — follow them before you debug anything, and never "fix" code to work around one.

### Databases

1. **NEVER run `migrate:fresh`, `db:wipe`, or any destructive DB command against the shared server on `127.0.0.1:3306`.** `fewaoms_central`, `oms_*` and `lak_*` are shared across parallel Claude sessions AND other projects on this machine. Wiping one destroys someone else's in-flight work.

2. **Concurrent test sessions deadlock the shared :3306 server.** Signature — raised from `tests/Concerns/RefreshTwoDatabases.php:38` during the tenant `migrate:fresh`:
   ```
   SQLSTATE[40001]: Serialization failure: 1213 Deadlock found ... (SQL: drop table ...)
   SQLSTATE[42S02]: Base table or view not found: 1146 Table '<db>.news' doesn't exist
   ```
   This is **infrastructure noise, not a code failure.** Every test in the process fails (even pure in-memory ones), because `migrate:fresh` throws in `setUp()` and `RefreshDatabaseState::$migrated` never flips, so each test retries it. **Do not change a test to make it pass.** Give your session its own throwaway DB container instead (below).

3. **`tenants:migrate` / tenant `migrate:fresh` DO NOT WORK on local MariaDB (10.11).** The `2026_07_07+` hybrid-JSON-i18n wave emits `CAST('null' AS JSON)`, which MariaDB rejects:
   ```
   SQLSTATE[42000]: 1064 ... near 'JSON)))) STORED NOT NULL'
   ALTER TABLE `news` ADD COLUMN `title_en` ... GENERATED ALWAYS AS
     (JSON_UNQUOTE(NULLIF(JSON_EXTRACT(`title`,'$.en'), CAST('null' AS JSON)))) STORED NOT NULL
   ```
   Consequence: **a fresh tenant DB cannot be provisioned from `main` on MariaDB**, and the tenant test suite cannot run on one. Use **MySQL 8** for test DBs.

4. **Throwaway test DB (one per session, its own port).** `phpunit.xml` now **fails closed** — it ships `DB_HOST=disabled.invalid`, `DB_PORT=1` and placeholder DB names, so a run that doesn't point itself at a real DB errors out instead of silently hitting `:3306`. Supply your own via **inline `DB_*` env vars**, which override the `<env>` block:
   ```bash
   DB_HOST=127.0.0.1 DB_PORT=<port> DB_DATABASE=<slug>_101 \
   DB_CENTRAL_DATABASE=<slug>_100 DB_USERNAME=root DB_PASSWORD=root \
     vendor/bin/phpunit tests/Feature/...
   ```
   **Do NOT copy `phpunit.xml` → `phpunit.<slug>.xml`.** That was the old advice; inline env vars are strictly safer (nothing to accidentally commit) and sidestep the `--configuration` ambiguity in §5 entirely. In particular do **not** "git-exclude it" — in a worktree, `.git/info/exclude` resolves to the **shared main checkout's** exclude file (see §8).

   Docker is **not installed on this box**. Either run a second `mysqld` from the Homebrew MySQL binary with its own datadir + port, or use `scripts/testdb-up.sh` if Docker is ever available (that script is Docker-only). If you do run mysqld manually, note macOS's **103-char socket path limit** — put the socket at `/tmp/ms<port>.sock` and keep only the datadir in the scratchpad. Remember §3: **MySQL 8+, never MariaDB.**

5. **Never run `php artisan test --configuration=...`; invoke `vendor/bin/phpunit` directly.** Artisan **prepends its own `--configuration=phpunit.xml`**, so PHPUnit receives the flag twice and warns `Option --configuration cannot be used more than once`. It works only because **PHPUnit's last flag wins** — if the *first* ever won, every run would `migrate:fresh` the **shared `lak_100`/`lak_101` on :3306** and destroy other sessions' work. Never wave that warning off as noise.

   **PROVE the run hit your own DB** — don't assume. Query your instance for its port and table count (`SELECT @@port;` and a count over `information_schema.tables` for your two schemas, which must be > 0), and confirm the shared `:3306` schemas are untouched afterwards (`fewaoms_central`, `lak_100`, `lak_101`, `oms_20` — recorded at 45/45/210/22 tables on 2026-07-19). Tear down your instance and remove its datadir when done.

### Worktrees

6. **NEVER run `composer dump-autoload` from a worktree** — it repoints the shared `web/vendor` baseDir and breaks the main checkout.

7. **A worktree may autoload the shared `web/vendor` and silently test MAIN's code** (a false negative — your fix is never loaded). Give the worktree a real vendor with `cp -al web/vendor <wt>/vendor` (hardlinks, instant; `$baseDir` is computed at runtime, so no dump-autoload needed) and verify with a negative control, e.g. `php -r 'require "vendor/autoload.php"; echo (new ReflectionClass("Tests\TestCase"))->getFileName();'` — it must print the worktree path.

8. **A worktree's `.git/info/exclude` IS the shared main checkout's.** `git rev-parse --git-path info/exclude` from inside a worktree resolves to the **common** `.git/info/exclude`, not a per-worktree file — `info/` is not per-worktree. Writing to it from a worktree silently edits the exclude file **every parallel session shares**. So never "git-exclude" a scratch file from a worktree: put it in the session scratchpad outside the repo, or, if you genuinely want a per-worktree exclude, write `.git/worktrees/<name>/info/exclude` explicitly. (This bit a verify agent on 2026-07-19 that was following the old §4 "git-exclude it" advice; the file was restored. §4 no longer tells you to create that file at all.)

9. **`public/build` is gitignored, so a fresh worktree has NO Vite manifest.** Serving it can 500 inside `@vite(...)` for reasons unrelated to your change — which reads as a false bug confirmation. Before browser-testing: `cp -r web/public/build <worktree>/public/build`. And never emit a bare `@vite(...)`: keep the `app()->environment('testing')` / `file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot'))` guard so a missing manifest degrades instead of 500ing. **A copied-in `public/build` can also be STALE** — an older manifest that lacks a newer entry (e.g. `resources/js/web-push.js`) throws `Unable to locate file in Vite manifest`, which reads as a bug in the view rather than a stale artefact. This is why the guard must exclude `testing` too, not merely check that a manifest exists.

### Livewire & layouts

10. **A full-page Livewire component MUST declare a layout** — either `#[Layout('layouts.x')]` on the class **or** fluently `->layout('layouts.x', [...])` at the end of `render()`. **Grep for BOTH forms before concluding one is missing.** With neither, Livewire v3 falls back to its default `components.layouts.app` view, which this app does not ship → `MissingLayoutException` → **HTTP 500**. (`/dashboard/invoices` broke exactly this way; `DashboardTabs` looked broken but was already fine via the fluent form.)

11. **`Livewire::test()` renders only the component FRAGMENT, not the layout.** It can never prove a layout, footer, bottom bar, or `<head>`. Use HTTP smoke tests — `$this->actingAs($user, 'web')->get('http://tenant.host/path')` — for anything layout-related.

12. **Assert the SPECIFIC marker you care about, not merely that *some* layout rendered.** `MemberInvoicesRouteTest` asserted exactly one `<!DOCTYPE html>` — which proves "a layout ran", so it stayed green after the pages moved from `layouts.dashboard` to `layouts.you`, and would stay green if someone silently moved them back. Pin the thing you mean: `data-you-page-header` present **and** `data-dashboard-sidebar` absent. Same class of hole as the three regressions PR #281 shipped: **all tests were green precisely because nothing asserted the feature still existed.** When you delete/relocate a UI host, grep for what was ONLY there (`grep -rn 'data-webpush-enable\|__FEWA_WEBPUSH__'`), and leave a test behind for each thing you found.

13. **The public layout ships no Phosphor icon font and (by default) no Alpine** — Alpine only arrives where Livewire auto-injects its bundle (i.e. on pages that render a Livewire component). **But a view can pull both in through a COMPONENT**: `<x-image-cropper>` is Alpine (`x-data`, `x-teleport`) **and** Phosphor (`ph ph-*`). Grepping the view itself for `x-data` is NOT sufficient — check what its components render before moving a page to a layout that lacks them.

### CI

14. **This repo has NO CI checks** (`gh pr checks` → "no checks reported"). Nothing runs your tests after you push. **Run them before you merge, or the test is decorative.**

## Documentation Structure

The `/docs` directory contains comprehensive specifications:
- `00-foundation/` - Product overview, IA, RBAC, localization
- `10-design/` - Design system, UI components, page templates
- `20-architecture/` - Technical blueprint, data models, API specs, auth, notifications
- `30-modules/` - Per-feature specifications and API definitions
- `40-quality/` - NFRs, security/compliance, test plan, acceptance criteria
- `50-ops/` - Deployment, CI/CD, monitoring, backups

**Agent Workflow Reference**: See `AGENTS.md` for the prescribed READ → FINDINGS → PLAN → IMPLEMENT → TEST → DOCUMENT workflow that agents should follow when implementing features.

### Agent Documentation Pattern
When implementing features, agents create three types of files:
1. `docs/findings/findings-YYYYMMDD-HHMM-task-slug.md` - Analysis of current state vs specs
2. `docs/plan/plan.md` - Detailed implementation plan (single file, overwritten each cycle)
3. `docs/implementations/impl-YYYYMMDD-HHMM-task-slug.md` - What was shipped

## Important Constraints

1. **No Admin REST API**: Admin functionality must use Livewire components, not REST endpoints
2. **API Tester Sync (non-negotiable)**: When adding/changing/removing any `/api/v1/*` route, you MUST also append/edit the matching entry in `database/seeders/ApiEndpointDescriptionsSeeder.php`. The seeder is idempotent and preserves human-edited descriptions via the `<!-- auto-seeded -->` marker. Local: run `php artisan apis:sync && php artisan db:seed --class=ApiEndpointDescriptionsSeeder`. Deploy pipeline runs both. See `AGENTS.md` § "API Tester Registration" for full rules.
3. **NPR Currency Only**: All pricing is in Nepali Rupees
3. **Term-Based Memberships**: Each renewal creates a new `Membership` record
4. **Admin Approval Required**: Membership activation requires both admin approval AND confirmed payment
5. **Bilingual First**: All user-facing content must support both English and Nepali
6. **Permissions-First RBAC**: Check permissions, not roles (roles are just bundles)
7. **Private File Security**: Documents must go through signed URL controller, never direct storage access
8. **Queue Jobs**: Long-running tasks (notifications, renewals) must use queues

## Special Features

### Nepali Date Conversion
Uses `proshore/nepali-date-converter` package. Helper methods available in `app/Support/Calendar/`.

### Certificate Generation
Custom PDF certificate generator in `app/Services/Certificates/`. Templates are WYSIWYG-designed in admin panel.

### Payment Processing
Supports both manual slip uploads and online payment webhooks. All payments linked to invoices.

### Notification System
- In-app notifications (database-backed)
- Push notifications via FCM (optional)
- SMS via Fewatech Teams SMS API (optional)

### Member Code Generation
Sequential member codes with configurable prefix/suffix (e.g., `OMS-2025-001`). See `app/Services/Membership/MemberCodeService.php`.

## Common Gotchas

- **Migrations**: Always implement reversible `down()` methods
- **Foreign Keys**: Add indexes for foreign keys and frequently filtered columns
- **Enum Values**: Document all enum values in migration comments
- **Default Values**: Set defaults for non-nullable columns in migrations
- **Guard Names**: Admin uses `admin` guard, users use `web` guard
- **API Versioning**: All API routes are under `v1` namespace - future versions will be `v2`, etc.
- **Livewire Lifecycle**: Be mindful of mount/hydrate/updated hooks
- **Queue Workers**: Must be running for async jobs (renewals, notifications)
- **`@push('head')` from a `<body>` component is silently dropped**: the public layout flushes `@stack('head')` inside `<head>`, *before* the body renders. Any component included in the body (e.g. `<x-public.news-ticker />`) that does `@push('head')` adds nothing — the pushed `<style>`/`<script>` never appears, with no error. Symptom: an inline `animation:`/class references a keyframe/style defined only in that dropped block → the element renders but sits **static**. (This is why the news-ticker marquee didn't scroll — `@keyframes` was pushed to `head` and vanished; `curl <page> | grep -c '@keyframes name'` returned 0 while `animation:` was present.) Fix: put the `<style>` **inline in the component body** (browsers accept `<style>` in `<body>`), or use `@push('scripts')` (the `scripts` stack flushes at the *end* of `<body>`, after the component, so it works). Bonus for CSS marquees: render the items in **two copies** + `w-max` on the track so `translateX(-50%)` loops one copy seamlessly, and drive duration from content width for a constant px/sec speed rather than a fixed duration.

## File Locations

- Environment config: `.env` (copy from `.env.example`)
- Vite config: `vite.config.js`
- PHPUnit config: `phpunit.xml`
- Composer scripts: `composer.json` (includes `dev` and `test` shortcuts)
- Package management: `composer.json` (PHP), `package.json` (Node)

## External Integrations

- **SMS**: Fewatech Teams SMS API (optional; per-tenant `tsk_live_` bearer token stored as an encrypted tenant secret. Prepaid points wallet + top-up requests. Client contract `App\Support\Sms\Contracts\SmsClient` → `FewatechTeamsSmsClient`)
- **Push Notifications**: Firebase Cloud Messaging (optional)
- **Payments**: Webhook-based payment gateway integration
- **Excel Import**: PHPSpreadsheet for bulk member imports

## Development Workflow

1. Read relevant specs in `/docs` directory
2. Write findings document analyzing current state
3. Get approval and write implementation plan
4. Create feature branch: `feature/<module>-<slug>-<issue>`
5. Implement with tests
6. Run test suite: `composer test`
7. Document what shipped in implementations file
8. Create PR linking findings → plan → implementation docs

## Key Configuration

- App locale: Defaults in `config/app.php`, user preference in `users.preferred_locale`
- Storage: Public files in `public/`, private files in `storage/app/private/`
- Guards: `web` (users), `admin` (admin panel), `sanctum` (API)
- Queues: Use for renewals, notifications, bulk operations
- Renewals: Auto-invoice timing configurable in settings (default D-30, D-14, D-3, D0)
