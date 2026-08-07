<?php

namespace Tests\Feature\Superadmin;

use App\Livewire\Superadmin\Tenants\MemberTypesTab;
use App\Models\MembershipType;
use App\Models\MemberType;
use App\Models\RegistrationField;
use App\Models\SuperadminUser;
use App\Models\Tenant;
use App\Support\Forms\CalendarSystem;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * Tests for the allowed_calendars multi-select on date registration fields.
 *
 * Mirrors the harness from MemberTypesTabTest: superadmin auth, shared lak_101
 * tenant DB via RefreshTwoDatabases + CreatesTenant, tearDown cleans up
 * rf_test_* rows to prevent leaking across the test run.
 */
class RegistrationFieldCalendarTest extends TestCase
{
    use CreatesTenant;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        URL::defaults(['centraldomain' => config('tenancy.central_domains')[0] ?? 'localhost']);
        Event::fake([TenantCreated::class, TenantDeleted::class]);

        $admin = SuperadminUser::create([
            'name' => 'Sup',
            'email' => 'sup+cal+'.uniqid().'@fewaoms.test',
            'password' => bcrypt('x'),
            'is_active' => true,
        ]);
        $this->actingAs($admin, 'superadmin');
    }

    protected function tearDown(): void
    {
        $tenant = $this->createTestTenant('cal-teardown');
        $tenant->run(function (): void {
            \App\Models\RegistrationField::where('code', 'like', 'rf_test_%')->delete();
            MemberType::query()->delete();
            MembershipType::where('name_en', 'like', 'General Member%')->delete();
        });

        parent::tearDown();
    }

    /**
     * Create a saved registration-mode member type backed by a membership type.
     * Mirrors the helper in MemberTypesTabTest.
     */
    private function seedRegistrationMemberType(Tenant $tenant): array
    {
        return $tenant->run(function () {
            $membershipType = MembershipType::create([
                'code_numeric' => (string) random_int(1000, 9999),
                'name_en' => 'General Member '.uniqid(),
            ]);

            $memberType = MemberType::create([
                'slug' => 'reg-cal-'.uniqid(),
                'name_en' => 'Registration Type Cal',
                'mode' => MemberType::MODE_REGISTRATION,
                'membership_type_id' => $membershipType->id,
                'order_index' => 10,
                'is_active' => true,
                'public_visible' => true,
            ]);

            return [$memberType->id, $membershipType->id];
        });
    }

    /**
     * Creating a date registration field with allowed_calendars=['ad','bs']
     * persists options['allowed_calendars'] === ['ad','bs'] on the RegistrationField.
     */
    public function test_date_field_with_both_calendars_persists_allowed_calendars(): void
    {
        $tenant = $this->createTestTenant('cal-both');
        [$memberTypeId] = $this->seedRegistrationMemberType($tenant);

        $code = 'rf_test_'.strtolower(\Illuminate\Support\Str::random(8));

        Livewire::test(MemberTypesTab::class, ['tenant' => $tenant])
            ->call('editType', $memberTypeId)
            ->set('newRegistrationField.code', $code)
            ->set('newRegistrationField.field_type', RegistrationField::TYPE_DATE)
            ->set('newRegistrationField.label_en', 'Date of Birth')
            ->set('newRegistrationField.options.allowed_calendars', CalendarSystem::ALL)
            ->call('createRegistrationField')
            ->assertHasNoErrors();

        $field = $tenant->run(fn () => RegistrationField::where('code', $code)->first());

        $this->assertNotNull($field, 'Date registration field was not persisted.');
        $this->assertSame(RegistrationField::TYPE_DATE, $field->field_type);
        $this->assertIsArray($field->options);
        $this->assertArrayHasKey('allowed_calendars', $field->options);
        $this->assertSame(CalendarSystem::ALL, $field->options['allowed_calendars']);
    }

    /**
     * A date field with allowed_calendars=['ad'] only persists only 'ad'.
     */
    public function test_date_field_with_single_calendar_persists_correctly(): void
    {
        $tenant = $this->createTestTenant('cal-single');
        [$memberTypeId] = $this->seedRegistrationMemberType($tenant);

        $code = 'rf_test_'.strtolower(\Illuminate\Support\Str::random(8));

        Livewire::test(MemberTypesTab::class, ['tenant' => $tenant])
            ->call('editType', $memberTypeId)
            ->set('newRegistrationField.code', $code)
            ->set('newRegistrationField.field_type', RegistrationField::TYPE_DATE)
            ->set('newRegistrationField.label_en', 'Expiry Date')
            ->set('newRegistrationField.options.allowed_calendars', ['ad'])
            ->call('createRegistrationField')
            ->assertHasNoErrors();

        $field = $tenant->run(fn () => RegistrationField::where('code', $code)->first());

        $this->assertNotNull($field);
        $this->assertSame(['ad'], $field->options['allowed_calendars']);
    }

    /**
     * A date field with no calendars selected results in no allowed_calendars
     * key stored (null options).
     */
    public function test_date_field_with_no_calendars_stores_null_options(): void
    {
        $tenant = $this->createTestTenant('cal-none');
        [$memberTypeId] = $this->seedRegistrationMemberType($tenant);

        $code = 'rf_test_'.strtolower(\Illuminate\Support\Str::random(8));

        Livewire::test(MemberTypesTab::class, ['tenant' => $tenant])
            ->call('editType', $memberTypeId)
            ->set('newRegistrationField.code', $code)
            ->set('newRegistrationField.field_type', RegistrationField::TYPE_DATE)
            ->set('newRegistrationField.label_en', 'Issue Date')
            ->set('newRegistrationField.options.allowed_calendars', [])
            ->call('createRegistrationField')
            ->assertHasNoErrors();

        $field = $tenant->run(fn () => RegistrationField::where('code', $code)->first());

        $this->assertNotNull($field);
        // Empty allowed_calendars → FieldValidator stores null options (no restriction).
        $this->assertNull($field->options);
    }

    /**
     * A non-date field (text) must NOT get allowed_calendars in its options.
     */
    public function test_non_date_field_does_not_get_allowed_calendars(): void
    {
        $tenant = $this->createTestTenant('cal-nondate');
        [$memberTypeId] = $this->seedRegistrationMemberType($tenant);

        $code = 'rf_test_'.strtolower(\Illuminate\Support\Str::random(8));

        Livewire::test(MemberTypesTab::class, ['tenant' => $tenant])
            ->call('editType', $memberTypeId)
            ->set('newRegistrationField.code', $code)
            ->set('newRegistrationField.field_type', RegistrationField::TYPE_TEXT)
            ->set('newRegistrationField.label_en', 'Full Name')
            ->call('createRegistrationField')
            ->assertHasNoErrors();

        $field = $tenant->run(fn () => RegistrationField::where('code', $code)->first());

        $this->assertNotNull($field);
        $this->assertSame(RegistrationField::TYPE_TEXT, $field->field_type);
        // Text fields: options is null, no allowed_calendars key.
        $this->assertNull($field->options);
    }

    /**
     * An invalid calendar value (e.g. 'xx') must be rejected before persisting.
     */
    public function test_invalid_calendar_value_is_rejected(): void
    {
        $tenant = $this->createTestTenant('cal-invalid');
        [$memberTypeId] = $this->seedRegistrationMemberType($tenant);

        $code = 'rf_test_'.strtolower(\Illuminate\Support\Str::random(8));

        Livewire::test(MemberTypesTab::class, ['tenant' => $tenant])
            ->call('editType', $memberTypeId)
            ->set('newRegistrationField.code', $code)
            ->set('newRegistrationField.field_type', RegistrationField::TYPE_DATE)
            ->set('newRegistrationField.label_en', 'Date Field')
            ->set('newRegistrationField.options.allowed_calendars', ['xx', 'invalid'])
            ->call('createRegistrationField')
            ->assertHasErrors('newRegistrationField.options.allowed_calendars');

        // Nothing was persisted.
        $exists = $tenant->run(fn () => RegistrationField::where('code', $code)->exists());
        $this->assertFalse($exists, 'Field should not be persisted when calendar values are invalid.');
    }

    /**
     * Switching the field type to date via updatedNewRegistrationFieldFieldType
     * seeds the options with an empty allowed_calendars array.
     */
    public function test_switching_to_date_type_seeds_allowed_calendars_in_options(): void
    {
        $tenant = $this->createTestTenant('cal-switch');
        [$memberTypeId] = $this->seedRegistrationMemberType($tenant);

        Livewire::test(MemberTypesTab::class, ['tenant' => $tenant])
            ->call('editType', $memberTypeId)
            ->set('newRegistrationField.field_type', RegistrationField::TYPE_DATE)
            ->assertSet('newRegistrationField.options', ['allowed_calendars' => []]);
    }
}
