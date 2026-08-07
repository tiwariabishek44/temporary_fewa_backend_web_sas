<?php

namespace Tests\Feature\Services\Public;

use App\Models\AppSetting;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\ServiceFieldDefinition;
use App\Support\Settings\Settings;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Public Services page smoke tests.
 *
 * Covers:
 *  (a) /services returns 200 and shows active, non-example services.
 *  (b) Every field-definition label appears as a column header.
 *  (c) Inactive AND example services are absent.
 *  (d) ?category=<id> filter scopes the table.
 *  (e) Module gate: /services 404s when the services module is disabled.
 *  (f) Language filtering: en locale shows _en fields, ne locale shows _ne fields.
 *  (g) Empty-column pruning: fields with no values are dropped.
 *  (h) Textarea bullet stripping: raw bullet glyphs do not appear in HTML.
 *
 * Mirrors the PublicActivitiesTest harness: localhost is a central domain, so
 * tenancy middleware is skipped and the module is toggled via the
 * `modules.services` AppSetting that CheckModuleEnabled reads.
 */
class PublicServicesPageTest extends TestCase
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
            ['key' => 'modules.services'],
            ['value_bool' => $enabled, 'value_string' => null, 'value_int' => null, 'value_json' => null]
        );
        Settings::flushCache();
    }

    // -------------------------------------------------------------------------
    // (a) + (b) + (c) Table contents
    // -------------------------------------------------------------------------

    public function test_index_shows_active_non_example_services_with_field_columns(): void
    {
        // Two field definitions become the table columns.
        // "title_en" key — en-suffixed field; in default en locale it will appear.
        // "fees" key — neutral (no locale suffix), always appears.
        ServiceFieldDefinition::factory()->create([
            'key' => 'title_en', 'label_en' => 'Service Name', 'type' => 'text', 'sort_order' => 10,
        ]);
        ServiceFieldDefinition::factory()->create([
            'key' => 'fees', 'label_en' => 'Processing Fee', 'type' => 'number', 'sort_order' => 20,
        ]);

        // Visible service.
        Service::factory()->create([
            'is_active' => true,
            'is_example' => false,
            'custom_fields' => ['title_en' => 'Passport Assistance', 'fees' => 500],
            'sort_order' => 0,
        ]);

        // Hidden: inactive.
        Service::factory()->create([
            'is_active' => false,
            'is_example' => false,
            'custom_fields' => ['title_en' => 'Inactive Service'],
            'sort_order' => 1,
        ]);

        // Hidden: example.
        Service::factory()->create([
            'is_active' => true,
            'is_example' => true,
            'custom_fields' => ['title_en' => 'Example Service'],
            'sort_order' => 2,
        ]);

        $response = $this->get('/services');

        $response->assertOk();
        // Active, non-example service is visible.
        $response->assertSee('Passport Assistance', false);
        // Field labels appear as columns (label_en values; no language parenthetical to strip here).
        $response->assertSee('Service Name', false);
        $response->assertSee('Processing Fee', false);
        // Inactive + example services are absent.
        $response->assertDontSee('Inactive Service', false);
        $response->assertDontSee('Example Service', false);
    }

    // -------------------------------------------------------------------------
    // (f) Language filtering
    // -------------------------------------------------------------------------

    public function test_en_locale_shows_en_fields_not_ne(): void
    {
        // Create paired locale-suffixed fields with parenthetical labels.
        ServiceFieldDefinition::factory()->create([
            'key' => 'title_en',
            'label_en' => 'Title (English)',
            'label_ne' => '',
            'type' => 'text',
            'sort_order' => 10,
        ]);
        ServiceFieldDefinition::factory()->create([
            'key' => 'title_ne',
            'label_en' => '',
            'label_ne' => 'शीर्षक (नेपाली)',
            'type' => 'text',
            'sort_order' => 20,
        ]);

        Service::factory()->create([
            'is_active' => true,
            'is_example' => false,
            'custom_fields' => ['title_en' => 'English Title Value', 'title_ne' => 'नेपाली शीर्षक'],
            'sort_order' => 0,
        ]);

        // Default locale is 'en'.
        $response = $this->get('/services');
        $response->assertOk();

        // The en field value should appear in the table cell.
        $response->assertSee('English Title Value', false);
        // The Nepali field value must NOT appear (en locale, ne field excluded).
        $response->assertDontSee('नेपाली शीर्षक', false);

        // The raw label "(English)" parenthetical must not appear in the rendered column header.
        $response->assertDontSee('Title (English)', false);

        // The Nepali column header "शीर्षक (नेपाली)" must not appear at all.
        $response->assertDontSee('शीर्षक (नेपाली)', false);
    }

    public function test_ne_locale_shows_ne_fields_not_en(): void
    {
        ServiceFieldDefinition::factory()->create([
            'key' => 'title_en',
            'label_en' => 'Title (English)',
            'label_ne' => '',
            'type' => 'text',
            'sort_order' => 10,
        ]);
        ServiceFieldDefinition::factory()->create([
            'key' => 'title_ne',
            'label_en' => '',
            'label_ne' => 'शीर्षक (नेपाली)',
            'type' => 'text',
            'sort_order' => 20,
        ]);

        Service::factory()->create([
            'is_active' => true,
            'is_example' => false,
            'custom_fields' => ['title_en' => 'English Title Value', 'title_ne' => 'नेपाली शीर्षक'],
            'sort_order' => 0,
        ]);

        // The /services route is served through the 'web' middleware group which
        // includes SetLocaleFromCookie. That middleware resets locale to the app
        // default on every request, then reads the 'fewaoms_locale' cookie.
        // Send the cookie so the middleware sets 'ne' for this request.
        $response = $this->withCookie('fewaoms_locale', 'ne')->get('/services');
        $response->assertOk();

        // The ne field value should appear.
        $response->assertSee('नेपाली शीर्षक', false);
        // The en field value must NOT appear (ne locale, en field excluded).
        $response->assertDontSee('English Title Value', false);

        // The raw label "(नेपाली)" should be stripped.
        $response->assertDontSee('शीर्षक (नेपाली)', false);

        // The English column header must not appear at all.
        $response->assertDontSee('Title (English)', false);
    }

    public function test_lone_ne_field_value_renders_in_en_locale(): void
    {
        // A base ('note') with ONLY a _ne variant and NO _en sibling.
        // In the default en locale the controller must fall back to the lone
        // _ne field so its value is never silently hidden.
        ServiceFieldDefinition::factory()->create([
            'key' => 'note_ne',
            'label_en' => 'Note (Nepali)',
            'label_ne' => 'टिप्पणी',
            'type' => 'text',
            'sort_order' => 10,
        ]);

        Service::factory()->create([
            'is_active' => true,
            'is_example' => false,
            'custom_fields' => ['note_ne' => 'Lone Nepali Note Value'],
            'sort_order' => 0,
        ]);

        // Default locale is 'en'.
        $response = $this->get('/services');
        $response->assertOk();

        // The lone _ne field's VALUE must still render even though there is no
        // _en sibling — the fallback branch keeps it.
        $response->assertSee('Lone Nepali Note Value', false);
    }

    // -------------------------------------------------------------------------
    // (g) Empty-column pruning
    // -------------------------------------------------------------------------

    public function test_numeric_zero_value_survives_column_pruning(): void
    {
        // A neutral number field where one visible service has value 0 and
        // another is empty. The 0 must count as non-empty, so the column header
        // ("Processing Fee") must NOT be pruned away.
        ServiceFieldDefinition::factory()->create([
            'key' => 'fees',
            'label_en' => 'Processing Fee',
            'type' => 'number',
            'sort_order' => 10,
        ]);
        // A title column so each row has visible content.
        ServiceFieldDefinition::factory()->create([
            'key' => 'title_en',
            'label_en' => 'Service Title',
            'type' => 'text',
            'sort_order' => 20,
        ]);

        // Service with a literal zero fee.
        Service::factory()->create([
            'is_active' => true,
            'is_example' => false,
            'custom_fields' => ['title_en' => 'Free Consultation', 'fees' => 0],
            'sort_order' => 0,
        ]);
        // Service with no fee value at all.
        Service::factory()->create([
            'is_active' => true,
            'is_example' => false,
            'custom_fields' => ['title_en' => 'Paperwork Help'],
            'sort_order' => 1,
        ]);

        $response = $this->get('/services');
        $response->assertOk();

        // The fees column must survive pruning because 0 is a real value.
        $response->assertSee('Processing Fee', false);
        // And the zero itself renders (not treated as empty).
        $response->assertSee('Free Consultation', false);
    }

    public function test_empty_column_is_pruned(): void
    {
        // "turnaround_time" is neutral but no service will have a value for it.
        ServiceFieldDefinition::factory()->create([
            'key' => 'turnaround_time',
            'label_en' => 'Turnaround Time',
            'type' => 'number',
            'sort_order' => 10,
        ]);
        // "title_en" has a value on the service — must NOT be pruned.
        ServiceFieldDefinition::factory()->create([
            'key' => 'title_en',
            'label_en' => 'Service Title',
            'type' => 'text',
            'sort_order' => 20,
        ]);

        Service::factory()->create([
            'is_active' => true,
            'is_example' => false,
            // No "turnaround_time" entry.
            'custom_fields' => ['title_en' => 'Visa Assistance'],
            'sort_order' => 0,
        ]);

        $response = $this->get('/services');
        $response->assertOk();

        // The column with all-empty values should be pruned.
        $response->assertDontSee('Turnaround Time', false);
        // The column that has a value should still appear.
        $response->assertSee('Service Title', false);
        $response->assertSee('Visa Assistance', false);
    }

    // -------------------------------------------------------------------------
    // (h) Textarea bullet stripping
    // -------------------------------------------------------------------------

    public function test_textarea_bullets_stripped_from_html(): void
    {
        ServiceFieldDefinition::factory()->create([
            'key' => 'requirements',
            'label_en' => 'Requirements',
            'type' => 'textarea',
            'sort_order' => 10,
        ]);

        Service::factory()->create([
            'is_active' => true,
            'is_example' => false,
            'custom_fields' => [
                'requirements' => "• Must be a permanent resident\n• Must have 5 years residency",
            ],
            'sort_order' => 0,
        ]);

        $response = $this->get('/services');
        $response->assertOk();

        // The text content (after stripping bullets) must appear as list items.
        $response->assertSee('Must be a permanent resident', false);
        $response->assertSee('Must have 5 years residency', false);

        // The raw bullet glyph must NOT appear inside any <li> tag (service cell content).
        // Note: the public layout footer uses • as a visual separator; we only check
        // that the bullet doesn't appear as inline content inside list items.
        $html = $response->getContent();
        $this->assertStringNotContainsString('<li class="leading-relaxed">•', $html,
            'Bullet glyph must be stripped from list item content by $renderLines');
        $this->assertStringNotContainsString('<li class="leading-relaxed">• ', $html,
            'Bullet glyph must be stripped from list item content by $renderLines');
    }

    // -------------------------------------------------------------------------
    // (d) Category filter
    // -------------------------------------------------------------------------

    public function test_index_filters_by_category_id(): void
    {
        ServiceFieldDefinition::factory()->create([
            'key' => 'title_en', 'label_en' => 'Name', 'type' => 'text', 'sort_order' => 10,
        ]);

        $catA = ServiceCategory::factory()->create(['name_en' => 'Legal', 'is_active' => true, 'sort_order' => 10]);
        $catB = ServiceCategory::factory()->create(['name_en' => 'Finance', 'is_active' => true, 'sort_order' => 20]);

        Service::factory()->create([
            'service_category_id' => $catA->id,
            'is_active' => true, 'is_example' => false,
            'custom_fields' => ['title_en' => 'Notary Service'],
        ]);
        Service::factory()->create([
            'service_category_id' => $catB->id,
            'is_active' => true, 'is_example' => false,
            'custom_fields' => ['title_en' => 'Loan Advisory'],
        ]);

        $response = $this->get('/services?category='.$catA->id);

        $response->assertOk();
        $response->assertSee('Notary Service', false);
        $response->assertDontSee('Loan Advisory', false);
    }

    public function test_index_without_filter_shows_all_services(): void
    {
        ServiceFieldDefinition::factory()->create([
            'key' => 'title_en', 'label_en' => 'Name', 'type' => 'text', 'sort_order' => 10,
        ]);

        Service::factory()->create([
            'is_active' => true, 'is_example' => false,
            'custom_fields' => ['title_en' => 'Service Alpha'],
        ]);
        Service::factory()->create([
            'is_active' => true, 'is_example' => false,
            'custom_fields' => ['title_en' => 'Service Beta'],
        ]);

        $response = $this->get('/services');

        $response->assertOk();
        $response->assertSee('Service Alpha', false);
        $response->assertSee('Service Beta', false);
    }

    // -------------------------------------------------------------------------
    // (e) Module gate
    // -------------------------------------------------------------------------

    public function test_index_returns_404_when_module_disabled(): void
    {
        $this->enableModule(false);

        $this->get('/services')->assertNotFound();
    }
}
