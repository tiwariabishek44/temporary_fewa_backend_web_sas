<?php

namespace App\Listeners;

use App\Events\ModuleStateChanged;
use App\Services\Availability\AvailabilitySeeder;

/**
 * On install of `availability_networks`, seed the demo network. First-install
 * guarded inside the seeder. Auto-discovered; no manual registration.
 */
class SeedAvailabilityDefaultsOnInstall
{
    public function handle(ModuleStateChanged $event): void
    {
        if ($event->moduleKey !== 'availability_networks' || ! $event->isInstalled) {
            return;
        }

        $event->tenant->run(fn () => (new AvailabilitySeeder)->seed());
    }
}
