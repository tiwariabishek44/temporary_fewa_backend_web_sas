<?php

namespace Tests\Feature\Listeners;

use App\Events\ModuleStateChanged;
use App\Listeners\SeedAccountingPermissionsOnInstall;
use App\Listeners\SeedAdrPermissionsOnInstall;
use Illuminate\Foundation\Events\DiscoverEvents;
use Tests\TestCase;

/**
 * DB-free guard for the accounting / adr_reporting permission-seeding wiring.
 *
 * The two seeders (AccountingPermissionsSeeder, AdrPermissionsSeeder) used to be
 * referenced only from tests, so `accounting.*` / `adr.reports.*` never reached
 * production tenants. The fix wires each behind an install listener discovered
 * for ModuleStateChanged (mirroring SeedAvailabilityPermissionsOnInstall).
 *
 * This asserts the DISCOVERY contract holds — no tenant DB required. It uses the
 * same filesystem discovery Laravel runs at boot (and `event:cache` bakes on
 * deploy), so it fails the moment a listener is renamed, moved, or stops
 * type-hinting the event.
 */
class SeedAccountingAdrPermissionsRegisteredTest extends TestCase
{
    /** @return array<string, array<int, string>> */
    private function discovered(): array
    {
        return DiscoverEvents::within(
            $this->app->basePath('app/Listeners'),
            $this->app->basePath(),
        );
    }

    public function test_accounting_permission_listener_is_registered_for_module_state_changed(): void
    {
        $listeners = $this->discovered()[ModuleStateChanged::class] ?? [];

        $this->assertContains(
            SeedAccountingPermissionsOnInstall::class.'@handle',
            $listeners,
            'SeedAccountingPermissionsOnInstall must be discovered for ModuleStateChanged so accounting.* is seeded on install.'
        );
    }

    public function test_adr_permission_listener_is_registered_for_module_state_changed(): void
    {
        $listeners = $this->discovered()[ModuleStateChanged::class] ?? [];

        $this->assertContains(
            SeedAdrPermissionsOnInstall::class.'@handle',
            $listeners,
            'SeedAdrPermissionsOnInstall must be discovered for ModuleStateChanged so adr.reports.* is seeded on install.'
        );
    }
}
