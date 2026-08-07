# App Store + Modules Overhaul — Design

**Date:** 2026-05-26
**Branch:** `feature/app-store-modules-overhaul`
**Goal:** Make modules a coherent, single-flow system — sector is the gate, install-state is the source of truth, web/admin/mobile menus all derive from the same place, plan-gate code is removed.

## Why

Today the module system has four overlapping truths:
- `config/modules.php` (catalog)
- `module_sector` pivot (visibility per sector)
- `tenant_module` pivot (per-tenant install state)
- `app_settings.modules` JSON (fast mirror)

Two gates ship:
- **Plan gate**: dead — `Tenant::planAllowsModule()` returns `true` unconditionally.
- **Tenant-enabled gate**: real — checks the JSON mirror with pivot fallback.

Two menu surfaces:
- **Web**: CMS tree (manually edited) — does not auto-hide disabled modules.
- **Mobile**: `/api/v1/meta/config` returns a flat `{key: bool}` dict — mobile app invents its own structure.

Result: admin disables a module → web menu still shows it (404 on click), mobile menu disagrees with web menu, App Store shows "plan-locked" badges that are theater, three storage layers can drift.

## What changes

### 1. Sector becomes the real gate (replaces dead plan gate)

- Add `Sector::allowsModule(string $key): bool` — reads `module_sector` pivot.
- `CheckModuleEnabled` middleware now checks: `sector allows AND tenant installed`. Plan check removed.
- `Tenant::planAllowsModule()` removed. `planAllowedModules()` removed.
- `AppStorePage` "locked by plan" UI removed. Modules outside sector are simply not listed.
- `ModuleStateService::setInstalled()` rejects installs of modules not in the tenant's sector (defence in depth).

### 2. Single source of truth for module state

- `tenant_module` pivot stays canonical.
- `app_settings.modules` JSON becomes purely a **derived cache** — never written by anything except the mirror listener, never read except via `Settings::isModuleEnabled()` which already falls back to pivot.
- Remove all direct `app_settings.modules` writes outside the listener.
- `Settings::enabledModules()` adds the same pivot-fallback the middleware already has (closes the drift hole for the mobile config endpoint).

### 3. Admin sidebar auto-derives from installed modules

- Each module gains an optional `admin_menu` entry in `config/modules.php`: `{label, icon, route, section, order}`.
- New helper `ModuleAdminMenu::tree(Tenant $tenant)` returns the menu tree from `installed AND sectorAllowed` modules, sorted by `section` then `order`.
- The admin sidebar partial (`resources/views/layouts/admin/sidebar.blade.php` or equivalent) renders from this helper instead of hardcoded routes for module-bound items. Static admin items (dashboard, settings, profile) remain hardcoded.
- Disabling a module immediately removes it from the sidebar on next request. No CMS-menu editing needed for admin nav.

### 4. Mobile gets the same menu shape

- `/api/v1/meta/config` response gains `admin_menu_tree` (tenant-admin facing) and continues to ship `modules` dict for backward compat.
- Mobile renders sidebar from `admin_menu_tree`. Same structure as web admin.
- Public-website nav (`MenuBuilder`/`MenuTree`) untouched — that's the CMS menu builder for end-user-facing marketing pages, a different concern; it gets a small fix to also filter `(module off)` pages from the rendered tree (currently only filters in the editor).

### 5. App Store UX is real lifecycle

- Tenant App Store shows only sector-allowed modules. No plan locks, no "unavailable" greying.
- Install action: simple toggle; dependencies pulled in automatically with confirmation modal.
- Uninstall action: confirmation modal explains "data kept, menu hidden, can be re-installed". No data wipe.
- Sector change (superadmin): UI warns "X modules will be soft-uninstalled (data kept)". On confirm, modules outside new sector are flipped `is_installed=false`; data stays untouched.

## Out of scope (this overhaul)

- Public-website menu builder rewrite — its CMS-tree model is intentional for marketing flexibility.
- Module-declared settings forms — modules don't get a per-module settings schema in this pass.
- Per-tenant menu reordering — admin sidebar is module-order driven; tenant cannot reorder. (Add later if a tenant actually asks.)
- Plan billing system — when billing is reintroduced, it'll be a separate concern (e.g., sector tier = price tier).

## Phased rollout

**Phase 1 — Foundation** (low risk, additive + dead-code removal)
- Remove plan gate (no behavior change, since it always returned true).
- Add `Sector::allowsModule()` + use in middleware.
- `Settings::enabledModules()` gains pivot fallback.
- `ModuleStateService::setInstalled()` rejects out-of-sector installs.
- Tests, commit, merge, deploy. Verify NCDA in browser.

**Phase 2 — Menu unification** (moderate risk, additive UI)
- Add `admin_menu` to module config for each module that has one.
- Build `ModuleAdminMenu::tree()` helper.
- Refactor admin sidebar partial to use helper for module-bound items.
- Extend `/api/v1/meta/config` with `admin_menu_tree`.
- Tests, commit, merge, deploy. Verify NCDA in browser.

**Phase 3 — App Store UX polish** (UI-only, low risk)
- Strip plan-lock UI from `AppStorePage`.
- Add uninstall confirmation modal with data-kept messaging.
- Sector-change warning in superadmin `TenantForm`.
- CMS menu rendered tree filters disabled-module pages.
- Tests, commit, merge, deploy. Verify NCDA in browser.

## Risks

- **Sector pivot completeness**: existing 11 tenants have a sector assigned; their currently-installed modules must all be in `module_sector` for that sector, or sector gate will start 403'ing things that worked before. Mitigation: Phase 1 ships a one-shot data audit + auto-pivot-row creation for any installed module missing its `(sector, module)` pivot row. Logged for visibility.
- **Mobile backward compat**: Old mobile versions don't know about `admin_menu_tree`. Mitigation: `modules` dict stays in response; new key is additive.
- **Sidebar regression**: A module without `admin_menu` declared disappears from sidebar. Mitigation: Phase 2 fills `admin_menu` for every module with a current admin nav entry before switching the partial over.

## Verification plan (per phase)

- `php artisan test --filter=Module` and any new feature tests must be green locally.
- Merge to main, watch CI.
- Push to `production`, watch self-hosted runner, confirm container `--force-recreate` settles.
- Browser-verify on `https://ncda.fewaoms.com`:
  - Login as `ncda-admin` (per memory).
  - Visit `/admin/app-store` — installed modules render correctly.
  - Visit `/admin` — sidebar shows only installed modules' items.
  - Hit `/api/v1/meta/config` with NCDA token — response shape correct.
  - Disable/enable a non-critical module (e.g. `downloads`), confirm sidebar + sector gate behave.
