<?php

namespace Tests\Feature\Medicines\Market;

use App\Models\AppSetting;
use App\Models\BusinessCategory;
use App\Models\NcdaBusinessCategory;
use App\Support\Medicines\TradeRole;
use App\Support\Medicines\TradeRoleDirectories;
use App\Support\Settings\Settings;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\InitializesNcdaTenant;

/**
 * Pins the two conditions the auto-seeding migration
 * (2026_07_14_160500_seed_trade_role_categories) relies on.
 *
 * The migration is what stops the trade roles from silently never existing on
 * the one tenant that needs them — and the failure it prevents is invisible from
 * the admin side (the Settings matrix renders its rows from constants, so the
 * page looks healthy while every gate denies). Its gate is therefore load-bearing
 * in BOTH directions, and both directions are tested here:
 *
 *   1. NCDA (medicines enabled)  → seeds, and seeds into the FORK.
 *   2. any other tenant          → seeds NOTHING, anywhere.
 *
 * (2) is the non-regression guarantee for every live tenant running the generic
 * business directory. A bug there would quietly plant four pharmaceutical trade
 * roles in a tourism or trade tenant's directory.
 */
class TradeRoleSeedingScopeTest extends MarketTestCase
{
    use InitializesNcdaTenant;

    /** The migration's gate, verbatim. */
    private function migrationWouldSeed(): bool
    {
        return Settings::isModuleEnabled('medicines');
    }

    private function enableModule(string $key, bool $enabled = true): void
    {
        AppSetting::updateValue("modules.{$key}", ['value_bool' => $enabled]);
        Settings::flushCache();
    }

    #[Test]
    public function on_ncda_with_medicines_installed_the_migration_seeds_the_fork_only(): void
    {
        $this->initializeNcdaTenant('ncda');
        $this->enableModule('medicines');
        $this->enableModule('ncda_business_directory');
        $this->enableModule('business_directory', false);

        $this->assertTrue($this->migrationWouldSeed(), 'the migration must run for NCDA');

        // It targets the FORK — not the generic directory.
        $this->assertSame(['ncda_business_listings'], TradeRoleDirectories::activeSources());

        foreach (TradeRoleDirectories::activeSources() as $source) {
            $this->tradeCategories()->seedFor($source);
        }

        $this->assertSame(5, NcdaBusinessCategory::query()->where('is_system', true)->count());
        $this->assertSame(0, BusinessCategory::query()->where('is_system', true)->count());
    }

    /**
     * THE non-regression test. `medicines` is hard-locked `only_tenants: ['ncda']`,
     * so on any other tenant the migration's gate is false and NOTHING is seeded —
     * their directory is left exactly as it is today.
     */
    #[Test]
    public function on_any_other_tenant_the_migration_seeds_nothing(): void
    {
        $this->initializeNcdaTenant('tourism-co');

        // Even if the tenant somehow carries an install flag, the only_tenants
        // lock still denies — belt and braces, because this is the assertion that
        // protects every live directory on the fleet.
        $this->enableModule('medicines');
        $this->enableModule('business_directory');

        $this->assertFalse(
            $this->migrationWouldSeed(),
            'medicines is only_tenants:[ncda] — no other tenant may seed trade roles',
        );

        $this->assertSame(0, BusinessCategory::query()->where('is_system', true)->count());
        $this->assertSame(0, NcdaBusinessCategory::query()->where('is_system', true)->count());
        $this->assertSame(
            0,
            BusinessCategory::query()->whereIn('slug', TradeRole::system())->count(),
        );
    }

    /**
     * A tenant running NO business directory has nowhere to put a trade role.
     * The migration must degrade to a no-op rather than erroring the whole
     * `tenants:migrate` run for that tenant.
     */
    #[Test]
    public function a_tenant_with_no_directory_module_yields_no_sources(): void
    {
        $this->initializeNcdaTenant('ncda');
        $this->enableModule('medicines');
        $this->enableModule('ncda_business_directory', false);
        $this->enableModule('business_directory', false);

        $this->assertSame([], TradeRoleDirectories::activeSources());
    }
}
