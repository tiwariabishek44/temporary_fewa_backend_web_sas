<?php

namespace Tests\Feature\Remittance\Public;

use App\Models\AppSetting;
use App\Models\RemittanceEntry;
use App\Models\RemittanceFieldDefinition;
use App\Models\RemittancePage;
use App\Support\Settings\Settings;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Public Remittance page smoke tests.
 *
 * Covers:
 *  (a) /remittance returns 200 and renders active providers (including examples).
 *  (b) The page-header (intro title) renders in the hero.
 *  (c) Inactive providers are absent; example providers ARE shown (public rule).
 *  (d) Module gate: /remittance 404s when the module is disabled.
 *  (e) Locale: en shows name_en, ne shows name_ne.
 *
 * Mirrors the PublicServicesPageTest harness: localhost is a central domain, so
 * tenancy middleware is skipped and the module is toggled via the
 * `modules.remittance` AppSetting that CheckModuleEnabled reads.
 */
class PublicRemittancePageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
        ]);

        $this->enableModule(true);
    }

    private function enableModule(bool $enabled): void
    {
        AppSetting::query()->updateOrCreate(
            ['key' => 'modules.remittance'],
            ['value_bool' => $enabled, 'value_string' => null, 'value_int' => null, 'value_json' => null]
        );
        Settings::flushCache();
    }

    private function seedNameField(): void
    {
        RemittanceFieldDefinition::factory()->create(['key' => 'name_en', 'scope' => 'entry', 'label_en' => 'Name', 'type' => 'text', 'sort_order' => 10]);
        RemittanceFieldDefinition::factory()->page()->create(['key' => 'name_ne', 'scope' => 'entry', 'label_en' => 'Name NE', 'type' => 'text', 'sort_order' => 20]);
    }

    public function test_index_renders_active_providers_including_examples(): void
    {
        RemittanceFieldDefinition::factory()->create(['key' => 'name_en', 'scope' => 'entry', 'label_en' => 'Name', 'type' => 'text', 'sort_order' => 10]);
        RemittancePage::query()->create(['id' => 1, 'custom_fields' => ['intro_title_en' => 'Remittance Services']]);

        // A normal active provider.
        RemittanceEntry::factory()->create([
            'is_active' => true, 'is_example' => false,
            'custom_fields' => ['name_en' => 'Prabhu Remit'],
            'sort_order' => 10,
        ]);
        // A seeded example provider — MUST appear publicly.
        RemittanceEntry::factory()->create([
            'is_active' => true, 'is_example' => true,
            'custom_fields' => ['name_en' => 'IME Remit'],
            'sort_order' => 20,
        ]);
        // An inactive provider — must NOT appear.
        RemittanceEntry::factory()->create([
            'is_active' => false, 'is_example' => false,
            'custom_fields' => ['name_en' => 'Hidden Provider'],
            'sort_order' => 30,
        ]);

        $response = $this->get('/remittance');

        $response->assertOk();
        // Hero shows the page-header intro title.
        $response->assertSee('Remittance Services', false);
        // Active providers (including the example) render.
        $response->assertSee('Prabhu Remit', false);
        $response->assertSee('IME Remit', false);
        // Inactive provider is absent.
        $response->assertDontSee('Hidden Provider', false);
    }

    public function test_en_locale_renders_name_en(): void
    {
        $this->seedNameField();

        RemittanceEntry::factory()->create([
            'is_active' => true, 'is_example' => false,
            'custom_fields' => ['name_en' => 'English Provider Name', 'name_ne' => 'नेपाली नाम'],
            'sort_order' => 10,
        ]);

        $response = $this->get('/remittance');
        $response->assertOk();
        $response->assertSee('English Provider Name', false);
    }

    public function test_ne_locale_renders_name_ne(): void
    {
        $this->seedNameField();

        RemittanceEntry::factory()->create([
            'is_active' => true, 'is_example' => false,
            'custom_fields' => ['name_en' => 'English Provider Name', 'name_ne' => 'नेपाली प्रदायक नाम'],
            'sort_order' => 10,
        ]);

        $response = $this->withCookie('fewaoms_locale', 'ne')->get('/remittance');
        $response->assertOk();
        $response->assertSee('नेपाली प्रदायक नाम', false);
    }

    public function test_index_returns_404_when_module_disabled(): void
    {
        $this->enableModule(false);

        $this->get('/remittance')->assertNotFound();
    }
}
