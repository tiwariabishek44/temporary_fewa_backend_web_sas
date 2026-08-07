<?php

namespace App\Listeners;

use App\Events\ModuleStateChanged;
use Database\Seeders\AccountingPermissionsSeeder;

/**
 * On install of the `accounting` module, seed the seven accounting permissions
 * (and grant them to the superadmin role) into the tenant DB.
 *
 * Defense-in-depth companion to the deploy-time per-tenant re-seed: covers a
 * tenant that enables the module BETWEEN deploys, so the permissions exist the
 * moment the module turns on.
 *
 * Idempotent: the seeder uses updateOrCreate / syncWithoutDetaching, so
 * re-installs and re-fires are safe.
 *
 * Auto-discovered by Laravel's listener discovery — no manual registration.
 */
class SeedAccountingPermissionsOnInstall
{
    public function handle(ModuleStateChanged $event): void
    {
        if ($event->moduleKey !== 'accounting' || ! $event->isInstalled) {
            return;
        }

        $event->tenant->run(function () {
            app(AccountingPermissionsSeeder::class)->run();
        });
    }
}
