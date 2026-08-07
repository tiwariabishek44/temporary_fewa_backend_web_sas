<?php

namespace App\Listeners;

use App\Events\ModuleStateChanged;
use App\Services\BusinessDirectory\SeedDefaultCategories;
use App\Services\BusinessDirectory\SeedDefaultFieldDefinitions;

/**
 * On install of the `business_directory` module, seed the default
 * custom-field definitions and the default categories into the tenant DB.
 *
 * Idempotent: both seeders use updateOrCreate, so re-installs and
 * re-fires are safe.
 */
class SeedBusinessDirectoryDefaultsOnInstall
{
    public function handle(ModuleStateChanged $event): void
    {
        if ($event->moduleKey !== 'business_directory' || ! $event->isInstalled) {
            return;
        }

        $event->tenant->run(function () {
            app(SeedDefaultFieldDefinitions::class)->run();
            app(SeedDefaultCategories::class)->run();
        });
    }
}
