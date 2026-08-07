<?php

namespace Tests\Feature\Livewire\User;

use App\Livewire\User\Membership\SubmissionSummary;
use App\Models\District;
use App\Models\LocalLevel;
use App\Models\MembershipRequest;
use App\Models\MembershipRequestFieldValue;
use App\Models\MembershipType;
use App\Models\Province;
use App\Models\RegistrationField;
use App\Models\User;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * The member-facing "submission status + submitted details" panel that renders
 * on the web dashboard/profile. It must show:
 *   - the clear status of the latest membership request (localized badge),
 *   - the payment status + any review notes / needs-more-info reason,
 *   - every custom registration field the user submitted, with the human label
 *     and a human-rendered value (option labels, location names, etc.) — never
 *     the raw stored code/JSON.
 */
class MembershipSubmissionSummaryTest extends TestCase
{
    use RefreshDatabase;

    private function makeType(): MembershipType
    {
        return MembershipType::factory()->create([
            'code_numeric' => '11',
            'name_en' => 'Regular',
            'name_ne' => 'नियमित',
            'is_active' => true,
        ]);
    }

    public function test_shows_status_badge_and_each_submitted_field_label_and_value(): void
    {
        $user = User::factory()->create();
        $type = $this->makeType();

        $textField = RegistrationField::create([
            'code' => 'company_name',
            'field_type' => RegistrationField::TYPE_TEXT,
            'label_en' => 'Company name',
            'label_ne' => 'कम्पनीको नाम',
            'order_index' => 1,
            'is_active' => true,
        ]);
        $textField->update(['for_membership_type_ids' => [$type->id]]);

        $request = MembershipRequest::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $type->id,
            'status' => 'needs_more_info',
            'payment_status' => 'pending',
            'needs_more_info_reason' => 'Please re-upload your PAN certificate.',
            'submitted_at' => now(),
        ]);

        MembershipRequestFieldValue::create([
            'membership_request_id' => $request->id,
            'registration_field_id' => $textField->id,
            'value' => 'Acme Traders Pvt. Ltd.',
        ]);

        $this->actingAs($user);

        Livewire::test(SubmissionSummary::class)
            // Status badge (localized).
            ->assertSee(__('membership.status.needs_more_info'))
            // Payment status.
            ->assertSee(__('membership.payment_status.pending'))
            // Needs-more-info reason surfaced to the member.
            ->assertSee('Please re-upload your PAN certificate.')
            // Submitted detail: label + value.
            ->assertSee('Company name')
            ->assertSee('Acme Traders Pvt. Ltd.');
    }

    public function test_select_value_renders_human_label_not_raw_code(): void
    {
        $user = User::factory()->create();
        $type = $this->makeType();

        $selectField = RegistrationField::create([
            'code' => 'business_size',
            'field_type' => RegistrationField::TYPE_SELECT,
            'label_en' => 'Business size',
            'label_ne' => 'व्यवसायको आकार',
            'options' => [
                ['value' => 'sm', 'label_en' => 'Small', 'label_ne' => 'सानो'],
                ['value' => 'lg', 'label_en' => 'Large', 'label_ne' => 'ठूलो'],
            ],
            'order_index' => 1,
            'is_active' => true,
        ]);
        $selectField->update(['for_membership_type_ids' => [$type->id]]);

        $request = MembershipRequest::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $type->id,
            'status' => 'pending_review',
            'payment_status' => 'pending',
            'submitted_at' => now(),
        ]);

        // Raw stored value is the option CODE, not the label.
        MembershipRequestFieldValue::create([
            'membership_request_id' => $request->id,
            'registration_field_id' => $selectField->id,
            'value' => 'lg',
        ]);

        $this->actingAs($user);

        Livewire::test(SubmissionSummary::class)
            ->assertSee('Large')        // human label resolved
            ->assertDontSee('value="lg"'); // never the raw code as the displayed value
    }

    public function test_select_value_renders_nepali_label_under_ne_locale(): void
    {
        app()->setLocale('ne');

        $user = User::factory()->create();
        $type = $this->makeType();

        $selectField = RegistrationField::create([
            'code' => 'business_size',
            'field_type' => RegistrationField::TYPE_SELECT,
            'label_en' => 'Business size',
            'label_ne' => 'व्यवसायको आकार',
            'options' => [
                ['value' => 'sm', 'label_en' => 'Small', 'label_ne' => 'सानो'],
                ['value' => 'lg', 'label_en' => 'Large', 'label_ne' => 'ठूलो'],
            ],
            'order_index' => 1,
            'is_active' => true,
        ]);
        $selectField->update(['for_membership_type_ids' => [$type->id]]);

        $request = MembershipRequest::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $type->id,
            'status' => 'pending_review',
            'payment_status' => 'pending',
            'submitted_at' => now(),
        ]);

        MembershipRequestFieldValue::create([
            'membership_request_id' => $request->id,
            'registration_field_id' => $selectField->id,
            'value' => 'lg',
        ]);

        $this->actingAs($user);

        Livewire::test(SubmissionSummary::class)
            ->assertSee('ठूलो')                    // Nepali option label
            ->assertSee(__('membership.status.pending_review')); // localized status
    }

    public function test_location_value_renders_place_names_not_ids(): void
    {
        $user = User::factory()->create();
        $type = $this->makeType();

        $province = Province::create([
            'name_en' => 'Bagmati',
            'name_ne' => 'बागमती',
            'is_active' => true,
        ]);
        $district = District::create([
            'province_id' => $province->id,
            'name_en' => 'Kathmandu',
            'name_ne' => 'काठमाडौं',
            'code' => 'KTM',
            'is_active' => true,
        ]);
        $localLevel = LocalLevel::create([
            'district_id' => $district->id,
            'name_en' => 'Kathmandu Metropolitan',
            'name_ne' => 'काठमाडौं महानगरपालिका',
            'type' => 'metropolitan',
            'is_active' => true,
        ]);

        $locationField = RegistrationField::create([
            'code' => 'home_location',
            'field_type' => RegistrationField::TYPE_LOCATION,
            'label_en' => 'Home location',
            'label_ne' => 'घरको स्थान',
            'options' => ['level' => 'local_level'],
            'order_index' => 1,
            'is_active' => true,
        ]);
        $locationField->update(['for_membership_type_ids' => [$type->id]]);

        $request = MembershipRequest::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $type->id,
            'status' => 'approved',
            'payment_status' => 'paid',
            'submitted_at' => now(),
        ]);

        MembershipRequestFieldValue::create([
            'membership_request_id' => $request->id,
            'registration_field_id' => $locationField->id,
            'value' => json_encode([
                'province_id' => $province->id,
                'district_id' => $district->id,
                'local_level_id' => $localLevel->id,
            ]),
        ]);

        $this->actingAs($user);

        Livewire::test(SubmissionSummary::class)
            ->assertSee('Kathmandu')                 // resolved place name
            ->assertSee('Bagmati')
            ->assertDontSee('province_id');           // never the raw JSON keys
    }

    public function test_checkbox_value_renders_joined_labels(): void
    {
        $user = User::factory()->create();
        $type = $this->makeType();

        $checkboxField = RegistrationField::create([
            'code' => 'interests',
            'field_type' => RegistrationField::TYPE_CHECKBOX,
            'label_en' => 'Interests',
            'label_ne' => 'रुचिहरू',
            'options' => [
                ['value' => 'a', 'label_en' => 'Imports', 'label_ne' => 'आयात'],
                ['value' => 'b', 'label_en' => 'Exports', 'label_ne' => 'निर्यात'],
                ['value' => 'c', 'label_en' => 'Retail', 'label_ne' => 'खुद्रा'],
            ],
            'order_index' => 1,
            'is_active' => true,
        ]);
        $checkboxField->update(['for_membership_type_ids' => [$type->id]]);

        $request = MembershipRequest::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $type->id,
            'status' => 'pending_review',
            'payment_status' => 'pending',
            'submitted_at' => now(),
        ]);

        MembershipRequestFieldValue::create([
            'membership_request_id' => $request->id,
            'registration_field_id' => $checkboxField->id,
            'value' => json_encode(['a', 'c']),
        ]);

        $this->actingAs($user);

        Livewire::test(SubmissionSummary::class)
            ->assertSee('Imports')
            ->assertSee('Retail')
            ->assertDontSee('["a","c"]'); // never raw JSON
    }

    public function test_empty_state_renders_gracefully_when_no_request(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        Livewire::test(SubmissionSummary::class)
            ->assertOk()
            ->assertSee(__('membership.submission_summary.empty'));
    }

    public function test_approved_request_shows_approved_status(): void
    {
        $user = User::factory()->create();
        $type = $this->makeType();

        MembershipRequest::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $type->id,
            'status' => 'approved',
            'payment_status' => 'paid',
            'submitted_at' => now(),
        ]);

        $this->actingAs($user);

        Livewire::test(SubmissionSummary::class)
            ->assertSee(__('membership.status.approved'))
            ->assertSee(__('membership.payment_status.paid'));
    }

    /**
     * The dashboard/profile blades reference the component by its Livewire tag
     * alias (`<livewire:user.membership.submission-summary />`). Resolving it by
     * that alias proves auto-discovery wires the tag the blades use.
     */
    public function test_component_resolves_by_its_blade_tag_alias(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        Livewire::test('user.membership.submission-summary')
            ->assertOk()
            ->assertSee(__('membership.submission_summary.empty'));
    }

    public function test_only_the_authenticated_users_own_latest_request_is_shown(): void
    {
        $type = $this->makeType();

        $other = User::factory()->create();
        MembershipRequest::factory()->create([
            'user_id' => $other->id,
            'membership_type_id' => $type->id,
            'status' => 'rejected',
            'payment_status' => 'pending',
            'submitted_at' => now()->subDay(),
        ]);

        $user = User::factory()->create();
        MembershipRequest::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $type->id,
            'status' => 'awaiting_payment',
            'payment_status' => 'pending',
            'submitted_at' => now(),
        ]);

        $this->actingAs($user);

        Livewire::test(SubmissionSummary::class)
            ->assertSee(__('membership.status.awaiting_payment'))
            ->assertDontSee(__('membership.status.rejected'));
    }
}
