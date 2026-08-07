<?php

namespace App\Listeners;

use App\Events\ModuleStateChanged;
use Database\Seeders\PriceListPermissionsSeeder;

/**
 * On install of the `price_list` module, seed the three price_list permissions
 * (and grant them to the superadmin role) into the tenant DB.
 *
 * This is the defense-in-depth companion to the deploy-time per-tenant
 * re-seed: it covers a tenant that enables the module BETWEEN deploys, so
 * the permissions exist the moment the module turns on rather than only
 * after the next deploy runs PriceListPermissionsSeeder.
 *
 * Idempotent: the seeder uses updateOrCreate / syncWithoutDetaching, so
 * re-installs and re-fires are safe.
 */
class SeedPriceListPermissionsOnInstall
{
    public function handle(ModuleStateChanged $event): void
    {
        if ($event->moduleKey !== 'price_list' || ! $event->isInstalled) {
            return;
        }

        $event->tenant->run(function () {
            app(PriceListPermissionsSeeder::class)->run();
        });
    }
}
