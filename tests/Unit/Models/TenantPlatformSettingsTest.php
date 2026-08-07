<?php

namespace Tests\Unit\Models;

use App\Models\Tenant;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class TenantPlatformSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Suppress stancl's TenantCreated pipeline (CreateDatabase job) so
        // tests don't need a real MySQL database per tenant.
        Event::fake([TenantCreated::class]);
    }

    private function makeTenant(array $overrides = []): Tenant
    {
        return Tenant::create(array_merge([
            'id' => 'platform-settings-'.uniqid(),
            'name' => 'Platform Settings Tenant',
            'slug' => 'platform-settings-'.uniqid(),
            'admin_email' => 'admin@platform-settings.test',
            'admin_name' => 'PS Admin',
            'status' => 'active',
        ], $overrides));
    }

    public function test_it_returns_default_variant_when_platform_settings_is_null(): void
    {
        $tenant = $this->makeTenant(['platform_settings' => null]);

        $this->assertSame('progress_bar', $tenant->renewal_card_variant);
    }

    public function test_it_returns_default_variant_for_unknown_value(): void
    {
        $tenant = $this->makeTenant([
            'platform_settings' => ['ui' => ['renewal_card_variant' => 'bogus_value']],
        ]);

        $this->assertSame('progress_bar', $tenant->renewal_card_variant);
    }

    public function test_it_returns_stored_variant_when_valid(): void
    {
        $tenant = $this->makeTenant([
            'platform_settings' => ['ui' => ['renewal_card_variant' => 'progress_bar']],
        ]);

        $this->assertSame('progress_bar', $tenant->renewal_card_variant);
    }

    public function test_it_exposes_the_active_variants_in_constant(): void
    {
        // 2026-05-15: trimmed from 7 to 4. Retired keys (status_stripe,
        // timeline_strip, compact_inline) round-trip to the default via
        // the accessor — see test_it_returns_default_variant_for_retired_key
        // below.
        $expected = [
            'progress_bar',
            'stat_tiles',
            'premium_dark',
            'document_style',
        ];

        $this->assertSame($expected, Tenant::RENEWAL_CARD_VARIANTS);
    }

    public function test_it_returns_default_variant_for_retired_key(): void
    {
        foreach (['status_stripe', 'timeline_strip', 'compact_inline'] as $retired) {
            $tenant = $this->makeTenant([
                'platform_settings' => ['ui' => ['renewal_card_variant' => $retired]],
            ]);

            $this->assertSame(
                'progress_bar',
                $tenant->renewal_card_variant,
                "Retired key '{$retired}' should fall back to progress_bar default",
            );
        }
    }

    public function test_resolve_platform_ui_config_returns_wire_shape(): void
    {
        $tenant = $this->makeTenant([
            'platform_settings' => ['ui' => ['renewal_card_variant' => 'stat_tiles']],
        ]);

        $this->assertSame(
            [
                'schema_version' => Tenant::PLATFORM_UI_SCHEMA_VERSION,
                'ui' => ['renewal_card_variant' => 'stat_tiles'],
            ],
            $tenant->resolvePlatformUiConfig(),
        );
    }
}
