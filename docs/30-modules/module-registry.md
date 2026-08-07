<!-- docs/30-modules/module-registry.md -->
# Module Registry, Sectors & Provisioning

## Mental model

- **Module** = a feature the app exposes (e.g., `chats`, `legal_documents`). Defined in `config/modules.php`. Code is the source of truth for *what exists*.
- **Sector** = an industry vertical (e.g., `cooperative`, `tourism`). DB rows in `sectors` table. Editable via superadmin.
- **module_sector** pivot = which modules are visible to tenants in a given sector. Editable via superadmin.
- **tenant_module** pivot = per-tenant install state. Owned by `ModuleStateService`. Mirrored to tenant `app_settings` so the runtime middleware stays fast.

## Adding a new module

1. PR an entry to `config/modules.php`. Required: `name`, `default_sectors`, `default_install`. Optional: `icon`, `color`, `category`, `version`, `requires`, `plan_capability`.
2. Deploy. Superadmin can attach the new module to additional sectors via `/superadmin/sectors/{id}`.
3. New tenants in any covered sector will see the module in their App Store at the next provisioning.
4. Existing tenants pick up the new module via `php artisan modules:reseed-existing` (additive only — never uninstalls).

### `modules:reseed-existing`

Backfills `tenant_module` rows for sector-visible modules that have no row yet. Never modifies existing rows, so anything an admin already deliberately uninstalled stays uninstalled.

```bash
# All tenants (default)
php artisan modules:reseed-existing

# A single tenant
php artisan modules:reseed-existing --tenant=acme

# Only tenants in one sector
php artisan modules:reseed-existing --sector=cooperative

# Preview without writing
php artisan modules:reseed-existing --dry-run
```

Behavior per missing module in a tenant's sector:
- `default_install=true` (or sector override true): installed via `ModuleStateService::setInstalled` (fires `ModuleStateChanged`, mirrors to tenant `app_settings`).
- `default_install=false` (or sector override false): a `tenant_module` row is created with `is_installed=false` so future runs treat the module as already-considered.
- `requires` not satisfied at run time: skipped with a warning. Re-run after the dependency is installed.

## Adding a new sector

1. Superadmin → `/superadmin/sectors` → Create.
2. Attach modules to the new sector via the pivot UI.
3. Tenants can be created with the new sector immediately.

## Provisioning flow

Superadmin → tenant create form → `Tenant::create(...)` → `ProvisionTenantJob::dispatch(...)` → 8 stepped log entries → tenant goes `provisioning` → `active`.

The Livewire `TenantProvisioningPage` reads `tenant_provisioning_logs` every 2s for the live UI.

## Per-tenant module management (superadmin)

`/superadmin/tenants/{tenant}` → **Modules** tab.

- Lists every module attached to the tenant's sector with current install state.
- Install / Uninstall buttons call `ModuleStateService::setInstalled`, so dependency guards (`requires`) and the mirror listener (`MirrorModuleStateToTenant`) run as for any other path.
- Modules locked by the tenant's plan show a "Locked by plan" badge and the install button is disabled.
- Modules outside the tenant's sector are listed in a collapsed "Out-of-sector" section — useful when a sector pivot drops a module a tenant is still using, or for support cases.

Tenants manage their own modules through the App Store at `/admin/app-store` — same service, same guards.

## Operational requirements

- A queue worker on the `provisioning` queue **must** be running. On the production VPS this runs under supervisord (see `docker/php/supervisord.conf`).
- If no `tenant_provisioning_logs` row appears within 30 seconds of a create, check the worker.
