<?php

namespace Tests\Feature\Admin\Membership;

use App\Livewire\Admin\Membership\MemberCreate;
use App\Models\AdminUser;
use App\Models\AppSetting;
use App\Models\DocumentType;
use App\Models\Member;
use App\Models\MembershipRequest;
use App\Models\MembershipType;
use App\Models\Permission;
use App\Models\RegistrationField;
use App\Models\User;
use App\Services\Membership\AdminOnboardService;
use App\Support\Calendar\NepaliCalendar;
use App\Support\Calendar\RenewalAnchor;
use App\Support\Settings\Settings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class MemberCreateTest extends TestCase
{
    use RefreshDatabase;

    /**
     * A valid AD-mode composite-date value for the given 'Y-m-d' string —
     * the exact shape the <x-forms.composite-date> Livewire widget entangles.
     *
     * @return array{calendar: string, date: string, bs: array{y: string, m: string, d: string}}
     */
    private function adTermStart(string $date): array
    {
        return [
            'calendar' => 'ad',
            'date' => $date,
            'bs' => ['y' => '', 'm' => '', 'd' => ''],
        ];
    }

    /** An admin authorised to create members (the `membership.members.manage` permission). */
    private function adminWhoCanManageMembers(): AdminUser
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

    /**
     * Mirror rolpali-sewa's exact production address configuration: the master
     * toggle is ON, but BOTH address kinds are restricted to a single membership
     * type's allowlist. Every OTHER membership type therefore maps to no kind at
     * all — the precise shape that triggered the 500.
     */
    private function restrictAddressCaptureToType(int $membershipTypeId): void
    {
        AppSetting::updateValue('membership.address.enabled', ['value_bool' => true]);
        AppSetting::updateValue('membership.address.permanent.enabled', ['value_bool' => true]);
        AppSetting::updateValue('membership.address.temporary.enabled', ['value_bool' => true]);
        AppSetting::updateValue('membership.address.permanent.membership_type_ids', ['value_json' => [$membershipTypeId]]);
        AppSetting::updateValue('membership.address.temporary.membership_type_ids', ['value_json' => [$membershipTypeId]]);
        Settings::flushCache();
    }

    public function test_admin_can_create_member_with_documents(): void
    {
        Storage::fake('private');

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

        $documentType = DocumentType::factory()->create([
            'allowed_mime' => ['application/pdf'],
        ]);

        $membershipType = MembershipType::factory()->create([
            'code_numeric' => '11',
            'name_en' => 'Regular',
        ]);

        // Create dynamic registration fields (auto-syncs requirements via model boot)
        $panEnField = RegistrationField::create([
            'code' => 'pan_number_en',
            'field_type' => 'text',
            'label_en' => 'PAN Number (English)',
            'label_ne' => 'प्यान नम्बर (अंग्रेजी)',
            'order_index' => 1,
            'is_active' => true,
        ]);

        $panNeField = RegistrationField::create([
            'code' => 'pan_number_ne',
            'field_type' => 'text',
            'label_en' => 'PAN Number (Nepali)',
            'label_ne' => 'प्यान नम्बर (नेपाली)',
            'order_index' => 2,
            'is_active' => true,
        ]);

        DocumentType::query()->each(fn ($d) => $d->update([
            'for_membership_type_ids' => array_unique([...($d->for_membership_type_ids ?? []), $membershipType->id]),
        ]));
        RegistrationField::query()->each(fn ($f) => $f->update([
            'for_membership_type_ids' => array_unique([...($f->for_membership_type_ids ?? []), $membershipType->id]),
        ]));

        $file = UploadedFile::fake()->create('citizen.pdf', 200, 'application/pdf');

        Livewire::test(MemberCreate::class)
            ->set('membershipTypeId', $membershipType->id)
            ->set('name', 'Test Member')
            ->set('email', 'new-member@example.com')
            ->set('phone', '+977-1-5555555')
            ->set('termStart', $this->adTermStart('2026-01-10'))
            ->set('fieldValues.pan_number_en', 'PAN-ADMIN-001')
            ->set('fieldValues.pan_number_ne', 'प्यान-००१')
            ->set('password', 'SecurePass1!')
            ->set('password_confirmation', 'SecurePass1!')
            ->set('documents.'.$documentType->id, $file)
            ->call('save')
            ->assertRedirect();

        $member = Member::query()
            ->with(['user', 'latestMembershipRequest'])
            ->whereHas('user', fn ($query) => $query->where('email', 'new-member@example.com'))
            ->firstOrFail();

        $this->assertSame('admin_manual', $member->account_source);
        $this->assertSame('PAN-ADMIN-001', $member->user->pan_number_en);
        $this->assertSame('प्यान-००१', $member->user->pan_number_ne);
        $this->assertSame($admin->id, $member->created_by_admin_id);
        $this->assertTrue($member->is_active);
        $this->assertTrue(
            Hash::check('SecurePass1!', $member->user->password),
            'The stored password hash should match the admin-provided password.'
        );

        /** @var MembershipRequest $request */
        $request = $member->latestMembershipRequest;
        $this->assertNotNull($request);
        $this->assertSame('admin_manual', $request->submitted_via);
        $this->assertSame('PAN-ADMIN-001', $request->pan_number_en);
        $this->assertSame('प्यान-००१', $request->pan_number_ne);
        $this->assertSame($admin->id, $request->created_by_admin_id);
        $this->assertNotNull($request->auto_verified_at);

        // Verify dynamic field values are stored
        $this->assertSame('PAN-ADMIN-001', $request->custom_field_values['pan_number_en'] ?? null);
        $this->assertSame('प्यान-००१', $request->custom_field_values['pan_number_ne'] ?? null);

        Storage::disk('private')->assertExists('membership_requests/'.$request->id);

        // term_start is what the admin picked via the composite widget;
        // term_end/grace_expires_at are DERIVED (no admin term_end input
        // exists anymore) — default 'rolling' anchor policy + the type's
        // period_months (12, DB default), same math the public applicant
        // path uses.
        $membership = $member->memberships()->latest('term_start')->firstOrFail();
        $this->assertSame('2026-01-10', $membership->term_start->toDateString());
        $this->assertSame('2027-01-09', $membership->term_end->toDateString());
        $this->assertNotNull($membership->grace_expires_at, 'AdminOnboardService must now populate grace_expires_at like the public path.');
    }

    public function test_save_redirects_to_the_new_member_detail_page(): void
    {
        Storage::fake('private');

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

        $membershipType = MembershipType::factory()->create([
            'code_numeric' => '13',
            'name_en' => 'Redirect Type',
        ]);

        Livewire::test(MemberCreate::class)
            ->set('membershipTypeId', $membershipType->id)
            ->set('name', 'Redirect Member')
            ->set('email', 'redirect-member@example.com')
            ->set('phone', '+977-1-5555558')
            ->set('termStart', $this->adTermStart('2026-02-01'))
            ->set('password', 'SecurePass1!')
            ->set('password_confirmation', 'SecurePass1!')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('admin.members.show', Member::query()
                ->whereHas('user', fn ($q) => $q->where('email', 'redirect-member@example.com'))
                ->firstOrFail()));
    }

    public function test_password_is_required(): void
    {
        Storage::fake('private');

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

        $membershipType = MembershipType::factory()->create([
            'code_numeric' => '11',
            'name_en' => 'Regular',
        ]);

        Livewire::test(MemberCreate::class)
            ->set('membershipTypeId', $membershipType->id)
            ->set('name', 'Password Missing')
            ->set('email', 'missing-pass@example.com')
            ->set('phone', '+977-1-5555556')
            ->call('save')
            ->assertHasErrors(['password' => 'required']);
    }

    public function test_term_start_is_required_when_the_composite_widget_is_left_empty(): void
    {
        Storage::fake('private');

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

        $membershipType = MembershipType::factory()->create([
            'code_numeric' => '14',
            'name_en' => 'No Term Start',
        ]);

        // Never touch termStart — mount() only seeds the calendar, the date
        // stays blank, so the DateFieldSubmissionHandler required-check must
        // reject the submission.
        Livewire::test(MemberCreate::class)
            ->set('membershipTypeId', $membershipType->id)
            ->set('name', 'No Term Start')
            ->set('email', 'no-term-start@example.com')
            ->set('phone', '+977-1-5555559')
            ->set('password', 'SecurePass1!')
            ->set('password_confirmation', 'SecurePass1!')
            ->call('save')
            ->assertHasErrors(['termStart']);

        $this->assertDatabaseMissing('users', ['email' => 'no-term-start@example.com']);
    }

    public function test_term_start_accepts_bs_calendar_input_and_derives_ad_canonical_term_dates(): void
    {
        Storage::fake('private');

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

        // period_months=12 (DB default) + default 'rolling' anchor policy, so
        // term_end = term_start + 12 months - 1 day, exactly like
        // MembershipOnboardingService/AdminOnboardService compute it.
        $membershipType = MembershipType::factory()->create([
            'code_numeric' => '15',
            'name_en' => 'BS Input',
        ]);

        $cal = app(NepaliCalendar::class);
        $expectedAdStart = $cal->toAd(2082, 1, 1)->format('Y-m-d');

        Livewire::test(MemberCreate::class)
            ->set('membershipTypeId', $membershipType->id)
            ->set('name', 'BS Member')
            ->set('email', 'bs-member@example.com')
            ->set('phone', '+977-1-5555560')
            ->set('termStart', [
                'calendar' => 'bs',
                'date' => '',
                'bs' => ['y' => 2082, 'm' => 1, 'd' => 1],
            ])
            ->set('password', 'SecurePass1!')
            ->set('password_confirmation', 'SecurePass1!')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect();

        $member = Member::query()
            ->whereHas('user', fn ($q) => $q->where('email', 'bs-member@example.com'))
            ->firstOrFail();

        $membership = $member->memberships()->latest('term_start')->firstOrFail();

        $expectedTermEnd = Carbon::parse($expectedAdStart)->addMonths(12)->subDay()->toDateString();

        $this->assertSame($expectedAdStart, $membership->term_start->toDateString());
        $this->assertSame($expectedTermEnd, $membership->term_end->toDateString());
        $this->assertNotNull($membership->grace_expires_at);
    }

    public function test_term_end_is_not_an_accepted_input_on_the_admin_create_form(): void
    {
        // Requirement (b) from the admin-term-bs-date task: the admin no
        // longer types a raw term_end/expiry anywhere on this form. Assert
        // there is no such public property left to bind a wire:model to.
        $this->assertFalse(
            property_exists(MemberCreate::class, 'termEnd'),
            'MemberCreate must not expose a termEnd property — term_end is derived, not admin input.'
        );
    }

    public function test_term_end_ignores_stale_anchor_setting_change_consistently_with_public_path(): void
    {
        // Sanity check that AdminOnboardService reads the SAME live anchor
        // setting as the public path (RenewalAnchor::fromSettings()), not a
        // stale/duplicated copy — configuring a fixed anchor changes both.
        RenewalAnchor::save(RenewalAnchor::POLICY_AD_NEW_YEAR, null, null);

        Storage::fake('private');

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

        $membershipType = MembershipType::factory()->create([
            'code_numeric' => '16',
            'name_en' => 'Anchor Type',
        ]);

        Livewire::test(MemberCreate::class)
            ->set('membershipTypeId', $membershipType->id)
            ->set('name', 'Anchor Member')
            ->set('email', 'anchor-member@example.com')
            ->set('phone', '+977-1-5555561')
            ->set('termStart', $this->adTermStart('2026-03-05'))
            ->set('password', 'SecurePass1!')
            ->set('password_confirmation', 'SecurePass1!')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect();

        $member = Member::query()
            ->whereHas('user', fn ($q) => $q->where('email', 'anchor-member@example.com'))
            ->firstOrFail();

        $membership = $member->memberships()->latest('term_start')->firstOrFail();

        // Fixed AD_NEW_YEAR anchor, 12-month period → next Jan 1 strictly after
        // term_start (2026-03-05) is 2027-01-01, matching RenewalAnchorTest's
        // documented expectation for this exact policy/date pair.
        $this->assertSame('2027-01-01', $membership->term_end->toDateString());
    }

    /**
     * REGRESSION (prod 500 at rolpali-sewa): the address feature's master toggle
     * is ON, but both kinds are restricted to one membership type. Creating a
     * member under any OTHER type makes kindsFor() → [], so addressRules() → [],
     * and the old validateAddresses() passed that empty array to Livewire's
     * validate() — which reads "no rules" as "use the component's global
     * rules()/$rules", a method MemberCreate does not define, and threw
     * MissingRulesException → HTTP 500 on save. The trait must instead no-op when
     * no kinds are collected, exactly like saveAddresses()/assertAddressIntegrity()
     * already do.
     */
    public function test_creating_a_member_whose_type_collects_no_address_kind_saves_without_a_missing_rules_500(): void
    {
        Storage::fake('private');

        $this->adminWhoCanManageMembers();

        $typeWithAddress = MembershipType::factory()->create(['name_en' => 'Type With Address']);
        $typeWithoutAddress = MembershipType::factory()->create(['name_en' => 'Type Without Address']);

        $this->restrictAddressCaptureToType($typeWithAddress->id);

        Livewire::test(MemberCreate::class)
            ->set('membershipTypeId', $typeWithoutAddress->id)
            ->set('name', 'No Address Member')
            ->set('email', 'no-address-member@example.com')
            ->set('phone', '+977-1-5555570')
            ->set('termStart', $this->adTermStart('2026-04-01'))
            ->set('password', 'SecurePass1!')
            ->set('password_confirmation', 'SecurePass1!')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect();

        // The save completed — a real User + Member row exists, i.e. no 500.
        $this->assertDatabaseHas('users', ['email' => 'no-address-member@example.com']);

        $member = Member::query()
            ->whereHas('user', fn ($q) => $q->where('email', 'no-address-member@example.com'))
            ->firstOrFail();

        $this->assertTrue($member->is_active);
    }

    /**
     * Guard-does-not-over-suppress: for a type that IS in the allowlist the
     * permanent kind is collected AND required, so a blank permanent address must
     * still block the save. This proves the empty-kinds early return did not
     * disable address validation on the path where it genuinely applies.
     */
    public function test_a_type_in_the_allowlist_still_enforces_its_required_address(): void
    {
        Storage::fake('private');

        $this->adminWhoCanManageMembers();

        $typeWithAddress = MembershipType::factory()->create(['name_en' => 'Type With Address']);

        $this->restrictAddressCaptureToType($typeWithAddress->id);

        // Selecting the type seeds the permanent kind (default country NP) but no
        // province/district — the required NP hierarchy is left blank.
        Livewire::test(MemberCreate::class)
            ->set('membershipTypeId', $typeWithAddress->id)
            ->set('name', 'Needs Address Member')
            ->set('email', 'needs-address-member@example.com')
            ->set('phone', '+977-1-5555571')
            ->set('termStart', $this->adTermStart('2026-04-02'))
            ->set('password', 'SecurePass1!')
            ->set('password_confirmation', 'SecurePass1!')
            ->call('save')
            ->assertHasErrors('addresses.permanent.province_id');

        $this->assertDatabaseMissing('users', ['email' => 'needs-address-member@example.com']);
    }

    /**
     * Email is OPTIONAL on admin member-create. Submitting a blank email must NOT
     * raise a validation error, and the created user's email must be stored as a
     * real NULL — never '' — so the nullable+unique users.email index treats it as
     * distinct from every other email-less member. Phone stays the login key.
     */
    public function test_email_is_optional_when_creating_a_member(): void
    {
        Storage::fake('private');

        $this->adminWhoCanManageMembers();

        $membershipType = MembershipType::factory()->create([
            'code_numeric' => '20',
            'name_en' => 'Email Optional',
        ]);

        Livewire::test(MemberCreate::class)
            ->set('membershipTypeId', $membershipType->id)
            ->set('name', 'No Email Member')
            ->set('email', '') // left blank — email is optional
            ->set('phone', '+977-1-5555580')
            ->set('termStart', $this->adTermStart('2026-05-01'))
            ->set('password', 'SecurePass1!')
            ->set('password_confirmation', 'SecurePass1!')
            ->call('save')
            ->assertHasNoErrors('email')
            ->assertRedirect();

        // Stored as NULL, not '' — the crux of the empty-string/unique trap.
        $this->assertDatabaseHas('users', ['name' => 'No Email Member', 'email' => null]);
        $this->assertDatabaseMissing('users', ['name' => 'No Email Member', 'email' => '']);

        // membership_requests.email is NOT NULL → the audit snapshot coerces the
        // null email to '' there (no unique index on that column, so '' is safe).
        $this->assertDatabaseHas('membership_requests', ['name' => 'No Email Member', 'email' => '']);
    }

    /**
     * REGRESSION — the empty-string/unique trap. Two members BOTH created with a
     * blank email must both succeed with NO unique collision. MySQL treats
     * multiple '' as EQUAL in a unique index (so the 2nd would collide if we
     * stored '') but multiple NULL as DISTINCT (so storing NULL never collides).
     * This is the negative control for the save() normalize line + the
     * make-users-email-nullable migration: revert either and the second create
     * collides on the unique index and this test fails.
     */
    public function test_two_members_can_be_created_with_blank_email_without_a_unique_collision(): void
    {
        Storage::fake('private');

        $this->adminWhoCanManageMembers();

        $membershipType = MembershipType::factory()->create([
            'code_numeric' => '21',
            'name_en' => 'Blank Email',
        ]);

        Livewire::test(MemberCreate::class)
            ->set('membershipTypeId', $membershipType->id)
            ->set('name', 'First Blank Email')
            ->set('email', '')
            ->set('phone', '+977-1-5555581')
            ->set('termStart', $this->adTermStart('2026-05-02'))
            ->set('password', 'SecurePass1!')
            ->set('password_confirmation', 'SecurePass1!')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect();

        Livewire::test(MemberCreate::class)
            ->set('membershipTypeId', $membershipType->id)
            ->set('name', 'Second Blank Email')
            ->set('email', '')
            ->set('phone', '+977-1-5555582')
            ->set('termStart', $this->adTermStart('2026-05-03'))
            ->set('password', 'SecurePass1!')
            ->set('password_confirmation', 'SecurePass1!')
            ->call('save')
            ->assertHasNoErrors() // no "email already exists" false-positive, no unique DB error
            ->assertRedirect();

        // Both stored as distinct NULLs — two email-less members coexist.
        $this->assertSame(2, User::query()->whereNull('email')->count());
        $this->assertDatabaseHas('users', ['name' => 'First Blank Email', 'email' => null]);
        $this->assertDatabaseHas('users', ['name' => 'Second Blank Email', 'email' => null]);
    }

    /**
     * The uniqueness of NON-NULL emails must survive making the column nullable:
     * the migration uses native `->change()`, which MODIFYs only the column and
     * leaves the users_email_unique index intact. Two members with the SAME real
     * email must therefore still be rejected — proving the index was not dropped.
     */
    public function test_duplicate_real_email_is_still_rejected_after_the_column_became_nullable(): void
    {
        Storage::fake('private');

        $this->adminWhoCanManageMembers();

        $membershipType = MembershipType::factory()->create([
            'code_numeric' => '22',
            'name_en' => 'Dup Email',
        ]);

        Livewire::test(MemberCreate::class)
            ->set('membershipTypeId', $membershipType->id)
            ->set('name', 'Original Email Member')
            ->set('email', 'shared@example.com')
            ->set('phone', '+977-1-5555583')
            ->set('termStart', $this->adTermStart('2026-05-04'))
            ->set('password', 'SecurePass1!')
            ->set('password_confirmation', 'SecurePass1!')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect();

        Livewire::test(MemberCreate::class)
            ->set('membershipTypeId', $membershipType->id)
            ->set('name', 'Duplicate Email Member')
            ->set('email', 'shared@example.com')
            ->set('phone', '+977-1-5555584')
            ->set('termStart', $this->adTermStart('2026-05-05'))
            ->set('password', 'SecurePass1!')
            ->set('password_confirmation', 'SecurePass1!')
            ->call('save')
            ->assertHasErrors('email');

        $this->assertSame(1, User::query()->where('email', 'shared@example.com')->count());
    }

    /**
     * Critical #2 regression: normalization must live in the SHARED onboard()
     * chokepoint, not only in MemberCreate::save(). The OTHER caller —
     * MemberImportService (bulk import) — hands onboard() a '' (never null) for a
     * blank email cell. onboard() must collapse that to NULL so two blank-email
     * rows both store NULL and never collide on users_email_unique. Called
     * directly here (bypassing the Livewire form) to prove the service is
     * self-safe regardless of caller. Reverting the onboard() normalize line
     * makes the second call throw UniqueConstraintViolationException.
     */
    public function test_onboard_normalizes_blank_email_to_null_at_the_shared_service_chokepoint(): void
    {
        Storage::fake('private');

        $admin = $this->adminWhoCanManageMembers();

        $membershipType = MembershipType::factory()->create([
            'code_numeric' => '30',
            'name_en' => 'Import Blank Email',
        ]);

        $service = app(AdminOnboardService::class);

        // Mirrors MemberImportService::normaliseRow output for a blank cell ('').
        $memberOne = $service->onboard(
            ['name' => 'Import One', 'email' => '', 'phone' => '9811111101'],
            $membershipType->id,
            'pending',
            '2026-06-01',
            [],
            $admin,
        );

        // Whitespace-only cell → also null.
        $memberTwo = $service->onboard(
            ['name' => 'Import Two', 'email' => '   ', 'phone' => '9811111102'],
            $membershipType->id,
            'pending',
            '2026-06-02',
            [],
            $admin,
        );

        $this->assertNull($memberOne->user->email, 'Blank import email must be stored as NULL, not "".');
        $this->assertNull($memberTwo->user->email, 'Whitespace import email must be stored as NULL, not "".');
        $this->assertSame(2, User::query()->whereNull('email')->count());

        // membership_requests.email is NOT NULL (non-unique) → coerced to '' there.
        $this->assertDatabaseHas('membership_requests', ['name' => 'Import One', 'email' => '']);
        $this->assertDatabaseHas('membership_requests', ['name' => 'Import Two', 'email' => '']);
    }
}
