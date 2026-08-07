<?php

namespace Tests\Feature\Admin\Membership;

use App\Livewire\Admin\Membership\MemberCreate;
use App\Models\AdminUser;
use App\Models\Member;
use App\Models\MembershipRequest;
use App\Models\MembershipRequestFieldValue;
use App\Models\MembershipType;
use App\Models\Permission;
use App\Models\RegistrationField;
use App\Support\Calendar\NepaliCalendar;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Feature-parity coverage for the admin "Add Member" form's dynamic
 * registration-field date support (e.g. a tenant-configured `date_of_birth`
 * field). Before this fix, dynamic 'date' fields rendered a plain AD-only
 * <input type="date"> and were passed straight into
 * RegistrationFieldService::validateFieldValues() with no BS/AD structural
 * processing at all — unlike the fixed `termStart` field and unlike the
 * public RegistrationWizard's equivalent dynamic-date-field handling
 * (RegistrationCalendarTest is the parity reference this file mirrors).
 */
class MemberCreateCalendarTest extends TestCase
{
    use RefreshDatabase;

    private MembershipType $membershipType;

    private RegistrationField $dateField;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('private');

        $this->membershipType = MembershipType::factory()->create([
            'code_numeric' => '51',
            'name_en' => 'Calendar Admin Type',
            'is_active' => true,
        ]);

        // A dynamic date field that allows both AD and BS, exactly the shape
        // a tenant like Rolpali Sewa Samaj configures for date_of_birth via
        // the superadmin MemberTypesTab.
        $this->dateField = RegistrationField::create([
            'code' => 'date_of_birth',
            'field_type' => RegistrationField::TYPE_DATE,
            'label_en' => 'Date of Birth',
            'label_ne' => 'जन्म मिति',
            'options' => ['allowed_calendars' => ['ad', 'bs']],
            'order_index' => 1,
            'is_active' => true,
        ]);

        $this->dateField->update([
            'for_membership_type_ids' => [$this->membershipType->id],
        ]);
    }

    private function actingAsAdminWithPermission(): AdminUser
    {
        $admin = AdminUser::factory()->create();

        $permission = Permission::query()->firstOrCreate(
            ['name' => 'membership.members.manage'],
            [
                'display_name' => 'Membership manage',
                'group' => 'membership',
            ],
        );
        $admin->permissions()->syncWithoutDetaching([$permission->id]);

        session()->start();
        $this->actingAs($admin, 'admin');

        return $admin;
    }

    private function adTermStart(string $date): array
    {
        return [
            'calendar' => 'ad',
            'date' => $date,
            'bs' => ['y' => '', 'm' => '', 'd' => ''],
        ];
    }

    public function test_admin_can_create_member_with_bs_dynamic_date_field(): void
    {
        $this->actingAsAdminWithPermission();

        $cal = app(NepaliCalendar::class);
        $expectedAd = $cal->toAd(2050, 1, 15)->format('Y-m-d');

        Livewire::test(MemberCreate::class)
            ->set('membershipTypeId', $this->membershipType->id)
            ->set('name', 'BS DOB Member')
            ->set('email', 'bs-dob-member@example.com')
            ->set('phone', '+977-1-5550101')
            ->set('termStart', $this->adTermStart('2026-01-10'))
            ->set('fieldValues.date_of_birth', [
                'calendar' => 'bs',
                'date' => '',
                'bs' => ['y' => 2050, 'm' => 1, 'd' => 15],
            ])
            ->set('password', 'SecurePass1!')
            ->set('password_confirmation', 'SecurePass1!')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect();

        $member = Member::query()
            ->with('latestMembershipRequest')
            ->whereHas('user', fn ($q) => $q->where('email', 'bs-dob-member@example.com'))
            ->firstOrFail();

        /** @var MembershipRequest $request */
        $request = $member->latestMembershipRequest;
        $this->assertNotNull($request);

        // JSON map: AD canonical + __bs sibling (key order is NOT asserted —
        // MySQL JSON columns canonicalize key order on round-trip).
        $json = $request->custom_field_values;
        $this->assertSame($expectedAd, $json['date_of_birth'] ?? null, 'AD scalar must be stored in the JSON map');
        $this->assertIsArray($json['date_of_birth__bs'] ?? null);
        $this->assertEqualsCanonicalizing(
            ['y' => 2050, 'm' => 1, 'd' => 15],
            $json['date_of_birth__bs'],
            '__bs sibling must be stored in the JSON map'
        );

        // Normalized row: AD scalar only, no separate __bs row.
        $row = MembershipRequestFieldValue::query()
            ->where('membership_request_id', $request->id)
            ->where('registration_field_id', $this->dateField->id)
            ->firstOrFail();
        $this->assertSame($expectedAd, $row->value);

        $this->assertSame(
            1,
            MembershipRequestFieldValue::query()->where('membership_request_id', $request->id)->count(),
            'Exactly one normalized row must be written (no __bs row)'
        );
    }

    /**
     * Owner-reported regression: on the admin Add-Member form the composite
     * date widget (in side_by_side render mode) let the admin populate the BS
     * sub-group while the value's `calendar` flag still read the tenant default
     * ('ad'). The server then canonicalised the EMPTY ad side and a visibly
     * filled Date of Birth came back as "… is required". The submission below
     * is exactly that payload — a filled BS triplet under an 'ad' flag — and it
     * must now succeed, storing the correct AD canonical + __bs sibling.
     */
    public function test_admin_can_create_member_when_bs_date_filled_but_flag_still_ad(): void
    {
        $this->actingAsAdminWithPermission();

        $cal = app(NepaliCalendar::class);
        $expectedAd = $cal->toAd(2050, 1, 15)->format('Y-m-d');

        Livewire::test(MemberCreate::class)
            ->set('membershipTypeId', $this->membershipType->id)
            ->set('name', 'Flag Mismatch Member')
            ->set('email', 'flag-mismatch-member@example.com')
            ->set('phone', '+977-1-5550106')
            ->set('termStart', $this->adTermStart('2026-01-10'))
            ->set('fieldValues.date_of_birth', [
                'calendar' => 'ad',
                'date' => '',
                'bs' => ['y' => 2050, 'm' => 1, 'd' => 15],
            ])
            ->set('password', 'SecurePass1!')
            ->set('password_confirmation', 'SecurePass1!')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect();

        $member = Member::query()
            ->with('latestMembershipRequest')
            ->whereHas('user', fn ($q) => $q->where('email', 'flag-mismatch-member@example.com'))
            ->firstOrFail();

        $json = $member->latestMembershipRequest->custom_field_values;
        $this->assertSame($expectedAd, $json['date_of_birth'] ?? null, 'Filled BS date must be honoured despite the ad flag');
        $this->assertEqualsCanonicalizing(
            ['y' => 2050, 'm' => 1, 'd' => 15],
            $json['date_of_birth__bs'] ?? null,
            '__bs sibling must be stored'
        );
    }

    public function test_admin_can_create_member_with_ad_dynamic_date_field(): void
    {
        $this->actingAsAdminWithPermission();

        Livewire::test(MemberCreate::class)
            ->set('membershipTypeId', $this->membershipType->id)
            ->set('name', 'AD DOB Member')
            ->set('email', 'ad-dob-member@example.com')
            ->set('phone', '+977-1-5550102')
            ->set('termStart', $this->adTermStart('2026-01-10'))
            ->set('fieldValues.date_of_birth', [
                'calendar' => 'ad',
                'date' => '1998-06-15',
                'bs' => ['y' => '', 'm' => '', 'd' => ''],
            ])
            ->set('password', 'SecurePass1!')
            ->set('password_confirmation', 'SecurePass1!')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect();

        $member = Member::query()
            ->with('latestMembershipRequest')
            ->whereHas('user', fn ($q) => $q->where('email', 'ad-dob-member@example.com'))
            ->firstOrFail();

        $request = $member->latestMembershipRequest;
        $json = $request->custom_field_values;

        $this->assertSame('1998-06-15', $json['date_of_birth'] ?? null);
        $this->assertArrayNotHasKey('date_of_birth__bs', $json, 'No __bs sibling for AD input');

        $row = MembershipRequestFieldValue::query()
            ->where('membership_request_id', $request->id)
            ->where('registration_field_id', $this->dateField->id)
            ->firstOrFail();
        $this->assertSame('1998-06-15', $row->value);
    }

    public function test_invalid_bs_dynamic_date_field_is_rejected_with_a_visible_error(): void
    {
        $this->actingAsAdminWithPermission();

        // BS month 13 does not exist — NepaliCalendar::isValid() must reject it.
        Livewire::test(MemberCreate::class)
            ->set('membershipTypeId', $this->membershipType->id)
            ->set('name', 'Invalid DOB Member')
            ->set('email', 'invalid-dob-member@example.com')
            ->set('phone', '+977-1-5550103')
            ->set('termStart', $this->adTermStart('2026-01-10'))
            ->set('fieldValues.date_of_birth', [
                'calendar' => 'bs',
                'date' => '',
                'bs' => ['y' => 2050, 'm' => 13, 'd' => 1],
            ])
            ->set('password', 'SecurePass1!')
            ->set('password_confirmation', 'SecurePass1!')
            ->call('save')
            // Remapped from the trait's "custom_fields.date_of_birth" onto
            // "fields.date_of_birth" — the namespace RegistrationFieldService::
            // validateFieldValues() already uses and that member-create.blade.php
            // already renders via @error('fields.'.$fieldCode), so this is the
            // SAME error slot every other registration-field error uses.
            ->assertHasErrors(['fields.date_of_birth']);

        $this->assertDatabaseMissing('users', ['email' => 'invalid-dob-member@example.com']);
    }

    public function test_dynamic_date_field_rejects_a_calendar_not_in_its_allowed_list(): void
    {
        $this->actingAsAdminWithPermission();

        $this->dateField->update(['options' => ['allowed_calendars' => ['ad']]]);

        Livewire::test(MemberCreate::class)
            ->set('membershipTypeId', $this->membershipType->id)
            ->set('name', 'Disallowed Calendar Member')
            ->set('email', 'disallowed-calendar-member@example.com')
            ->set('phone', '+977-1-5550104')
            ->set('termStart', $this->adTermStart('2026-01-10'))
            ->set('fieldValues.date_of_birth', [
                'calendar' => 'bs',
                'date' => '',
                'bs' => ['y' => 2050, 'm' => 1, 'd' => 1],
            ])
            ->set('password', 'SecurePass1!')
            ->set('password_confirmation', 'SecurePass1!')
            ->call('save')
            ->assertHasErrors(['fields.date_of_birth']);

        $this->assertDatabaseMissing('users', ['email' => 'disallowed-calendar-member@example.com']);
    }

    public function test_required_dynamic_date_field_left_empty_is_rejected(): void
    {
        $this->actingAsAdminWithPermission();

        // Every active registration field is "required" in the binary model
        // (RegistrationFieldService::activeFieldsForMembershipType() always
        // reports requirement === 'required'), so an empty structured value
        // must be rejected by processCustomFieldDates()'s required check.
        Livewire::test(MemberCreate::class)
            ->set('membershipTypeId', $this->membershipType->id)
            ->set('name', 'Empty DOB Member')
            ->set('email', 'empty-dob-member@example.com')
            ->set('phone', '+977-1-5550105')
            ->set('termStart', $this->adTermStart('2026-01-10'))
            ->set('fieldValues.date_of_birth', [
                'calendar' => 'ad',
                'date' => '',
                'bs' => ['y' => '', 'm' => '', 'd' => ''],
            ])
            ->set('password', 'SecurePass1!')
            ->set('password_confirmation', 'SecurePass1!')
            ->call('save')
            ->assertHasErrors(['fields.date_of_birth']);

        $this->assertDatabaseMissing('users', ['email' => 'empty-dob-member@example.com']);
    }
}
