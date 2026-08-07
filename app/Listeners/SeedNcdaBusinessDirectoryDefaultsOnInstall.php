<?php

namespace App\Listeners;

use App\Events\ModuleStateChanged;
use App\Models\NcdaBusinessCategory;
use App\Models\NcdaBusinessListingFieldDefinition;
use App\Services\NcdaBusinessDirectory\SeedDefaultCategories;
use App\Services\NcdaBusinessDirectory\SeedDefaultFieldDefinitions;

/**
 * On install of the `ncda_business_directory` module, seed the default
 * custom-field definitions and the default categories into the tenant DB.
 *
 * Idempotent: both seeders use updateOrCreate, so re-installs and
 * re-fires are safe. Additionally empty-guarded: if migrated data (from
 * the one-time NCDA cutover copy) is already present, this no-ops so
 * enabling the module after the data migration does not add stray default
 * rows on top of it.
 *
 * Fork of App\Listeners\SeedBusinessDirectoryDefaultsOnInstall.
 */
class SeedNcdaBusinessDirectoryDefaultsOnInstall
{
    public function handle(ModuleStateChanged $event): void
    {
        if ($event->moduleKey !== 'ncda_business_directory' || ! $event->isInstalled) {
            return;
        }

        $event->tenant->run(function () {
            if (NcdaBusinessCategory::query()->exists()
                || NcdaBusinessListingFieldDefinition::query()->exists()) {
                return; // migrated data present — do not add default rows on top
            }

            app(SeedDefaultFieldDefinitions::class)->run();
            app(SeedDefaultCategories::class)->run();
        });
    }
}
