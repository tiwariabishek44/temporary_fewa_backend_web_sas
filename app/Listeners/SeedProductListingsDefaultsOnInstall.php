<?php

namespace App\Listeners;

use App\Events\ModuleStateChanged;
use App\Services\ProductListings\ProductListingSeeder;

/**
 * On first install of the `product_listings` module, seed default product
 * categories and write the initial settings (auto_approve=false,
 * public_enabled=true) into the tenant DB.
 *
 * The seeder is first-install guarded: it exits early if any ProductCategory
 * rows already exist, making it safe to re-fire on re-install.
 */
class SeedProductListingsDefaultsOnInstall
{
    public function handle(ModuleStateChanged $event): void
    {
        if ($event->moduleKey !== 'product_listings' || ! $event->isInstalled) {
            return;
        }

        $event->tenant->run(fn () => (new ProductListingSeeder)->seed());
    }
}
