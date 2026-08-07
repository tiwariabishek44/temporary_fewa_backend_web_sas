<?php

use App\Support\Settings\Settings;
use Database\Seeders\AccountingPermissionsSeeder;
use Database\Seeders\AdrPermissionsSeeder;
use Illuminate\Database\Migrations\Migration;

/**
 * Backfill the `accounting.*` and `adr.reports.*` permission rows for tenants
 * that ALREADY have those modules installed.
 *
 * ## Why this is a migration and not just the install listeners
 * SeedAccountingPermissionsOnInstall / SeedAdrPermissionsOnInstall only fire on
 * the install TRANSITION. Tenants that enabled `accounting` / `adr_reporting`
 * BEFORE those listeners (and the deploy-time per-tenant re-seed) existed never
 * had the permissions seeded at all — the seeders were referenced only from the
 * test suite. Without this, those tenants' accounting / ADR admin gates stay
 * dark forever: the routes exist, the module reports installed, but no role can
 * hold the `accounting.*` / `adr.reports.*` permissions the middleware checks.
 *
 * This is the same class of trap that has already bitten this fleet — the
 * install-only seeder never fires for ALREADY-installed tenants. The permanent
 * fix is a tenant data migration that reaches every existing tenant on deploy,
 * not a deploy-checklist line. `tenants:migrate` runs on the container
 * entrypoint, so this reaches every tenant with no human step.
 *
 * ## Why other tenants cannot be harmed
 * Gated per-module on Settings::isModuleEnabled(): a tenant that does not run a
 * module is skipped for that module and nothing is written for it.
 *
 * ## Data safety / idempotency
 * Both seeders are idempotent (updateOrCreate on permission name +
 * sync / syncWithoutDetaching on the role pivot), so this is safe to re-run on
 * every deploy and never disturbs existing roles or in-use permissions.
 *
 * DATA migration: adds no columns, so it does NOT require regenerating
 * database/schema/tenant-schema.sql.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Real tenant context only. `tenants:migrate` wraps each tenant in
        // tenancy()->initialized; the test suite's central migrate:fresh on the
        // tenant connection does not, so this stays a no-op there and the tests
        // drive the seeders / listeners directly instead of racing a shared
        // fixture. (Same guard as 2026_07_14_160500_seed_trade_role_categories.)
        if (! tenancy()->initialized) {
            return;
        }

        if (Settings::isModuleEnabled('accounting')) {
            app(AccountingPermissionsSeeder::class)->run();
        }

        if (Settings::isModuleEnabled('adr_reporting')) {
            app(AdrPermissionsSeeder::class)->run();
        }
    }

    /**
     * Deliberately NOT reversible — no-op by design.
     *
     * Rolling back would have to DELETE `accounting.*` / `adr.reports.*`
     * permissions, but by then real roles (superadmin, adr_reviewer, and any
     * admin-authored role) reference them. Deleting in-use permissions to undo a
     * seed would silently strip live admins of their access. The permissions are
     * harmless if a module is later switched off; an admin can prune roles.
     */
    public function down(): void
    {
        // no-op by design — see above.
    }
};
