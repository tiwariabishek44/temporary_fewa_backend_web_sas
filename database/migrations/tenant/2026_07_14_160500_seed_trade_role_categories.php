<?php

use App\Services\Medicines\TradeCategoryService;
use App\Support\Medicines\TradeRoleDirectories;
use App\Support\Settings\Settings;
use Illuminate\Database\Migrations\Migration;

/**
 * Medicine Catalog v2 §6.1 — seed + reconcile the fixed trade-role categories
 * for every tenant that runs the medicine catalog.
 *
 * ## Why this is a migration and not just the install listener
 * SeedTradeRoleCategoriesOnMedicinesInstall only fires on the install
 * TRANSITION. NCDA — the ONLY tenant that gets this module — ALREADY has
 * `medicines` installed, so that listener will never fire for the one tenant
 * that needs the roles. Without this migration the four trade roles simply never
 * appear, and because every capability gate keys off the business's category
 * slug, EVERY gate then denies EVERYTHING.
 *
 * That failure is silent from the admin's side: the Settings capability matrix
 * renders its four rows from constants, so the page looks healthy and saves
 * happily while nothing works. Exactly the class of trap that has already bitten
 * this fleet twice — DistrictCodeSeeder (unwired from provisioning ⇒ NULL
 * district codes on 27/28 tenants) and ModuleSectorSeeder (skipped by deploy.sh).
 * A deploy-checklist line is not a defense against a repeat failure; running it
 * automatically is. `deploy/deploy.sh:143` runs `php artisan tenants:migrate
 * --force` on every deploy (and fails the deploy if any tenant is left
 * pending), so this reaches every tenant with no human step. NB it is the
 * deploy script, not a container entrypoint — nothing in the image invokes
 * `tenants:migrate`, so a container restart alone does not apply it.
 *
 * `medicines:sync-trade-roles` remains as the manual repair / --dry-run tool.
 *
 * ## Why other tenants cannot be harmed
 * Gated on `medicines`, which is hard-locked `only_tenants: ['ncda']`. For any
 * other tenant Settings::isModuleEnabled('medicines') is false and this is a
 * no-op — their business directory is never touched, and SeedDefaultCategories
 * (which they DO run) is deliberately left alone.
 *
 * ## Data safety
 * TradeCategoryService::seedFor() is idempotent and RENAMES legacy categories
 * (`retail`, `suppliers`, `manufacturer`, and the import command's `Wholesale`)
 * onto their fixed slug IN PLACE — same primary key — so every listing keeps its
 * `category_id` and nothing is orphaned.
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
        // drive TradeCategoryService directly instead of racing a shared fixture.
        // (Same guard as 2026_07_12_000001_seed_default_id_card_template.)
        if (! tenancy()->initialized) {
            return;
        }

        if (! Settings::isModuleEnabled('medicines')) {
            return;
        }

        foreach (TradeRoleDirectories::activeSources() as $source) {
            app(TradeCategoryService::class)->seedFor($source);
        }
    }

    /**
     * Deliberately NOT reversible.
     *
     * Rolling back would have to delete the trade roles — but by then real
     * listings point at them (and legacy categories were RENAMED into them, so
     * the pre-migration rows no longer exist to restore). Deleting them would
     * orphan or destroy live data to undo a seed. The categories are harmless if
     * the module is later switched off; an admin can deactivate them.
     */
    public function down(): void
    {
        // no-op by design — see above.
    }
};
