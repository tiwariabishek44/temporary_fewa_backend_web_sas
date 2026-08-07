# App Store + Modules Overhaul — Implementation Plan

**Date:** 2026-05-26
**Spec:** `docs/superpowers/specs/2026-05-26-app-store-modules-overhaul-design.md`
**Branch:** `feature/app-store-modules-overhaul`

## Phase 1 — Gate + state foundation (this session)

### P1A. Remove plan-gate code paths
- `app/Models/Tenant.php`: delete `planAllowedModules()` and `planAllowsModule()`. Keep `subscription()` / `subscriptions()` (still useful for billing later).
- `app/Http/Middleware/CheckModuleEnabled.php`: drop `$planAllows` line and the "plan" reason branch.
- `app/Livewire/Admin/AppStorePage.php`: drop `$planAllowed` lookup and `locked` field.
- `app/Livewire/Admin/AppStoreDetailPage.php`: drop plan-allowed logic.
- `app/Livewire/Superadmin/Tenants/TenantDetail.php`: drop `$planAllowed` usage.
- `tests/Unit/Models/TenantPlanGateTest.php`: delete (entire file is plan-gate regression tests; the gate no longer exists).

### P1B. Add sector gate
- `app/Models/Sector.php`: add `allowsModule(string $key): bool` — queries `module_sector` for `(this.id, $key)`. Memoized per-instance.
- `app/Models/Tenant.php`: add `sectorAllowsModule(string $key): bool` — delegates to `$this->sector?->allowsModule($key) ?? false`. Generic-sector tenants pass everything by virtue of `module_sector` already containing all `'*'` modules for them (verified in `ModuleSectorSeeder`).
- `app/Http/Middleware/CheckModuleEnabled.php`: add `$sectorAllows = $tenant?->sectorAllowsModule($module) ?? true;` (true in central/superadmin context — no gate). Combine: `if (!$sectorAllows || !$tenantEnabled) abort`.

### P1C. Fail-closed `Settings::isModuleEnabled`
- Today: missing app_settings key → default true (leak).
- New: missing key → consult `tenant_module` pivot; if pivot row exists, use `is_installed`; if no row, fall back to `config("modules.{$module}.default_install")`. Tenant-less context → false.
- Keep the cached path for hot loops (dashboard sidebar, mobile home feed).

### P1D. Strip plan-locked UI
- `app/Livewire/Admin/AppStorePage.php`: drop `locked` from returned array.
- `resources/views/livewire/admin/app-store-page.blade.php`: remove `@if($module['locked'])` branches; remove "locked" badge.
- `app/Livewire/Admin/AppStoreDetailPage.php` + view: same.

### P1E. New tests
- `tests/Unit/Models/SectorAllowsModuleTest.php` — sector pivot read.
- `tests/Feature/Modules/SectorGateMiddlewareTest.php` — module route 403/404 when sector disallows.
- `tests/Unit/Support/Settings/IsModuleEnabledFailClosedTest.php` — missing key + no pivot row → false; with pivot row → row wins; with default_install → fallback works.

### P1F. Verify locally
```
php artisan test --filter='Module|Sector|AppStore|Settings'
```

### P1G. Commit, merge, deploy
- Branch: stage explicit paths only (per CLAUDE.md global rule), verify branch matches before commit.
- Push, merge to `main` via `gh pr create` + `gh pr merge --merge` (UNSTABLE non-blocking per memory).
- `git switch main && git pull && git switch production && git merge --ff-only origin/main && git push origin production` to trigger self-hosted runner deploy.

### P1H. Browser verify NCDA
- Login `https://ncda.fewaoms.com/admin` as ncda-admin.
- Open `/admin/app-store` → installed modules render, no "locked" badges.
- Open sidebar → existing items still render (no surprise hiding).
- Hit a sector-disallowed module URL → 404 (web) or 403 (API).
- Confirm `/api/v1/meta/config` response still ships `modules` dict for backward compat.

## Phase 2 — Menu unification (next session, after user approves menu-authority approach)

Open question: who owns admin sidebar shape — module-declared (Option A), tenant-customizable (Option B), or auto+CMS-split (Option C)?

Don't start until answered.

## Phase 3 — App Store UX polish (after Phase 2)

- Uninstall confirmation modal with "data is kept" copy.
- Sector-change warning in superadmin TenantForm with auto-uninstall preview.
- CMS rendered tree filters `(module off)` pages.

## Risk register

| Risk | Mitigation |
|---|---|
| Existing NCDA installed modules missing `module_sector` row for their sector → 404 after Phase 1B | Seed/audit pass in P1G deploy: ensure every `(sector_id, module_key)` from `tenant_module ⋈ tenants` exists in `module_sector` |
| Fail-closed `isModuleEnabled` flips a previously-shown sidebar item off | `default_install` fallback covers default modules; non-default modules being hidden is the *intended* behaviour |
| Plan-gate test deletion confuses future reader | Commit message explains the rationale; spec doc archived |

## Reverse checklist (rollback)

- If prod shows widespread 404s post-deploy: `git push origin production --force-with-lease` to revert SHA to b7894c9 (pre-overhaul).
- Sector gate is the new behaviour — its 404s are correct, not bugs. Distinguish by inspecting which URL is 404'ing and which sector the tenant is in.
