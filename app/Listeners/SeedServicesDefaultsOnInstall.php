<?php

namespace App\Listeners;

use App\Events\ModuleStateChanged;
use App\Services\Services\ServiceSeeder;

/**
 * On install of the `services` module, seed the default field definitions,
 * sample categories, and example services into the tenant DB.
 *
 * First-install guarded: ServiceSeeder::seed() does nothing if
 * service_field_definitions already exist, so deleted defaults and examples
 * are never resurrected on re-toggle.
 *
 * Auto-discovered by Laravel's listener discovery — no manual registration
 * required (same mechanism as SeedServicesPermissionsOnInstall).
 */
class SeedServicesDefaultsOnInstall
{
    public function handle(ModuleStateChanged $event): void
    {
        if ($event->moduleKey !== 'services' || ! $event->isInstalled) {
            return;
        }

        $event->tenant->run(fn () => (new ServiceSeeder)->seed());
    }
}
