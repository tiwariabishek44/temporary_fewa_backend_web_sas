<?php

namespace Tests\Feature\Membership;

use App\Models\AppSetting;
use App\Models\MembershipType;
use App\Models\RegistrationField;
use App\Services\Membership\MembershipApplicationService;
use App\Support\Forms\DateFieldCalendarConfig;
use App\Support\Settings\Settings;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Verifies that MembershipApplicationService::getApplicationSchema() serializes
 * calendar config into the schema payload so the mobile registration flow can
 * render date fields with the correct calendar picker:
 *
 *  - date fields carry a normalized `options.allowed_calendars` array
 *  - non-date fields do NOT carry `allowed_calendars`
 *  - `settings.default_calendar` and `settings.both_render_mode` appear top-level
 */
class ApplicationSchemaCalendarTest extends TestCase
{
    use RefreshDatabase;

    private MembershipType $membershipType;

    private RegistrationField $dateField;

    private RegistrationField $textField;

    protected function setUp(): void
    {
        parent::setUp();

        $this->membershipType = MembershipType::factory()->create([
            'code_numeric' => '99',
            'name_en'      => 'Calendar Schema Test Type',
            'is_active'    => true,
        ]);

        // Date field that only allows BS — normalized output must be ['bs'].
        $this->dateField = RegistrationField::create([
            'code'        => 'dob_schema_test',
            'field_type'  => RegistrationField::TYPE_DATE,
            'label_en'    => 'Date of Birth',
            'label_ne'    => 'जन्म मिति',
            'options'     => ['allowed_calendars' => ['bs']],
            'order_index' => 1,
            'is_active'   => true,
        ]);
        $this->dateField->update(['for_membership_type_ids' => [$this->membershipType->id]]);

        // Text field — must NOT receive allowed_calendars.
        $this->textField = RegistrationField::create([
            'code'        => 'full_name_schema_test',
            'field_type'  => RegistrationField::TYPE_TEXT,
            'label_en'    => 'Full Name',
            'label_ne'    => 'पुरा नाम',
            'options'     => [],
            'order_index' => 2,
            'is_active'   => true,
        ]);
        $this->textField->update(['for_membership_type_ids' => [$this->membershipType->id]]);
    }

    public function test_date_field_carries_normalized_allowed_calendars(): void
    {
        $schema = $this->schema();

        $dateField = $this->findField($schema, 'dob_schema_test');

        $this->assertNotNull($dateField, 'date field must appear in schema fields');
        $this->assertArrayHasKey('allowed_calendars', $dateField['options']);
        $this->assertSame(['bs'], $dateField['options']['allowed_calendars']);
    }

    public function test_non_date_field_has_no_allowed_calendars(): void
    {
        $schema = $this->schema();

        $textField = $this->findField($schema, 'full_name_schema_test');

        $this->assertNotNull($textField, 'text field must appear in schema fields');
        $this->assertArrayNotHasKey('allowed_calendars', $textField['options'] ?? []);
    }

    public function test_schema_settings_carry_tenant_default_calendar(): void
    {
        $schema = $this->schema();

        $this->assertArrayHasKey('default_calendar', $schema['settings']);
        $this->assertContains($schema['settings']['default_calendar'], ['ad', 'bs']);
    }

    public function test_schema_settings_carry_both_render_mode(): void
    {
        $schema = $this->schema();

        $this->assertArrayHasKey('both_render_mode', $schema['settings']);
        $this->assertContains($schema['settings']['both_render_mode'], ['toggle', 'side_by_side']);
    }

    public function test_schema_reflects_custom_tenant_calendar_config(): void
    {
        // Persist a non-default tenant config and flush the cache.
        AppSetting::query()->updateOrCreate(
            ['key' => DateFieldCalendarConfig::DEFAULT_CALENDAR_KEY],
            ['value_string' => 'bs'],
        );
        AppSetting::query()->updateOrCreate(
            ['key' => DateFieldCalendarConfig::BOTH_RENDER_MODE_KEY],
            ['value_string' => 'side_by_side'],
        );
        Settings::flushCache();

        $schema = $this->schema();

        $this->assertSame('bs', $schema['settings']['default_calendar']);
        $this->assertSame('side_by_side', $schema['settings']['both_render_mode']);

        // When the date field has no explicit allowed_calendars but the tenant
        // default is 'bs', CalendarSystem::normalize(null, 'bs') must fall back
        // to ['bs']. The field already has ['bs'] set, so the result should still
        // be ['bs'].
        $dateField = $this->findField($schema, 'dob_schema_test');
        $this->assertSame(['bs'], $dateField['options']['allowed_calendars']);
    }

    // ─── Helpers ──────────────────────────────────────────────────────────────

    private function schema(): array
    {
        /** @var MembershipApplicationService $service */
        $service = app(MembershipApplicationService::class);

        return $service->getApplicationSchema($this->membershipType->id);
    }

    /**
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>|null
     */
    private function findField(array $schema, string $code): ?array
    {
        foreach ($schema['fields'] as $field) {
            if ($field['code'] === $code) {
                return $field;
            }
        }

        return null;
    }
}
