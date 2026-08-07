<?php

namespace App\Listeners;

use App\Events\ModuleStateChanged;
use App\Services\Remittance\RemittanceSeeder;

/**
 * On install of the `remittance` module, seed the default page-scope +
 * entry-scope field definitions, the page-header singleton, and the 8 demo
 * provider entries into the tenant DB.
 *
 * First-install guarded: RemittanceSeeder::seed() does nothing if any
 * RemittanceFieldDefinition already exists, so deleted defaults and examples
 * are never resurrected on re-toggle.
 *
 * Auto-discovered by Laravel's listener discovery — no manual registration
 * (same mechanism as SeedRemittancePermissionsOnInstall).
 */
class SeedRemittanceDefaultsOnInstall
{
    public function handle(ModuleStateChanged $event): void
    {
        if ($event->moduleKey !== 'remittance' || ! $event->isInstalled) {
            return;
        }

        $event->tenant->run(fn () => (new RemittanceSeeder)->seed());
    }
}
