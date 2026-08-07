<?php

namespace Tests\Feature\Membership;

use App\Models\MembershipRequest;
use App\Models\MembershipRequestFieldValue;
use App\Models\MembershipType;
use App\Models\RegistrationField;
use App\Models\User;
use App\Services\Membership\RegistrationService;
use App\Support\Calendar\NepaliCalendar;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Verifies that RegistrationService::completeProfile() routes date registration
 * fields through DateFieldSubmissionHandler, applying the dual-storage contract:
 *
 *   custom_field_values  → AD scalar + optional __bs sibling (full map)
 *   membership_request_field_values (normalized rows) → AD scalar only, no __bs rows
 *
 * Back-compat: legacy plain-string AD dates from older mobile clients still pass.
 */
class RegistrationCalendarTest extends TestCase
{
    use RefreshDatabase;

    private MembershipType $membershipType;

    private RegistrationField $dateField;

    protected function setUp(): void
    {
        parent::setUp();

        $this->membershipType = MembershipType::factory()->create([
            'code_numeric' => '42',
            'name_en'      => 'Calendar Test Type',
            'is_active'    => true,
        ]);

        // A date field that allows both AD and BS.
        $this->dateField = RegistrationField::create([
            'code'       => 'dob',
            'field_type' => RegistrationField::TYPE_DATE,
            'label_en'   => 'Date of Birth',
            'label_ne'   => 'जन्म मिति',
            'options'    => ['allowed_calendars' => ['ad', 'bs']],
            'order_index' => 1,
            'is_active'  => true,
        ]);

        $this->dateField->update([
            'for_membership_type_ids' => [$this->membershipType->id],
        ]);
    }

    // ─── BS structured input ───────────────────────────────────────────────────

    /**
     * BS structured input → AD canonical stored in custom_field_values + __bs sibling;
     * the normalized row carries the AD scalar only; no __bs normalized row exists.
     */
    public function test_bs_input_stores_ad_in_both_stores_and_bs_sibling_in_json(): void
    {
        $cal = app(NepaliCalendar::class);
        $expectedAd = $cal->toAd(2081, 1, 1)->format('Y-m-d');

        [$user, $request] = $this->submitProfile([
            'dob' => ['calendar' => 'bs', 'date' => '', 'bs' => ['y' => 2081, 'm' => 1, 'd' => 1]],
        ]);

        // 1. JSON map: AD canonical + __bs sibling.
        $json = $request->custom_field_values;
        $this->assertSame($expectedAd, $json['dob'], 'AD scalar must be stored in JSON map');
        $this->assertSame(['y' => 2081, 'm' => 1, 'd' => 1], $json['dob__bs'], '__bs sibling must be stored in JSON map');

        // 2. Normalized row: AD scalar only.
        $row = MembershipRequestFieldValue::query()
            ->where('membership_request_id', $request->id)
            ->where('registration_field_id', $this->dateField->id)
            ->first();

        $this->assertNotNull($row, 'Normalized row for date field must exist');
        $this->assertSame($expectedAd, $row->value, 'Normalized row must hold the AD scalar');

        // 3. No __bs normalized row.
        $bsRow = MembershipRequestFieldValue::query()
            ->where('membership_request_id', $request->id)
            ->count();
        $this->assertSame(1, $bsRow, 'Exactly one normalized row must be written (no __bs row)');
    }

    // ─── AD structured input ──────────────────────────────────────────────────

    /**
     * AD structured input → AD in both stores, no __bs sibling anywhere.
     */
    public function test_ad_input_stores_ad_no_sibling(): void
    {
        [$user, $request] = $this->submitProfile([
            'dob' => ['calendar' => 'ad', 'date' => '2024-06-15', 'bs' => ['y' => '', 'm' => '', 'd' => '']],
        ]);

        $json = $request->custom_field_values;
        $this->assertSame('2024-06-15', $json['dob']);
        $this->assertArrayNotHasKey('dob__bs', $json, 'No __bs sibling for AD input');

        $row = MembershipRequestFieldValue::query()
            ->where('membership_request_id', $request->id)
            ->where('registration_field_id', $this->dateField->id)
            ->firstOrFail();

        $this->assertSame('2024-06-15', $row->value);
    }

    // ─── Legacy plain-string back-compat ──────────────────────────────────────

    /**
     * A plain-string AD date from an older mobile client must pass and be stored
     * as an AD scalar. No __bs sibling should be created.
     */
    public function test_legacy_plain_string_ad_date_is_stored_as_ad_scalar(): void
    {
        [$user, $request] = $this->submitProfile([
            'dob' => '2023-03-21',
        ]);

        $json = $request->custom_field_values;
        $this->assertSame('2023-03-21', $json['dob']);
        $this->assertArrayNotHasKey('dob__bs', $json);

        $row = MembershipRequestFieldValue::query()
            ->where('membership_request_id', $request->id)
            ->where('registration_field_id', $this->dateField->id)
            ->firstOrFail();

        $this->assertSame('2023-03-21', $row->value);
    }

    // ─── Disallowed calendar ──────────────────────────────────────────────────

    public function test_disallowed_calendar_throws_validation_exception(): void
    {
        // Override the field to allow only 'ad'.
        $this->dateField->update(['options' => ['allowed_calendars' => ['ad']]]);

        $this->expectException(ValidationException::class);

        $this->submitProfile([
            'dob' => ['calendar' => 'bs', 'date' => '', 'bs' => ['y' => 2081, 'm' => 1, 'd' => 1]],
        ]);
    }

    // ─── Required field — empty value ─────────────────────────────────────────

    /**
     * When the date field is required (the RegistrationField model maps all active
     * assigned fields to 'required'), submitting an empty structured value must fail.
     * The ProcessesCustomFieldDates trait enforces this after the handler returns null.
     */
    public function test_required_date_field_empty_throws_validation_exception(): void
    {
        $this->expectException(ValidationException::class);

        // Send an empty structured value — handler returns null for the key.
        $this->submitProfile([
            'dob' => ['calendar' => 'ad', 'date' => '', 'bs' => ['y' => '', 'm' => '', 'd' => '']],
        ]);
    }

    // ─── Non-date field stores normally (no regression) ───────────────────────

    /**
     * Adding a text field alongside a date field must not regress: the text field
     * must be stored with its plain value in both the JSON map and the normalized row.
     */
    public function test_non_date_field_stores_normally(): void
    {
        $textField = RegistrationField::create([
            'code'       => 'full_name_ne',
            'field_type' => RegistrationField::TYPE_TEXT,
            'label_en'   => 'Full Name (NE)',
            'label_ne'   => 'पुरा नाम',
            'options'    => [],
            'order_index' => 2,
            'is_active'  => true,
        ]);
        $textField->update(['for_membership_type_ids' => [$this->membershipType->id]]);

        [$user, $request] = $this->submitProfile([
            'dob'          => ['calendar' => 'ad', 'date' => '2000-01-01', 'bs' => ['y' => '', 'm' => '', 'd' => '']],
            'full_name_ne' => 'Test Person',
        ]);

        $json = $request->custom_field_values;
        $this->assertSame('2000-01-01', $json['dob']);
        $this->assertSame('Test Person', $json['full_name_ne']);

        $textRow = MembershipRequestFieldValue::query()
            ->where('membership_request_id', $request->id)
            ->where('registration_field_id', $textField->id)
            ->firstOrFail();

        $this->assertSame('Test Person', $textRow->value);

        // Still only one date row (no __bs row).
        $dateRows = MembershipRequestFieldValue::query()
            ->where('membership_request_id', $request->id)
            ->where('registration_field_id', $this->dateField->id)
            ->count();
        $this->assertSame(1, $dateRows);
    }

    // ─── Helpers ──────────────────────────────────────────────────────────────

    /**
     * Run RegistrationService::createAccount() + completeProfile() with the given
     * field values and return [User, MembershipRequest].
     *
     * @param  array<string, mixed>  $fieldValues  Keyed by field code
     * @return array{User, MembershipRequest}
     */
    private function submitProfile(array $fieldValues): array
    {
        /** @var RegistrationService $service */
        $service = app(RegistrationService::class);

        $email = 'test_' . uniqid() . '@calendar.test';
        $user = $service->createAccount('Test User', $email, 'password12345');

        $request = $service->completeProfile(
            user: $user,
            membershipTypeId: $this->membershipType->id,
            fieldValues: $fieldValues,
            documentData: [],
            acceptTerms: true,
            phone: '9800000000',
        );

        return [$user, $request->fresh()];
    }
}
