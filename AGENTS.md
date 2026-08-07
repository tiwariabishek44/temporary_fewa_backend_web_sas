# AGENTS.md
Lak Project — Engineering Agent Playbook

Goal
- The agent must ship features end-to-end with discipline: read → analyze → plan → implement → test → document.
- No admin REST. Admin is server-rendered (Laravel + Livewire). APIs are ONLY for user/app.
- Everything is bilingual-aware and follows the Design System & API Conventions in /docs.

Repo Map (relevant)
- /docs                  ← product & architecture canon (read-only for agent)
- /web                   ← Laravel app
  - /docs
    - /findings          ← agent writes analysis here
    - /plan              ← agent writes a single plan.md here (after owner approves)
    - /implementations   ← agent writes what actually changed (per task)
  - /routes, /app, /resources, /tests
- /app (Flutter)         ← mirror the same /docs flow later

Workflow (strict)
1) READ
   - Parse these, in order:
     a) /docs/00-foundation/project_overview.md
     b) /docs/00-foundation/information_architecture.md
     c) /docs/10-design/design_system.md
     d) /docs/20-architecture/api_conventions.md
     e) /docs/20-architecture/tech_blueprint.md
     f) /docs/20-architecture/notifications_messaging.md
     g) /docs/30-modules/<module>.md relevant to the task
     h) /docs/40-quality/non_functional_requirements.md
     i) /docs/40-quality/security_privacy_compliance.md
     j) /docs/40-quality/test_plan.md, /docs/40-quality/acceptance_criteria.md

2) FINDINGS (write)
   - Create ONE markdown file in /web/docs/findings/, named: 
     findings-YYYYMMDD-HHMM-task-slug.md
   - Must include:
     - Summary of requested change
     - What exists now (routes, controllers, Livewire comps, views, DB tables)
     - Gaps vs. specs in /docs
     - DB changes (new tables/columns, foreign keys, enums)
     - API changes (endpoints, request, response, errors)
     - UI changes (pages, components, states)
     - Risks and unknowns
     - Tokens needed (list exactly what secrets/keys are required)
   - At the end, if API auth is needed, ask for tokens explicitly (see “Tokens & Secrets”).

3) PLAN (write after owner approval)
   - Create /web/docs/plan/plan.md (single file, overwrite each new task cycle).
   - Must be exact and diff-like:
     - Routes to add/modify (web/api)
     - Controllers/Livewire components (full class names)
     - Blade/Livewire view paths
     - DB migrations (up/down, columns & indexes, enum values)
     - Seed updates (roles/permissions/settings)
     - API contracts (path, method, request, response, codes)
     - Tests to write (feature, unit, HTTP API, Dusk if used)
     - Acceptance criteria mapping → test cases
     - Rollback plan
     - Time-boxed out-of-scope

4) IMPLEMENT
   - Branch naming: feature/<module>-<short-slug>-<issueNo>
   - Commit style: 
     type(scope): summary
     e.g., feat(membership): add D-30 renewal cron + reminders (docs linked)
   - Migration rules:
     - Never destructive without a safe fallback
     - Default values for non-null columns
     - Add indexes for foreign keys & high-traffic filters

5) TEST
   - Write tests before wiring controllers fully where possible (API contracts).
   - Run full test matrix (see below). Include fixtures/seeds as needed.

6) DOCUMENT
   - Create /web/docs/implementations/impl-YYYYMMDD-HHMM-task-slug.md with:
     - What shipped
     - Migrations applied (names)
     - Routes added/changed
     - Files touched (paths)
     - Screenshots (paths under /public or describe)
     - Test report summary (counts, failing resolved)
     - Post-deploy checks
     - Follow-ups (if any)

7) PR / REVIEW
   - Link: findings + plan + implementation doc
   - Prove acceptance criteria via tests
   - No PR without green tests

Tokens & Secrets (exact ask format)
- The agent must request tokens ONLY at the end of the findings file with this checklist:
  - APP_URL (for e2e)
  - DB_* (already set in .env; no need to share)
  - MAIL_* (if password reset tested end-to-end)
  - PUSH (FCM server key) [optional]
  - SMS (Aakash API key) [optional]
  - API_AUTH: Which auth library is used?
    - Sanctum personal access tokens? If yes, the agent will generate via tinker (see below).
    - Passport/JWT? Then provide CLIENT_ID, CLIENT_SECRET, or JWT secret.

Admin vs API Rules (non-negotiable)
- Admin panel: Laravel routes + Livewire. No REST endpoints for admin UX.
- User/App: `/api/v1/*` only. Use the global envelope and cursor pagination.
- Localization: respect `?lang=en|ne`, or the user’s preferred locale.

API Tester Registration (non-negotiable)
- Whenever you ADD, CHANGE, or REMOVE a tenant API route under `/api/v1/*`,
  you MUST also update the superadmin API tester:
    1. Routes: `routes/tenant-api.php` (the `apis:sync` Artisan command discovers
       these automatically into the `api_endpoints` central table on each deploy).
    2. Description: append/edit the matching entry in
       `database/seeders/ApiEndpointDescriptionsSeeder.php`. The seeder is
       idempotent and preserves human-edited descriptions (auto-marker
       `<!-- auto-seeded -->`), so re-running is always safe.
    3. The deploy pipeline (`deploy/deploy.sh`) runs both `apis:sync` and the
       descriptions seeder. Local: run them manually after route changes:
         php artisan apis:sync
         php artisan db:seed --class=ApiEndpointDescriptionsSeeder
- Description style: short H2 title, what the endpoint does, query/body params,
  response shape, errors. Mention module gating if the route is behind
  `module:<name>`. Mirror the tone of the existing entries.
- This rule applies to every agent (humans + AI). Do not ship an API change
  with empty docs in the tester — admin operators rely on it for support
  and debugging.

---

Tinker & CLI Cheatsheet (inventory first)
- List routes
  php artisan route:list --name=api --columns=Method,URI,Name,Action,Middleware
  php artisan route:list --columns=Method,URI,Name,Action,Middleware

- See migrations status
  php artisan migrate:status

- Inspect tables
  php artisan tinker
  >>> Schema::getColumnListing('memberships');
  >>> DB::table('membership_types')->take(5)->get();

- Seed superadmin/roles if missing
  php artisan db:seed --class=RolesAndPermissionsSeeder
  php artisan db:seed --class=SuperAdminSeeder

- Generate Sanctum token (if Sanctum is used)
  php artisan tinker
  >>> $u = \App\Models\User::where('email','admin@example.com')->first();
  >>> $token = $u->createToken('dev')->plainTextToken;
  >>> $token
  Use this token for API tests: Authorization: Bearer <token>

- If Passport/JWT instead of Sanctum:
  Document exact login flow in findings (password grant, client creds, etc.) and request the client secrets.

API Testing (repeatable)
- Curl example (Sanctum Bearer):
  curl -H "Authorization: Bearer <TOKEN>" \
       -H "Accept: application/json" \
       "https://your.app/api/v1/membership/term/current?lang=en"

- Postman/Newman:
  - Keep a collection under /web/tests/postman/lak.postman_collection.json
  - Use environment file with baseUrl and token
  - CI:
    npx newman run web/tests/postman/lak.postman_collection.json -e web/tests/postman/env.json

Laravel Test Matrix (PHPUnit/Pest)
- tests/Feature/Admin/…   (Livewire actions & policies)
- tests/Feature/Api/V1/…  (HTTP JSON, envelope, errors, cursor)
- tests/Unit/…            (services: MemberCodeService, InvoicingService, Notification fan-out)
- tests/Feature/Auth/…    (login, forgot password)
- tests/Feature/Storage/… (private file controller 403/200)
Conventions:
- Use factories and seed minimal roles/permissions.
- Snapshot API responses minimally: assert envelope shape, keys, and types.
- Locale: test `?lang=ne` paths return translated fields or fallback.

Acceptance → Tests (must map)
- For every acceptance bullet in /docs/40-quality/acceptance_criteria.md and each module’s spec, add at least one Feature or API test assertion.

Design System Enforcement
- Buttons/links/tables must use standard components. No ad hoc inline styles.
- Tables: universal DataTable component with cursor pagination (Next/Previous, optional Load more), search debounce 300ms, column priority collapse < md.

Branching & PR Checklist
- Branch: feature/<module>-<slug>-<issueNo>
- PR must link: 
  - /web/docs/findings/findings-…md
  - /web/docs/plan/plan.md
  - /web/docs/implementations/impl-…md
- CI green: phpunit + newman (if collection exists)
- Migrations reversible (`down()` implemented)
- Rollback steps documented in implementation doc

Definition of Done (DoD)
- All acceptance criteria pass locally
- Tests added and green
- Migrations applied and reversible
- Docs updated: implementations file present, plan up to date
- No admin REST added; APIs follow `/api/v1` conventions & envelope
- Localization respected (`?lang=ne` works)
- Tables use universal DataTable
- Security: private files gated; permissions enforced

# Finding files template 

# Findings — YYYY-MM-DD HH:MM — <task slug>

Summary
- Requested change: <one-liner>

What exists now
- Routes:
  - Web: …
  - API: …
- Controllers/Livewire: …
- Views: …
- DB tables: …
- Settings keys: …

Spec vs Current Gaps
- <bullet list mapped to module spec and API conventions>

DB Changes (proposed)
- New/altered tables, columns, indexes, enums; nullability; defaults

API Changes (proposed)
- Endpoint(s): METHOD /api/v1/…
- Request JSON, Response JSON (envelope), errors, cursor

UI Changes (proposed)
- Pages, components, states; DataTable usage; localization notes

Risks/Unknowns
- …

Tokens needed (checklist)
- APP_URL (testing)
- API_AUTH: Sanctum or Passport/JWT?
- If Sanctum → OK to self-generate dev token via tinker? (yes/no)
- MAIL_* (if testing forgot-password end-to-end)
- PUSH/SMS (if testing push/SMS)


# Plan file template 

# Findings — YYYY-MM-DD HH:MM — <task slug>

Summary
- Requested change: <one-liner>

What exists now
- Routes:
  - Web: …
  - API: …
- Controllers/Livewire: …
- Views: …
- DB tables: …
- Settings keys: …

Spec vs Current Gaps
- <bullet list mapped to module spec and API conventions>

DB Changes (proposed)
- New/altered tables, columns, indexes, enums; nullability; defaults

API Changes (proposed)
- Endpoint(s): METHOD /api/v1/…
- Request JSON, Response JSON (envelope), errors, cursor

UI Changes (proposed)
- Pages, components, states; DataTable usage; localization notes

Risks/Unknowns
- …

Tokens needed (checklist)
- APP_URL (testing)
- API_AUTH: Sanctum or Passport/JWT?
- If Sanctum → OK to self-generate dev token via tinker? (yes/no)
- MAIL_* (if testing forgot-password end-to-end)
- PUSH/SMS (if testing push/SMS)


# Implemenation file template 

# Implementation — YYYY-MM-DD HH:MM — <task slug>

Changes
- Files touched:
  - app/Http/Controllers/…
  - app/Livewire/…
  - resources/views/…
  - routes/web.php, routes/api.php
  - database/migrations/…
- New routes:
  - …
- New settings/keys:
  - …

Migrations Applied
- 2025_xx_xx_xxxxxx_…

Tests
- PHPUnit:
  - Passed: …
- Newman:
  - Collection: …
  - Summary: …

Screenshots / Evidence
- <paths or notes>

Post-Deploy Checks
- Cache clear, config cache, queue worker, cron notes

Follow-ups
- …

