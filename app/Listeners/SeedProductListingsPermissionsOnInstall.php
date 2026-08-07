<?php

namespace App\Listeners;

use App\Events\ModuleStateChanged;
use Database\Seeders\ProductListingsPermissionsSeeder;

/**
 * On install of the `product_listings` module, seed the four product_listings
 * permissions (and grant them to the superadmin role) into the tenant DB.
 *
 * Defense-in-depth companion to the deploy-time per-tenant re-seed: covers
 * tenants that enable the module between deploys so permissions exist the
 * moment the module turns on.
 *
 * Idempotent: the seeder uses updateOrCreate / syncWithoutDetaching.
 */
class SeedProductListingsPermissionsOnInstall
{
    public function handle(ModuleStateChanged $event): void
    {
        if ($event->moduleKey !== 'product_listings' || ! $event->isInstalled) {
            return;
        }

        $event->tenant->run(function () {
            app(ProductListingsPermissionsSeeder::class)->run();
        });
    }
}
