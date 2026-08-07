<?php

namespace App\Listeners;

use App\Events\ModuleStateChanged;
use Database\Seeders\AdrPermissionsSeeder;

/**
 * On install of the `adr_reporting` module, seed the four ADR reporting
 * permissions (plus the "ADR Reviewer" role, and grant to superadmin) into the
 * tenant DB.
 *
 * Defense-in-depth companion to the deploy-time per-tenant re-seed: covers a
 * tenant that enables the module BETWEEN deploys, so the permissions exist the
 * moment the module turns on.
 *
 * Idempotent: the seeder uses updateOrCreate / sync / syncWithoutDetaching, so
 * re-installs and re-fires are safe.
 *
 * Auto-discovered by Laravel's listener discovery — no manual registration.
 */
class SeedAdrPermissionsOnInstall
{
    public function handle(ModuleStateChanged $event): void
    {
        if ($event->moduleKey !== 'adr_reporting' || ! $event->isInstalled) {
            return;
        }

        $event->tenant->run(function () {
            app(AdrPermissionsSeeder::class)->run();
        });
    }
}
