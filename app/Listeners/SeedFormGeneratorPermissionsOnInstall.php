<?php

namespace App\Listeners;

use App\Events\ModuleStateChanged;
use Database\Seeders\FormGeneratorPermissionsSeeder;

/**
 * On install of the `form_generator` module, seed the seven form_generator
 * permissions (and grant them to the superadmin role) into the tenant DB.
 *
 * This is the defense-in-depth companion to the deploy-time per-tenant
 * re-seed: it covers a tenant that enables the module BETWEEN deploys, so
 * the permissions exist the moment the module turns on rather than only
 * after the next deploy runs FormGeneratorPermissionsSeeder.
 *
 * Idempotent: the seeder uses updateOrCreate / syncWithoutDetaching, so
 * re-installs and re-fires are safe.
 */
class SeedFormGeneratorPermissionsOnInstall
{
    public function handle(ModuleStateChanged $event): void
    {
        if ($event->moduleKey !== 'form_generator' || ! $event->isInstalled) {
            return;
        }

        $event->tenant->run(function () {
            app(FormGeneratorPermissionsSeeder::class)->run();
        });
    }
}
