<?php

namespace Tests\Feature\Professionals;

use App\Http\Resources\ProfessionalCategoryResource;
use App\Http\Resources\ProfessionalResource;
use App\Models\Professional;
use App\Models\ProfessionalCategory;
use App\Models\ProfessionalFieldDefinition;
use App\Support\Forms\CalendarSystem;
use Illuminate\Http\Request;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Resource-level tests for BS/AD calendar config serialization.
 *
 * Verifies that:
 *  - ProfessionalCategoryResource includes tenant-level calendar config and
 *    per-field `allowed_calendars` for date fields only.
 *  - ProfessionalResource exposes both canonical AD values in `custom_fields`
 *    and BS triplets in `custom_fields_bs` for date fields that have a stored
 *    __bs sibling, without breaking existing consumers.
 */
class ProfessionalApiResourceCalendarTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // These tests resolve resources directly; no tenant HTTP middleware needed.
        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
        ]);

        \Illuminate\Support\Facades\Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    // ─── ProfessionalCategoryResource ────────────────────────────────────────

    public function test_category_resource_includes_tenant_calendar_config(): void
    {
        $category = ProfessionalCategory::factory()->create();

        $data = (new ProfessionalCategoryResource($category))->toArray(new Request());

        $this->assertArrayHasKey('default_calendar', $data);
        $this->assertArrayHasKey('both_render_mode', $data);
        $this->assertContains($data['default_calendar'], CalendarSystem::ALL);
        $this->assertContains($data['both_render_mode'], ['toggle', 'side_by_side']);
    }

    public function test_category_resource_date_field_carries_allowed_calendars(): void
    {
        $category = ProfessionalCategory::factory()->create();
        ProfessionalFieldDefinition::factory()->create([
            'professional_category_id' => $category->id,
            'key' => 'dob',
            'type' => 'date',
            'allowed_calendars' => ['bs'],
            'public_visible' => true,
        ]);

        // Reload with relation so whenLoaded() resolves.
        $category->load('fieldDefinitions');

        $data = (new ProfessionalCategoryResource($category))->toArray(new Request());

        $fields = $data['fields'];
        $this->assertNotEmpty($fields);

        $dobField = collect($fields)->firstWhere('key', 'dob');
        $this->assertNotNull($dobField, 'dob field must be present');
        $this->assertArrayHasKey('allowed_calendars', $dobField);
        // CalendarSystem::normalize(['bs'], default) → ['bs'] since 'bs' is valid
        $this->assertSame(['bs'], $dobField['allowed_calendars']);
    }

    public function test_category_resource_non_date_field_has_no_allowed_calendars(): void
    {
        $category = ProfessionalCategory::factory()->create();
        ProfessionalFieldDefinition::factory()->create([
            'professional_category_id' => $category->id,
            'key' => 'bio',
            'type' => 'text',
            'allowed_calendars' => null,
            'public_visible' => true,
        ]);

        $category->load('fieldDefinitions');

        $data = (new ProfessionalCategoryResource($category))->toArray(new Request());

        $bioField = collect($data['fields'])->firstWhere('key', 'bio');
        $this->assertNotNull($bioField);
        $this->assertArrayNotHasKey('allowed_calendars', $bioField);
    }

    public function test_category_resource_with_date_and_non_date_field(): void
    {
        $category = ProfessionalCategory::factory()->create();
        ProfessionalFieldDefinition::factory()->create([
            'professional_category_id' => $category->id,
            'key' => 'dob',
            'type' => 'date',
            'allowed_calendars' => ['bs'],
            'public_visible' => true,
            'position' => 0,
        ]);
        ProfessionalFieldDefinition::factory()->create([
            'professional_category_id' => $category->id,
            'key' => 'bio',
            'type' => 'text',
            'allowed_calendars' => null,
            'public_visible' => true,
            'position' => 1,
        ]);

        $category->load('fieldDefinitions');

        $data = (new ProfessionalCategoryResource($category))->toArray(new Request());

        $fields = collect($data['fields']);
        $this->assertArrayHasKey('allowed_calendars', $fields->firstWhere('key', 'dob'));
        $this->assertArrayNotHasKey('allowed_calendars', $fields->firstWhere('key', 'bio'));
    }

    // ─── ProfessionalResource ─────────────────────────────────────────────────

    public function test_professional_resource_exposes_canonical_ad_and_bs_sibling(): void
    {
        $category = ProfessionalCategory::factory()->create();
        ProfessionalFieldDefinition::factory()->create([
            'professional_category_id' => $category->id,
            'key' => 'dob',
            'type' => 'date',
            'public_visible' => true,
        ]);

        $professional = Professional::factory()->create([
            'professional_category_id' => $category->id,
            'custom_fields' => [
                'dob' => '2024-10-05',
                'dob__bs' => ['y' => 2081, 'm' => 6, 'd' => 19],
            ],
        ]);

        $resource = (new ProfessionalResource($professional))->withCustom(true);
        $data = $resource->toArray(new Request());

        // canonical AD value untouched
        $this->assertSame('2024-10-05', $data['custom_fields']['dob']);

        // BS sibling exposed under custom_fields_bs
        $this->assertArrayHasKey('custom_fields_bs', $data);
        $this->assertSame(['y' => 2081, 'm' => 6, 'd' => 19], $data['custom_fields_bs']['dob']);
    }

    public function test_professional_resource_custom_fields_bs_empty_when_no_bs_stored(): void
    {
        $category = ProfessionalCategory::factory()->create();
        ProfessionalFieldDefinition::factory()->create([
            'professional_category_id' => $category->id,
            'key' => 'dob',
            'type' => 'date',
            'public_visible' => true,
        ]);

        $professional = Professional::factory()->create([
            'professional_category_id' => $category->id,
            'custom_fields' => ['dob' => '2024-10-05'],
        ]);

        $resource = (new ProfessionalResource($professional))->withCustom(true);
        $data = $resource->toArray(new Request());

        $this->assertSame('2024-10-05', $data['custom_fields']['dob']);
        $this->assertArrayHasKey('custom_fields_bs', $data);
        $this->assertSame([], $data['custom_fields_bs']);
    }

    public function test_professional_resource_bs_sibling_obeys_public_visibility(): void
    {
        $category = ProfessionalCategory::factory()->create();
        // date field — public
        ProfessionalFieldDefinition::factory()->create([
            'professional_category_id' => $category->id,
            'key' => 'dob',
            'type' => 'date',
            'public_visible' => true,
        ]);
        // date field — private; its __bs sibling must NOT appear in custom_fields_bs
        ProfessionalFieldDefinition::factory()->create([
            'professional_category_id' => $category->id,
            'key' => 'secret_date',
            'type' => 'date',
            'public_visible' => false,
        ]);

        $professional = Professional::factory()->create([
            'professional_category_id' => $category->id,
            'custom_fields' => [
                'dob' => '2024-10-05',
                'dob__bs' => ['y' => 2081, 'm' => 6, 'd' => 19],
                'secret_date' => '2020-01-01',
                'secret_date__bs' => ['y' => 2076, 'm' => 9, 'd' => 17],
            ],
        ]);

        $resource = (new ProfessionalResource($professional))->withCustom(true);
        $data = $resource->toArray(new Request());

        $this->assertArrayHasKey('dob', $data['custom_fields_bs']);
        $this->assertArrayNotHasKey('secret_date', $data['custom_fields_bs']);
        $this->assertArrayNotHasKey('secret_date', $data['custom_fields']);
    }

    public function test_professional_resource_without_custom_fields_has_no_bs_key(): void
    {
        $professional = Professional::factory()->create([
            'custom_fields' => null,
        ]);

        $resource = new ProfessionalResource($professional);
        // includeCustomFields defaults to false
        $data = $resource->toArray(new Request());

        $this->assertArrayNotHasKey('custom_fields', $data);
        $this->assertArrayNotHasKey('custom_fields_bs', $data);
    }

    public function test_custom_fields_bs_skips_non_date_field_with_stray_bs_key(): void
    {
        // A public TEXT field that somehow has a stray __bs-shaped value stored.
        // custom_fields_bs must NOT emit a sibling for it — only date fields qualify.
        $category = ProfessionalCategory::factory()->create();
        ProfessionalFieldDefinition::factory()->create([
            'professional_category_id' => $category->id,
            'key' => 'bio',
            'type' => 'text',
            'public_visible' => true,
        ]);

        $professional = Professional::factory()->create([
            'professional_category_id' => $category->id,
            'custom_fields' => [
                'bio' => 'Some biography text',
                'bio__bs' => ['y' => 2081, 'm' => 1, 'd' => 1], // stray BS sibling on a text field
            ],
        ]);

        $resource = (new ProfessionalResource($professional))->withCustom(true);
        $data = $resource->toArray(new Request());

        $this->assertArrayHasKey('custom_fields_bs', $data);
        $this->assertArrayNotHasKey('bio', $data['custom_fields_bs']);
        $this->assertSame([], $data['custom_fields_bs']);
    }

    public function test_resource_handles_null_category_without_error(): void
    {
        // Simulate a professional whose category relation resolves to null at runtime
        // (e.g. a VPS raw-SQL row where professional_category_id references a deleted
        // category). The DB column is NOT NULL so we create normally, then forcibly
        // set the in-memory relation to null to exercise the null-category guard without
        // a schema violation.
        $professional = Professional::factory()->create([
            'custom_fields' => ['some_key' => 'some_value'],
        ]);
        // Overwrite the in-memory relation to simulate a missing/null category.
        $professional->setRelation('category', null);

        $resource = (new ProfessionalResource($professional))->withCustom(true);
        $data = $resource->toArray(new Request());

        $this->assertArrayHasKey('custom_fields', $data);
        $this->assertSame([], $data['custom_fields']);
        $this->assertArrayHasKey('custom_fields_bs', $data);
        $this->assertSame([], $data['custom_fields_bs']);
    }
}
