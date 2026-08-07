<?php

namespace Tests\Feature\Api\V1;

use App\Models\ThemeSetting;
use App\Support\Theme\Theme;
use Illuminate\Support\Facades\Cache;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Track B2 — GET /api/v1/meta/config marquee block.
 *
 * Verifies that the meta/config endpoint now includes a `marquee` block
 * with: enabled, background_hex, text_hex.
 */
class MetaConfigMarqueeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Theme::clear();

        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
        ]);
    }

    public function test_meta_config_includes_marquee_block(): void
    {
        $this->getJson('/api/v1/meta/config')
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'marquee' => [
                        'enabled',
                        'background_hex',
                        'text_hex',
                    ],
                ],
            ]);
    }

    public function test_marquee_block_defaults_when_not_configured(): void
    {
        ThemeSetting::query()->whereIn('key', [
            'theme.marquee.enabled',
            'theme.marquee.background_hex',
            'theme.marquee.text_hex',
        ])->delete();
        Theme::clear();

        $this->getJson('/api/v1/meta/config')
            ->assertOk()
            ->assertJsonPath('data.marquee.enabled', false)
            ->assertJsonPath('data.marquee.background_hex', '#C8102E')
            ->assertJsonPath('data.marquee.text_hex', '#FFFFFF');
    }

    public function test_marquee_block_reflects_stored_settings(): void
    {
        ThemeSetting::query()->updateOrCreate(
            ['key' => 'theme.marquee.enabled'],
            ['value_bool' => true, 'value_string' => null, 'value_json' => null, 'value_int' => null]
        );
        ThemeSetting::query()->updateOrCreate(
            ['key' => 'theme.marquee.background_hex'],
            ['value_string' => '#0066CC', 'value_bool' => null, 'value_json' => null, 'value_int' => null]
        );
        ThemeSetting::query()->updateOrCreate(
            ['key' => 'theme.marquee.text_hex'],
            ['value_string' => '#FFDD00', 'value_bool' => null, 'value_json' => null, 'value_int' => null]
        );
        Theme::clear();

        $this->getJson('/api/v1/meta/config')
            ->assertOk()
            ->assertJsonPath('data.marquee.enabled', true)
            ->assertJsonPath('data.marquee.background_hex', '#0066CC')
            ->assertJsonPath('data.marquee.text_hex', '#FFDD00');
    }

    public function test_marquee_block_enabled_is_boolean(): void
    {
        ThemeSetting::query()->updateOrCreate(
            ['key' => 'theme.marquee.enabled'],
            ['value_bool' => false, 'value_string' => null, 'value_json' => null, 'value_int' => null]
        );
        Theme::clear();

        $response = $this->getJson('/api/v1/meta/config')->assertOk();

        $enabled = $response->json('data.marquee.enabled');
        $this->assertIsBool($enabled);
        $this->assertFalse($enabled);
    }
}
