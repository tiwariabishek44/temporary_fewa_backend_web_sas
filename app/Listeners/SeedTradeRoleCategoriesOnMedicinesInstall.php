<?php

namespace App\Listeners;

use App\Events\ModuleStateChanged;
use App\Services\Medicines\TradeCategoryService;
use App\Support\Medicines\TradeRoleDirectories;

/**
 * On install of the `medicines` module, seed + reconcile the fixed trade-role
 * categories (Manufacturer, Importer, Wholesaler/Supplier, Retailer, Others)
 * into the tenant's directory (§6.1).
 *
 * ## Why this is gated on `medicines` and not on the directory modules
 * Trade roles are a MEDICINE-CATALOG concept. `medicines` is `only_tenants: ['ncda']`,
 * so hanging the seeding off THIS module is what keeps every other tenant's
 * business directory untouched. If it were hung off `business_directory` install
 * instead, every tenant running the generic directory would suddenly grow four
 * pharmaceutical trade roles they never asked for. SeedDefaultCategories is
 * deliberately left exactly as it was for that reason.
 *
 * Idempotent: TradeCategoryService::seedFor() reconciles in place (renaming legacy
 * rows onto their fixed slug rather than replacing them), so re-installs and
 * re-fires are safe and never orphan a listing.
 */
class SeedTradeRoleCategoriesOnMedicinesInstall
{
    public function handle(ModuleStateChanged $event): void
    {
        if ($event->moduleKey !== 'medicines' || ! $event->isInstalled) {
            return;
        }

        $event->tenant->run(function (): void {
            foreach (TradeRoleDirectories::activeSources() as $source) {
                app(TradeCategoryService::class)->seedFor($source);
            }
        });
    }
}
