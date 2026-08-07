<?php

namespace Tests\Feature\Admin\Membership;

use App\Livewire\Admin\Membership\MemberForm;
use App\Models\AdminUser;
use App\Models\District;
use App\Models\DocumentType;
use App\Models\LocalLevel;
use App\Models\Member;
use App\Models\Membership;
use App\Models\MembershipRequest;
use App\Models\MembershipType;
use App\Models\Permission;
use App\Models\Province;
use App\Models\RegistrationField;
use App\Models\User;
use Livewire\Livewire;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * i18n completeness audit for the admin membership screens (MemberCreate,
 * MemberForm, MemberTable, MemberImport) — the "membership-admin-nepali-labels"
 * task.
 *
 * WHY HTTP AND NOT Livewire::test(): these are all full-page Livewire routes
 * (routes/tenant-web.php); Livewire::test() renders only the component
 * FRAGMENT and never resolves a layout, so it can't prove the page actually
 * renders (see tests/README's "Livewire full-page testing gap" + the existing
 * MemberInvoicesRouteTest for the established pattern this file follows).
 *
 * Locale is driven by the `fewaoms_locale` cookie (SetLocaleFromCookie
 * middleware, appended to the global 'web' group) — NOT a `?lang=` query
 * param, which is an API-only convention. Every test below pairs an `ne`
 * assertion with an `en` regression counterpart so a future change can't
 * silently re-break either direction.
 */
class MemberAdminNepaliLocaleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // These routes run inside routes/tenant-web.php (auth:admin), which
        // sits behind tenant-domain resolution middleware. Tests operate on a
        // single already-selected tenant DB connection (RefreshTwoDatabases),
        // so domain-based tenant identification is irrelevant here — same
        // bypass as the established MemberInvoicesRouteTest pattern.
        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
        ]);
    }

    private function actingAsAdminWithMembershipPermission(): AdminUser
    {
        $admin = AdminUser::factory()->create();

        $permission = Permission::query()->firstOrCreate(
            ['name' => 'membership.members.manage'],
            ['display_name' => 'Membership manage', 'group' => 'membership'],
        );
        $admin->permissions()->syncWithoutDetaching([$permission->id]);

        $this->actingAs($admin, 'admin');

        return $admin;
    }

    /**
     * @return array<string, string>
     */
    private function nepaliLocaleCookie(): array
    {
        return ['fewaoms_locale' => 'ne'];
    }

    /**
     * MemberCreate::render() has no membershipTypeId query param to target —
     * on first render it auto-selects `MembershipType::ordered()->first()`
     * (orderBy order_index, then name_en). A fresh tenant DB always ships a
     * seeded "Default" membership type (order_index 0), so any membership
     * type this test creates would never be picked. Reuse (and relabel) the
     * seeded row instead of fighting the auto-select for a HTTP-only test
     * with no way to `->set('membershipTypeId', ...)` before the first GET.
     */
    private function primaryMembershipType(array $overrides): MembershipType
    {
        $type = MembershipType::query()->orderBy('order_index')->orderBy('name_en')->first()
            ?? MembershipType::factory()->create();

        $type->update($overrides);

        return $type->fresh();
    }

    // ===================================================================
    // MemberCreate — /admin/members/create
    // ===================================================================

    public function test_member_create_page_renders_in_nepali_with_localized_dynamic_field_and_document_labels(): void
    {
        $this->actingAsAdminWithMembershipPermission();

        $membershipType = $this->primaryMembershipType([
            'name_en' => 'Business License',
            'name_ne' => 'व्यवसाय इजाजतपत्र',
        ]);

        $documentType = DocumentType::factory()->create([
            'name_en' => 'Citizenship Certificate',
            'name_ne' => 'नागरिकता प्रमाणपत्र',
            'for_membership_type_ids' => [$membershipType->id],
        ]);

        // The exact bug this task fixes: the dynamic registration-field
        // form used to always render label_en regardless of locale.
        $field = RegistrationField::create([
            'code' => 'shop_name',
            'field_type' => 'text',
            'label_en' => 'Shop Name',
            'label_ne' => 'पसलको नाम',
            'order_index' => 1,
            'is_active' => true,
            'for_membership_type_ids' => [$membershipType->id],
        ]);
        $this->assertNotNull($field->id);

        $response = $this->withCookies($this->nepaliLocaleCookie())
            ->get(route('admin.members.create'));

        $response->assertOk();
        $html = $response->getContent();

        $this->assertStringContainsString('<!DOCTYPE html>', $html);

        // Static admin-form labels (lang/ne/membership.php).
        $response->assertSeeText(__('membership.admin.members.name_label'));
        $response->assertSeeText(__('membership.admin.members.email_label'));
        $response->assertSeeText(__('membership.admin.members.phone_label'));
        $response->assertSeeText(__('membership.admin.members.form.password'));
        $response->assertSeeText(__('membership.admin.members.create_title'));

        // Membership-type dropdown must show the localized name. Checked via
        // assertSeeText/assertDontSeeText (strips tags+attributes) rather than
        // raw string search: Livewire's wire:snapshot hydration payload embeds
        // the FULL component state (including the English fallback columns)
        // as escaped JSON in a tag attribute, which is not visible UI content
        // and must not fail this assertion.
        $response->assertSeeText('व्यवसाय इजाजतपत्र');
        $response->assertDontSeeText('Business License');

        // Document requirement label must be localized.
        $response->assertSeeText('नागरिकता प्रमाणपत्र');
        $response->assertDontSeeText('Citizenship Certificate');

        // The dynamic registration-field label — THE bug this task fixes:
        // the admin create form must render label_ne, not always label_en.
        $response->assertSeeText('पसलको नाम');
        $response->assertDontSeeText('Shop Name');
    }

    public function test_member_create_page_renders_in_english_by_default(): void
    {
        $this->actingAsAdminWithMembershipPermission();

        $membershipType = $this->primaryMembershipType([
            'name_en' => 'Business License',
            'name_ne' => 'व्यवसाय इजाजतपत्र',
        ]);

        $documentType = DocumentType::factory()->create([
            'name_en' => 'Citizenship Certificate',
            'name_ne' => 'नागरिकता प्रमाणपत्र',
            'for_membership_type_ids' => [$membershipType->id],
        ]);

        $field = RegistrationField::create([
            'code' => 'shop_name_en_test',
            'field_type' => 'text',
            'label_en' => 'Shop Name',
            'label_ne' => 'पसलको नाम',
            'order_index' => 1,
            'is_active' => true,
            'for_membership_type_ids' => [$membershipType->id],
        ]);
        $this->assertNotNull($field->id);

        // No locale cookie -> app default (en).
        $response = $this->get(route('admin.members.create'));

        $response->assertOk();

        $response->assertSeeText('Business License');
        $response->assertDontSeeText('व्यवसाय इजाजतपत्र');

        $response->assertSeeText('Citizenship Certificate');
        $response->assertDontSeeText('नागरिकता प्रमाणपत्र');

        $response->assertSeeText('Shop Name');
        $response->assertDontSeeText('पसलको नाम');
    }

    // ===================================================================
    // MemberForm — /admin/members/{member}
    // ===================================================================

    private function memberWithActiveTerm(MembershipType $type): Member
    {
        $user = User::factory()->create();
        $member = Member::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $type->id,
            'account_source' => 'self_service',
        ]);

        Membership::factory()->create([
            'member_id' => $member->id,
            'membership_type_id' => $type->id,
            'status' => 'active',
            'term_start' => now()->subMonths(2),
            'term_end' => now()->addMonths(10),
        ]);

        return $member->fresh();
    }

    public function test_member_form_page_renders_in_nepali(): void
    {
        $this->actingAsAdminWithMembershipPermission();

        $membershipType = MembershipType::factory()->create([
            'code_numeric' => '33',
            'name_en' => 'Lifetime Sponsor',
            'name_ne' => 'आजीवन प्रायोजक',
        ]);

        $member = $this->memberWithActiveTerm($membershipType);

        $response = $this->withCookies($this->nepaliLocaleCookie())
            ->get(route('admin.members.show', $member));

        $response->assertOk();
        $html = $response->getContent();

        $this->assertStringContainsString('<!DOCTYPE html>', $html);

        // Tab labels.
        $this->assertStringContainsString(__('membership.admin.members.tabs.overview'), $html);
        $this->assertStringContainsString(__('membership.admin.members.tabs.edit'), $html);
        $this->assertStringContainsString(__('membership.admin.members.tabs.location'), $html);
        $this->assertStringContainsString(__('membership.admin.members.tabs.terms'), $html);
        $this->assertStringContainsString(__('membership.admin.members.tabs.invoices'), $html);
        $this->assertStringContainsString(__('membership.admin.members.tabs.id_card'), $html);

        // Membership-type name must be localized (was a bare name_en read).
        $this->assertStringContainsString('आजीवन प्रायोजक', $html);
        $this->assertStringNotContainsString('Lifetime Sponsor', $html);

        // Account source label + value.
        $this->assertStringContainsString(__('membership.admin.members.account_source.label'), $html);
        $this->assertStringContainsString(__('membership.admin.members.account_source.self_service'), $html);
    }

    public function test_member_form_page_renders_in_english_by_default(): void
    {
        $this->actingAsAdminWithMembershipPermission();

        $membershipType = MembershipType::factory()->create([
            'code_numeric' => '34',
            'name_en' => 'Lifetime Sponsor',
            'name_ne' => 'आजीवन प्रायोजक',
        ]);

        $member = $this->memberWithActiveTerm($membershipType);

        $response = $this->get(route('admin.members.show', $member));

        $response->assertOk();
        $html = $response->getContent();

        $this->assertStringContainsString('Overview', $html);
        $this->assertStringContainsString('Edit', $html);
        $this->assertStringContainsString('Location &amp; Map', $html);
        $this->assertStringContainsString('Membership History', $html);
        $this->assertStringContainsString('Invoices &amp; Payments', $html);

        $this->assertStringContainsString('Lifetime Sponsor', $html);
        $this->assertStringNotContainsString('आजीवन प्रायोजक', $html);
    }

    // -------------------------------------------------------------
    // Location tab — Province/District/Local-Level dropdown regression.
    //
    // WHY Livewire::test() HERE (not HTTP): MemberForm::activeTab has no
    // #[Url] binding, so a plain HTTP GET can only ever land on the
    // 'overview' tab — there is no query string to reach 'location'.
    // Livewire::test()->call('setTab', 'location') drives the SAME
    // render() code path (this isn't a layout concern, which is the one
    // thing Livewire::test() can't prove — see tests/README-testing.md),
    // so it is the correct tool for exercising this specific dropdown bug.
    // -------------------------------------------------------------

    private function memberWithLocation(MembershipType $type, Province $province, District $district, LocalLevel $localLevel): Member
    {
        $user = User::factory()->create();

        return Member::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $type->id,
            'province_id' => $province->id,
            'district_id' => $district->id,
            'local_level_id' => $localLevel->id,
        ])->fresh();
    }

    /**
     * @return array{0: Province, 1: District, 2: LocalLevel}
     */
    private function locationFixture(): array
    {
        $province = Province::create([
            'name_en' => 'Bagmati Province',
            'name_ne' => 'बागमती प्रदेश',
            'is_active' => true,
        ]);

        $district = District::create([
            'province_id' => $province->id,
            'name_en' => 'Kathmandu District',
            'name_ne' => 'काठमाडौं जिल्ला',
            'code' => 'KTM-TEST',
            'is_active' => true,
        ]);

        $localLevel = LocalLevel::create([
            'district_id' => $district->id,
            'name_en' => 'Kathmandu Metropolitan City',
            'name_ne' => 'काठमाडौं महानगरपालिका',
            'type' => 'metropolitan',
            'ward_count' => 32,
            'is_active' => true,
        ]);

        return [$province, $district, $localLevel];
    }

    public function test_member_form_location_tab_dropdowns_render_localized_option_text_in_nepali(): void
    {
        $this->actingAsAdminWithMembershipPermission();

        $membershipType = MembershipType::factory()->create(['code_numeric' => '35']);
        [$province, $district, $localLevel] = $this->locationFixture();
        $member = $this->memberWithLocation($membershipType, $province, $district, $localLevel);

        app()->setLocale('ne');

        $html = Livewire::test(MemberForm::class, ['member' => $member])
            ->call('setTab', 'location')
            ->html();

        // The exact regression: ->localized('name') returning null because
        // the queries excluded the base `name` JSON column left every
        // <option> with EMPTY text (value present, label blank) — in both
        // locales. Assert the full, non-blank <option> tag, not just that
        // the localized text appears somewhere on the page.
        $this->assertStringContainsString(
            '<option value="'.$province->id.'">बागमती प्रदेश</option>',
            $html,
            'Province <option> must render its localized (ne) name, not an empty label.'
        );
        $this->assertStringContainsString(
            '<option value="'.$district->id.'">काठमाडौं जिल्ला</option>',
            $html,
            'District <option> must render its localized (ne) name, not an empty label.'
        );
        $this->assertStringContainsString(
            '<option value="'.$localLevel->id.'">काठमाडौं महानगरपालिका</option>',
            $html,
            'Local-level <option> must render its localized (ne) name, not an empty label.'
        );

        // Direct guard against the exact blank-option shape the bug produced.
        $this->assertStringNotContainsString('<option value="'.$province->id.'"></option>', $html);
        $this->assertStringNotContainsString('<option value="'.$district->id.'"></option>', $html);
        $this->assertStringNotContainsString('<option value="'.$localLevel->id.'"></option>', $html);
    }

    public function test_member_form_location_tab_dropdowns_render_localized_option_text_in_english(): void
    {
        $this->actingAsAdminWithMembershipPermission();

        $membershipType = MembershipType::factory()->create(['code_numeric' => '36']);
        [$province, $district, $localLevel] = $this->locationFixture();
        $member = $this->memberWithLocation($membershipType, $province, $district, $localLevel);

        app()->setLocale('en');

        $html = Livewire::test(MemberForm::class, ['member' => $member])
            ->call('setTab', 'location')
            ->html();

        $this->assertStringContainsString(
            '<option value="'.$province->id.'">Bagmati Province</option>',
            $html,
            'Province <option> must render its name_en, not an empty label.'
        );
        $this->assertStringContainsString(
            '<option value="'.$district->id.'">Kathmandu District</option>',
            $html,
            'District <option> must render its name_en, not an empty label.'
        );
        $this->assertStringContainsString(
            '<option value="'.$localLevel->id.'">Kathmandu Metropolitan City</option>',
            $html,
            'Local-level <option> must render its name_en, not an empty label.'
        );

        $this->assertStringNotContainsString('<option value="'.$province->id.'"></option>', $html);
        $this->assertStringNotContainsString('<option value="'.$district->id.'"></option>', $html);
        $this->assertStringNotContainsString('<option value="'.$localLevel->id.'"></option>', $html);
    }

    // -------------------------------------------------------------
    // Overview tab — latest-request status badge must never leak a raw
    // "membership.status.<value>" translation key. MembershipRequestService
    // ::cancel() genuinely sets status='cancelled' on a request that already
    // has submitted_at populated, so a cancelled request CAN be a member's
    // latest request and reach this badge in production.
    // -------------------------------------------------------------

    private function memberWithCancelledLatestRequest(MembershipType $type): Member
    {
        $user = User::factory()->create();
        $member = Member::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $type->id,
        ]);

        MembershipRequest::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $type->id,
            'status' => 'cancelled',
            'submitted_at' => now(),
        ]);

        return $member->fresh();
    }

    public function test_member_form_overview_tab_localizes_cancelled_request_status_in_nepali(): void
    {
        $this->actingAsAdminWithMembershipPermission();

        $membershipType = MembershipType::factory()->create(['code_numeric' => '37']);
        $member = $this->memberWithCancelledLatestRequest($membershipType);

        $response = $this->withCookies($this->nepaliLocaleCookie())
            ->get(route('admin.members.show', $member));

        $response->assertOk();
        $html = $response->getContent();

        // The bug: __('membership.status.cancelled') with no matching key
        // renders the LITERAL key string, in both locales.
        $this->assertStringNotContainsString('membership.status.cancelled', $html);
        $this->assertStringContainsString(__('membership.status.cancelled'), $html);
        $response->assertSeeText('रद्द गरियो');
    }

    public function test_member_form_overview_tab_localizes_cancelled_request_status_in_english(): void
    {
        $this->actingAsAdminWithMembershipPermission();

        $membershipType = MembershipType::factory()->create(['code_numeric' => '38']);
        $member = $this->memberWithCancelledLatestRequest($membershipType);

        $response = $this->get(route('admin.members.show', $member));

        $response->assertOk();
        $html = $response->getContent();

        $this->assertStringNotContainsString('membership.status.cancelled', $html);
        $response->assertSeeText('Cancelled');
    }

    // ===================================================================
    // MemberTable — /admin/membership/members
    // ===================================================================

    public function test_member_table_page_renders_in_nepali(): void
    {
        $this->actingAsAdminWithMembershipPermission();

        $response = $this->withCookies($this->nepaliLocaleCookie())
            ->get(route('admin.membership.index', ['tab' => 'members']));

        $response->assertOk();
        $html = $response->getContent();

        $this->assertStringContainsString('<!DOCTYPE html>', $html);
        $this->assertStringContainsString(__('membership.admin.members.table.member'), $html);
        $this->assertStringContainsString(__('membership.admin.members.table.status'), $html);
        $this->assertStringContainsString(__('membership.admin.members.import_excel_button'), $html);
        $this->assertStringContainsString(__('membership.admin.members.export_excel_button'), $html);
        $this->assertStringContainsString(__('membership.admin.members.configure_columns_label'), $html);
    }

    public function test_member_table_page_renders_in_english_by_default(): void
    {
        $this->actingAsAdminWithMembershipPermission();

        $response = $this->get(route('admin.membership.index', ['tab' => 'members']));

        $response->assertOk();
        $html = $response->getContent();

        $this->assertStringContainsString('Import Excel', $html);
        $this->assertStringContainsString('Export Excel', $html);
        $this->assertStringContainsString('Configure Columns', $html);
    }

    // ===================================================================
    // MemberImport — /admin/members/import
    // ===================================================================

    public function test_member_import_page_renders_in_nepali(): void
    {
        $this->actingAsAdminWithMembershipPermission();

        $response = $this->withCookies($this->nepaliLocaleCookie())
            ->get(route('admin.members.import'));

        $response->assertOk();
        $html = $response->getContent();

        $this->assertStringContainsString('<!DOCTYPE html>', $html);
        $this->assertStringContainsString(__('membership.admin.members.import.file_label'), $html);
        $this->assertStringContainsString(__('membership.admin.members.import.sample_csv'), $html);
        $this->assertStringContainsString(__('membership.admin.members.import.submit'), $html);
    }

    public function test_member_import_page_renders_in_english_by_default(): void
    {
        $this->actingAsAdminWithMembershipPermission();

        $response = $this->get(route('admin.members.import'));

        $response->assertOk();
        $html = $response->getContent();

        $this->assertStringContainsString('Import file', $html);
        $this->assertStringContainsString('Download sample CSV', $html);
        $this->assertStringContainsString('Upload and queue import', $html);
    }
}
