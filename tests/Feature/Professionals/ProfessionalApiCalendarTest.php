<?php

namespace Tests\Feature\Professionals;

use App\Models\District;
use App\Models\Professional;
use App\Models\ProfessionalCategory;
use App\Models\ProfessionalFieldDefinition;
use App\Models\Province;
use App\Models\User;
use App\Services\Professionals\ProfessionalRegistrationService;
use App\Support\Calendar\NepaliCalendar;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Verifies that ProfessionalRegistrationService::apply() and updateOwn()
 * route date custom-field values through DateFieldSubmissionHandler,
 * and preserve backward-compatibility for the mobile API which may send
 * a date field as a plain ISO-8601 string rather than the structured composite.
 */
class ProfessionalApiCalendarTest extends TestCase
{
    use RefreshDatabase;

    private Province $province;

    private District $district;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);

        $this->province = Province::create([
            'name_en' => 'Bagmati',
            'name_ne' => 'बागमती',
            'is_active' => true,
        ]);
        $this->district = District::create([
            'province_id' => $this->province->id,
            'name_en' => 'Kathmandu',
            'name_ne' => 'काठमाडौं',
            'code' => 'KTM',
            'is_active' => true,
        ]);
    }

    // ─── Legacy plain-string back-compat ──────────────────────────────────────

    /**
     * The currently-deployed mobile app may send a date custom field as a plain
     * ISO string like "2024-10-05".  The API must accept this and store it as a
     * canonical AD scalar (no __bs sibling), matching the original behaviour
     * before the structured calendar widget was introduced.
     */
    public function test_legacy_plain_string_date_is_stored_as_ad_scalar(): void
    {
        [$category, $user] = $this->makeCategoryAndUser(['ad', 'bs']);

        $pro = app(ProfessionalRegistrationService::class)->apply($user, $this->basePayload($category) + [
            'custom_fields' => ['dob' => '2024-10-05'],
        ]);

        $cf = $pro->custom_fields;
        $this->assertSame('2024-10-05', $cf['dob'], 'AD scalar must be preserved as-is');
        $this->assertArrayNotHasKey('dob__bs', $cf, 'No __bs sibling for legacy string input');
    }

    // ─── New structured AD input ───────────────────────────────────────────────

    public function test_structured_ad_input_stores_ad_scalar_no_sibling(): void
    {
        [$category, $user] = $this->makeCategoryAndUser(['ad', 'bs']);

        $pro = app(ProfessionalRegistrationService::class)->apply($user, $this->basePayload($category) + [
            'custom_fields' => [
                'dob' => ['calendar' => 'ad', 'date' => '2024-10-05', 'bs' => ['y' => '', 'm' => '', 'd' => '']],
            ],
        ]);

        $cf = $pro->custom_fields;
        $this->assertSame('2024-10-05', $cf['dob']);
        $this->assertArrayNotHasKey('dob__bs', $cf);
    }

    // ─── New structured BS input ───────────────────────────────────────────────

    public function test_structured_bs_input_stores_ad_canonical_and_bs_sibling(): void
    {
        [$category, $user] = $this->makeCategoryAndUser(['ad', 'bs']);

        $cal = app(NepaliCalendar::class);
        $expectedAd = $cal->toAd(2081, 1, 1)->format('Y-m-d');

        $pro = app(ProfessionalRegistrationService::class)->apply($user, $this->basePayload($category) + [
            'custom_fields' => [
                'dob' => ['calendar' => 'bs', 'date' => '', 'bs' => ['y' => 2081, 'm' => 1, 'd' => 1]],
            ],
        ]);

        $cf = $pro->custom_fields;
        $this->assertSame($expectedAd, $cf['dob'], 'BS input must be canonicalized to AD');
        $this->assertSame(['y' => 2081, 'm' => 1, 'd' => 1], $cf['dob__bs'], '__bs sibling must be stored');
    }

    // ─── Disallowed calendar ──────────────────────────────────────────────────

    public function test_disallowed_calendar_throws_validation_exception(): void
    {
        // Field only allows AD
        [$category, $user] = $this->makeCategoryAndUser(['ad']);

        $this->expectException(ValidationException::class);

        app(ProfessionalRegistrationService::class)->apply($user, $this->basePayload($category) + [
            'custom_fields' => [
                'dob' => ['calendar' => 'bs', 'date' => '', 'bs' => ['y' => 2081, 'm' => 1, 'd' => 1]],
            ],
        ]);
    }

    // ─── Required presence enforcement ───────────────────────────────────────

    /**
     * A REQUIRED date field whose key is entirely absent from the payload must
     * fail validation — the 'required' base rule catches missing keys before
     * the handler runs.
     */
    public function test_required_date_field_absent_from_payload_is_rejected(): void
    {
        $category = ProfessionalCategory::factory()->create();

        ProfessionalFieldDefinition::factory()->create([
            'professional_category_id' => $category->id,
            'key'               => 'dob',
            'label_en'          => 'Date of Birth',
            'type'              => 'date',
            'allowed_calendars' => ['ad', 'bs'],
            'required'          => true,
        ]);

        $category = $category->fresh();
        $user = User::factory()->create();

        $this->expectException(ValidationException::class);

        // Payload has no 'dob' key under custom_fields at all.
        app(ProfessionalRegistrationService::class)->apply($user, $this->basePayload($category) + [
            'custom_fields' => [],
        ]);
    }

    /**
     * An OPTIONAL date field whose key is absent from the payload must pass
     * validation — the 'nullable' base rule allows the field to be omitted.
     */
    public function test_optional_date_field_absent_from_payload_is_accepted(): void
    {
        $category = ProfessionalCategory::factory()->create();

        ProfessionalFieldDefinition::factory()->create([
            'professional_category_id' => $category->id,
            'key'               => 'dob',
            'label_en'          => 'Date of Birth',
            'type'              => 'date',
            'allowed_calendars' => ['ad', 'bs'],
            'required'          => false,
        ]);

        $category = $category->fresh();
        $user = User::factory()->create();

        // Should not throw — optional field may be absent.
        $pro = app(ProfessionalRegistrationService::class)->apply($user, $this->basePayload($category) + [
            'custom_fields' => [],
        ]);

        $this->assertNotNull($pro->id);
        $this->assertArrayNotHasKey('dob', $pro->custom_fields ?? []);
    }

    // ─── updateOwn also routes through the handler ────────────────────────────

    public function test_update_own_bs_input_stores_ad_canonical_and_bs_sibling(): void
    {
        [$category] = $this->makeCategoryAndUser(['ad', 'bs']);
        $user = User::factory()->create();

        $pro = Professional::factory()->create([
            'professional_category_id' => $category->id,
            'user_id' => $user->id,
            'status' => Professional::STATUS_PENDING,
            'province_id' => $this->province->id,
            'district_id' => $this->district->id,
            'custom_fields' => null,
        ]);

        $cal = app(NepaliCalendar::class);
        $expectedAd = $cal->toAd(2081, 3, 10)->format('Y-m-d');

        app(ProfessionalRegistrationService::class)->updateOwn($pro, $this->basePayload($category, $pro->user_id) + [
            'custom_fields' => [
                'dob' => ['calendar' => 'bs', 'date' => '', 'bs' => ['y' => 2081, 'm' => 3, 'd' => 10]],
            ],
        ]);

        $cf = $pro->fresh()->custom_fields;
        $this->assertSame($expectedAd, $cf['dob']);
        $this->assertSame(['y' => 2081, 'm' => 3, 'd' => 10], $cf['dob__bs']);
    }

    // ─── Helpers ──────────────────────────────────────────────────────────────

    /**
     * Create a category with a single date field definition + a fresh user.
     *
     * @param  list<string>  $allowedCalendars
     * @return array{ProfessionalCategory, User}
     */
    private function makeCategoryAndUser(array $allowedCalendars): array
    {
        $category = ProfessionalCategory::factory()->create();

        ProfessionalFieldDefinition::factory()->create([
            'professional_category_id' => $category->id,
            'key' => 'dob',
            'label_en' => 'Date of Birth',
            'type' => 'date',
            'allowed_calendars' => $allowedCalendars,
            'required' => false,
        ]);

        // Reload so the fieldDefinitions relation is populated from the DB.
        $category = $category->fresh();

        $user = User::factory()->create();

        return [$category, $user];
    }

    /**
     * Minimal required payload for apply() / updateOwn() excluding custom_fields.
     *
     * @return array<string, mixed>
     */
    private function basePayload(ProfessionalCategory $category, ?int $userId = null): array
    {
        return [
            'professional_category_id' => $category->id,
            'full_name' => 'Test User',
            'email' => 'testuser' . uniqid() . '@example.com',
            'phone' => '9800000001',
            'license_number' => 'LIC-' . uniqid(),
            'province_id' => $this->province->id,
            'district_id' => $this->district->id,
        ];
    }
}
