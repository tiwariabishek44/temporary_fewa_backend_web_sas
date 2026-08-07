<?php

namespace Tests\Feature\Tenancy;

use App\Models\AppSetting;
use App\Models\ThemeSetting;
use App\Support\Settings\Settings;
use App\Support\Theme\Theme;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Regression: a value cached by one tenant must not leak into another tenant.
 *
 * Settings and Theme both cache their full key/value map under a single
 * hardcoded cache key. With CacheTenancyBootstrapper disabled and a cache
 * backend shared across tenants (array store here; redis / default-connection
 * database store in prod), tenant B's read returns tenant A's cached snapshot.
 *
 * The test harness points every test tenant at the SAME physical tenant DB,
 * so we simulate per-tenant divergence by mutating the underlying row between
 * tenant A's read (which warms the cache) and tenant B's read. A correctly
 * tenant-scoped cache makes B miss its own key and read the fresh DB value;
 * a leaky shared key returns A's stale snapshot.
 */
class SettingsThemeCacheIsolationTest extends TestCase
{
    use CreatesTenant;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    public function test_app_settings_cache_is_isolated_between_tenants(): void
    {
        $alpha = $this->createTestTenant('alpha');
        $bravo = $this->createTestTenant('bravo');

        try {
            tenancy()->initialize($alpha);
            AppSetting::query()->updateOrCreate(
                ['key' => 'org.name'],
                ['value_string' => 'Alpha Org']
            );
            // Warm tenant alpha's cache.
            $this->assertSame('Alpha Org', Settings::get('org.name'));
            tenancy()->end();

            tenancy()->initialize($bravo);
            // Simulate bravo's own (different) stored value.
            AppSetting::query()->updateOrCreate(
                ['key' => 'org.name'],
                ['value_string' => 'Bravo Org']
            );

            $this->assertSame(
                'Bravo Org',
                Settings::get('org.name'),
                'Tenant bravo read tenant alpha\'s cached setting — cache is leaking across tenants.'
            );
        } finally {
            tenancy()->end();
        }
    }

    public function test_theme_settings_cache_is_isolated_between_tenants(): void
    {
        $alpha = $this->createTestTenant('alpha');
        $bravo = $this->createTestTenant('bravo');

        try {
            tenancy()->initialize($alpha);
            ThemeSetting::updateOrCreate(
                ['key' => 'theme.navbar_variant'],
                ['value_string' => 'variant-alpha']
            );
            // Warm tenant alpha's theme cache.
            $this->assertSame('variant-alpha', Theme::get('theme.navbar_variant'));
            tenancy()->end();

            tenancy()->initialize($bravo);
            ThemeSetting::updateOrCreate(
                ['key' => 'theme.navbar_variant'],
                ['value_string' => 'variant-bravo']
            );

            $this->assertSame(
                'variant-bravo',
                Theme::get('theme.navbar_variant'),
                'Tenant bravo read tenant alpha\'s cached theme value — theme cache is leaking across tenants.'
            );
        } finally {
            tenancy()->end();
        }
    }
}
