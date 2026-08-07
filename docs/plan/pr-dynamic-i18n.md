# PR: Dynamic i18n / Terminology System (`feature/dynamic-i18n`)

**Flag:** `dynamic_i18n` (env `DYNAMIC_I18N_ENABLED`, default **OFF**) · **Base:** up to date with `origin/main`

## What this delivers
A superadmin-controlled, tenant-overridable, up-to-5-language translation + content system, layered **over** the existing `_en`/`_ne` system so nothing changes until the flag is turned on.

- **Registry** (`languages`, central DB): superadmin manages active languages (en/ne/ko seeded + 2 slots), one default; drives everything.
- **UI terminology overlay**: `translations` (central master) + tenant overrides (each tenant DB) layered over `lang/*.php` via a custom loader — fallback `tenant → master(locale) → master(default) → file → key`; compiled + cached per (tenant,locale), version-busted. Flag OFF ⇒ pure file values, **zero** translations-table reads.
- **Management UIs**: superadmin languages CRUD + master editor + `i18n:import-master`; tenant "override any string" editor (perm `settings.terminology.manage`).
- **Content data (85 tables)**: hybrid JSON — `{en,ne,ko}` canonical column + **STORED generated** `_en/_ne/_ko` columns (indexed). Reads/API/Flutter/347 tests unchanged; adding a language = 0 table ALTERs; generated-column expression is null-safe (`NULLIF(...,CAST('null' AS JSON))`). 4 columns consciously excluded (tax IDs, snapshots — see `p3-excluded-columns.md`).
- **Mobile API**: `GET /api/v1/i18n/{locale}` (ETag/304, per-tenant overlay) + `GET /api/v1/i18n` (language picker). The 8 Flutter apps have a flag-gated dual-mode loader (dynamic overlay over bundled ARB).

## Test evidence
- `tests/Feature/I18n/` — **700+ tests green** (flag-OFF parity incl. zero-DB-reads assertion, overlay precedence, registry invariants, RBAC, null-safe migration, `$guarded` mass-assignment, per-model hybrid round-trips, API ETag/304). Run: `DB_DATABASE=fewaoms_test_i18n_tenant DB_CENTRAL_DATABASE=fewaoms_test_i18n php -d memory_limit=3072M vendor/bin/phpunit -c phpunit.xml tests/Feature/I18n/`.
- main's mobile-app-download feature + our home_pages conversion verified together.

## Deploy steps (⚠️ runs schema changes on EVERY tenant DB — not "inert")
Even with the flag OFF, the migrations physically convert 85 content tables per tenant to generated columns + backfill JSON. Sequence:
1. **Snapshot/backup first** (`deploy/pre-deploy-snapshot.sh`) — the tenant migration is heavy and mostly-but-not-trivially reversible.
2. Deploy code.
3. Central migrate: `php artisan migrate --force` (adds `languages`, `translations`).
4. **Tenant migrate: `php artisan tenants:migrate --force`** — converts all 85 content tables in every tenant DB (JSON add → backfill → generated columns). Time scales with tenant count × data volume; consider batching/off-peak.
5. Re-seed the new permission per tenant: `php artisan tenants:run "db:seed --class=RolesAndPermissionsSeeder --force"` (grants `settings.terminology.manage`; fail-closed until run — page 403s, nav hidden).
6. Optional: `php artisan i18n:import-master` to pre-populate the master editor from the current `lang/*.php` files (skips file-identical values by default).
7. Leave `dynamic_i18n` **OFF**. Turn on per-tenant (AppSetting `i18n.dynamic_enabled`) or globally (`DYNAMIC_I18N_ENABLED=true`) only after smoke-testing, module by module.

## Rollback
- Flag: set OFF → instant revert to file behavior (content generated columns still serve `_en/_ne` transparently).
- Migrations: each hybrid migration has a reversible, data-preserving `down()` (verified). Full revert = `tenants:migrate:rollback` the hybrid batch (restores plain suffix columns from JSON) + rollback central. Snapshot is the safety net.

## Ships alongside (separate PRs)
- `fix/news-grid-empty-state` — news_grid 500 + 10 bare-key `__()` collision fixes (independent bugfix; also unblocks local macOS testing).
- `test/subdomain-harness` — local multi-tenant subdomain test harness.

## Known follow-ups (non-blocking)
- **Web-key ↔ ARB-getter convention**: app overrides only apply when a web translation key matches the app's ARB getter name; infra is inert/safe until a mapping convention is agreed.
- ~130 admin-panel bare-key `__()` collisions enumerated for a later sweep (latent on Linux; live 500s only on case-insensitive dev FS).
- P4: generic dynamic-Forms end-user per-locale rendering (content admin forms already KO-gated).
