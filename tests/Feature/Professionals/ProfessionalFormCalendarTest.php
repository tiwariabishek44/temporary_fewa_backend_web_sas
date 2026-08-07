<?php

namespace Tests\Feature\Professionals;

use App\Livewire\Admin\Professionals\ProfessionalCreate;
use App\Livewire\Admin\Professionals\ProfessionalEdit;
use App\Models\AdminUser;
use App\Models\Permission;
use App\Models\Professional;
use App\Models\ProfessionalCategory;
use App\Models\ProfessionalFieldDefinition;
use App\Support\Calendar\NepaliCalendar;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Verifies that ProfessionalEdit and ProfessionalCreate correctly wire the
 * composite BS/AD date widget: mount builds the structured buffer from stored
 * canonical values, and save routes them through DateFieldSubmissionHandler.
 */
class ProfessionalFormCalendarTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    // ─── processCustomFieldsForSave (via ProfessionalEdit / ProfessionalCreate) ─

    public function test_bs_structured_input_stores_ad_canonical_and_bs_sibling(): void
    {
        $this->actingAsAdminWithPermissions(['professionals.view', 'professionals.manage']);

        $category = ProfessionalCategory::factory()->create();

        $field = ProfessionalFieldDefinition::factory()->create([
            'professional_category_id' => $category->id,
            'key'               => 'dob',
            'label_en'          => 'Date of Birth',
            'type'              => 'date',
            'allowed_calendars' => ['ad', 'bs'],
            'required'          => false,
        ]);

        // Build a valid professional to use ProfessionalEdit
        $professional = Professional::factory()->create([
            'professional_category_id' => $category->id,
            'custom_fields' => null,
        ]);

        $cal = app(NepaliCalendar::class);
        $expectedAd = $cal->toAd(2081, 1, 1)->format('Y-m-d');

        Livewire::test(ProfessionalEdit::class, ['id' => $professional->id])
            ->set('custom_fields.dob', [
                'calendar' => 'bs',
                'date'     => '',
                'bs'       => ['y' => 2081, 'm' => 1, 'd' => 1],
            ])
            ->call('save')
            ->assertHasNoErrors();

        $cf = $professional->fresh()->custom_fields;

        $this->assertSame($expectedAd, $cf['dob']);
        $this->assertSame(['y' => 2081, 'm' => 1, 'd' => 1], $cf['dob__bs']);
    }

    public function test_ad_structured_input_stores_ad_scalar_no_sibling(): void
    {
        $this->actingAsAdminWithPermissions(['professionals.view', 'professionals.manage']);

        $category = ProfessionalCategory::factory()->create();

        ProfessionalFieldDefinition::factory()->create([
            'professional_category_id' => $category->id,
            'key'               => 'dob',
            'label_en'          => 'Date of Birth',
            'type'              => 'date',
            'allowed_calendars' => ['ad', 'bs'],
            'required'          => false,
        ]);

        $professional = Professional::factory()->create([
            'professional_category_id' => $category->id,
            'custom_fields' => null,
        ]);

        Livewire::test(ProfessionalEdit::class, ['id' => $professional->id])
            ->set('custom_fields.dob', [
                'calendar' => 'ad',
                'date'     => '2024-10-05',
                'bs'       => ['y' => '', 'm' => '', 'd' => ''],
            ])
            ->call('save')
            ->assertHasNoErrors();

        $cf = $professional->fresh()->custom_fields;

        $this->assertSame('2024-10-05', $cf['dob']);
        $this->assertArrayNotHasKey('dob__bs', $cf);
    }

    public function test_disallowed_calendar_throws_validation_exception(): void
    {
        $this->actingAsAdminWithPermissions(['professionals.view', 'professionals.manage']);

        $category = ProfessionalCategory::factory()->create();

        ProfessionalFieldDefinition::factory()->create([
            'professional_category_id' => $category->id,
            'key'               => 'dob',
            'label_en'          => 'Date of Birth',
            'type'              => 'date',
            'allowed_calendars' => ['ad'],   // only AD allowed
            'required'          => false,
        ]);

        $professional = Professional::factory()->create([
            'professional_category_id' => $category->id,
            'custom_fields' => null,
        ]);

        Livewire::test(ProfessionalEdit::class, ['id' => $professional->id])
            ->set('custom_fields.dob', [
                'calendar' => 'bs',      // BS not allowed
                'date'     => '',
                'bs'       => ['y' => 2081, 'm' => 1, 'd' => 1],
            ])
            ->call('save')
            ->assertHasErrors(['custom_fields.dob']);
    }

    public function test_required_date_empty_throws_validation_exception(): void
    {
        $this->actingAsAdminWithPermissions(['professionals.view', 'professionals.manage']);

        $category = ProfessionalCategory::factory()->create();

        ProfessionalFieldDefinition::factory()->create([
            'professional_category_id' => $category->id,
            'key'               => 'dob',
            'label_en'          => 'Date of Birth',
            'type'              => 'date',
            'allowed_calendars' => ['ad'],
            'required'          => true,
        ]);

        $professional = Professional::factory()->create([
            'professional_category_id' => $category->id,
            'custom_fields' => null,
        ]);

        Livewire::test(ProfessionalEdit::class, ['id' => $professional->id])
            ->set('custom_fields.dob', [
                'calendar' => 'ad',
                'date'     => '',
                'bs'       => ['y' => '', 'm' => '', 'd' => ''],
            ])
            ->call('save')
            ->assertHasErrors(['custom_fields.dob']);
    }

    public function test_non_date_custom_fields_are_passed_through_unchanged(): void
    {
        $this->actingAsAdminWithPermissions(['professionals.view', 'professionals.manage']);

        $category = ProfessionalCategory::factory()->create();

        ProfessionalFieldDefinition::factory()->create([
            'professional_category_id' => $category->id,
            'key'      => 'specialty',
            'label_en' => 'Specialty',
            'type'     => 'text',
            'required' => true,
        ]);

        $professional = Professional::factory()->create([
            'professional_category_id' => $category->id,
            'custom_fields' => null,
        ]);

        Livewire::test(ProfessionalEdit::class, ['id' => $professional->id])
            ->set('custom_fields.specialty', 'Cardiology')
            ->call('save')
            ->assertHasNoErrors();

        $cf = $professional->fresh()->custom_fields;
        $this->assertSame('Cardiology', $cf['specialty']);
    }

    // ─── Mount round-trip (ProfessionalEdit) ──────────────────────────────────

    public function test_edit_mount_builds_structured_buffer_for_bs_stored_date(): void
    {
        $this->actingAsAdminWithPermissions(['professionals.view', 'professionals.manage']);

        $category = ProfessionalCategory::factory()->create();

        ProfessionalFieldDefinition::factory()->create([
            'professional_category_id' => $category->id,
            'key'               => 'dob',
            'label_en'          => 'Date of Birth',
            'type'              => 'date',
            'allowed_calendars' => ['ad', 'bs'],
            'required'          => false,
        ]);

        $cal = app(NepaliCalendar::class);
        $adDate = $cal->toAd(2081, 2, 15)->format('Y-m-d');

        $professional = Professional::factory()->create([
            'professional_category_id' => $category->id,
            'custom_fields' => [
                'dob'      => $adDate,
                'dob__bs'  => ['y' => 2081, 'm' => 2, 'd' => 15],
            ],
        ]);

        Livewire::test(ProfessionalEdit::class, ['id' => $professional->id])
            ->assertSet('custom_fields.dob.calendar', 'bs')
            ->assertSet('custom_fields.dob.date', $adDate)
            ->assertSet('custom_fields.dob.bs', ['y' => 2081, 'm' => 2, 'd' => 15]);
    }

    public function test_edit_mount_builds_structured_buffer_for_ad_stored_date(): void
    {
        $this->actingAsAdminWithPermissions(['professionals.view', 'professionals.manage']);

        $category = ProfessionalCategory::factory()->create();

        ProfessionalFieldDefinition::factory()->create([
            'professional_category_id' => $category->id,
            'key'               => 'dob',
            'label_en'          => 'Date of Birth',
            'type'              => 'date',
            'allowed_calendars' => ['ad'],
            'required'          => false,
        ]);

        $professional = Professional::factory()->create([
            'professional_category_id' => $category->id,
            'custom_fields' => ['dob' => '2024-10-05'],
        ]);

        Livewire::test(ProfessionalEdit::class, ['id' => $professional->id])
            ->assertSet('custom_fields.dob.calendar', 'ad')
            ->assertSet('custom_fields.dob.date', '2024-10-05')
            ->assertSet('custom_fields.dob.bs', ['y' => '', 'm' => '', 'd' => '']);
    }

    public function test_edit_mount_ad_stored_date_stays_ad_even_when_tenant_default_is_bs(): void
    {
        $this->actingAsAdminWithPermissions(['professionals.view', 'professionals.manage']);

        // Set tenant default calendar to BS
        \App\Support\Forms\DateFieldCalendarConfig::save('bs', 'toggle');

        $category = ProfessionalCategory::factory()->create();

        ProfessionalFieldDefinition::factory()->create([
            'professional_category_id' => $category->id,
            'key'               => 'dob',
            'label_en'          => 'Date of Birth',
            'type'              => 'date',
            'allowed_calendars' => ['ad', 'bs'],
            'required'          => false,
        ]);

        // Stored with AD-only value (no __bs sibling)
        $professional = Professional::factory()->create([
            'professional_category_id' => $category->id,
            'custom_fields' => ['dob' => '2024-10-05'],
        ]);

        // Even though tenant default is BS, the edit buffer must reflect the stored AD calendar
        Livewire::test(ProfessionalEdit::class, ['id' => $professional->id])
            ->assertSet('custom_fields.dob.calendar', 'ad')
            ->assertSet('custom_fields.dob.date', '2024-10-05');
    }

    public function test_bs_date_round_trip_save_after_mount(): void
    {
        $this->actingAsAdminWithPermissions(['professionals.view', 'professionals.manage']);

        $category = ProfessionalCategory::factory()->create();

        ProfessionalFieldDefinition::factory()->create([
            'professional_category_id' => $category->id,
            'key'               => 'dob',
            'label_en'          => 'Date of Birth',
            'type'              => 'date',
            'allowed_calendars' => ['ad', 'bs'],
            'required'          => false,
        ]);

        $cal = app(NepaliCalendar::class);
        $adDate = $cal->toAd(2081, 3, 10)->format('Y-m-d');

        $professional = Professional::factory()->create([
            'professional_category_id' => $category->id,
            'custom_fields' => [
                'dob'      => $adDate,
                'dob__bs'  => ['y' => 2081, 'm' => 3, 'd' => 10],
            ],
        ]);

        // Load and re-save: the buffer should re-canonicalize to the same values
        Livewire::test(ProfessionalEdit::class, ['id' => $professional->id])
            ->call('save')
            ->assertHasNoErrors();

        $cf = $professional->fresh()->custom_fields;
        $this->assertSame($adDate, $cf['dob']);
        $this->assertSame(['y' => 2081, 'm' => 3, 'd' => 10], $cf['dob__bs']);
    }

    // ─── Helper ───────────────────────────────────────────────────────────────

    /**
     * @param  list<string>  $permissions
     */
    private function actingAsAdminWithPermissions(array $permissions): AdminUser
    {
        $admin = AdminUser::factory()->create();

        foreach ($permissions as $permissionName) {
            $permission = Permission::query()->firstOrCreate(
                ['name' => $permissionName],
                [
                    'display_name' => ucfirst(str_replace(['.', '_'], ' ', $permissionName)),
                    'group'        => 'professionals',
                ],
            );

            $admin->permissions()->syncWithoutDetaching([$permission->id]);
        }

        session()->start();
        $this->actingAs($admin, 'admin');

        return $admin;
    }
}
