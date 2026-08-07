<?php

namespace Tests\Feature\Address;

use App\Models\Address;
use App\Models\District;
use App\Models\LocalLevel;
use App\Models\Member;
use App\Models\MembershipRequest;
use App\Models\Province;
use App\Services\Address\AddressService;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * AddressService carries the two production regressions this feature can cause.
 *
 *   1. The ID-card dual-write (spec §5). Rolpali's live `institutional-portrait-v2`
 *      template resolves its address tokens through IssueService::resolveSlotSource(),
 *      whose `custom:` branch requires is_scalar(). A structured address resolves to
 *      null and the card prints BLANK. The template's slot map
 *      (TenantIdCard::defaultFieldSlotMap()) binds:
 *          {{permanent_address}} → custom:permanent_address
 *          {{temporary_address}} → custom:temporary_address
 *      so the flatten must land in both custom fields.
 *
 *      (Until PR #289, 2026-07-14, the temporary slot was bound to
 *      `column:latestMembershipRequest.user_address`. #289 dropped that column and
 *      repointed the slot. Both kinds are custom fields now — see AddressService.)
 *
 *   2. The choropleth derivation (spec §6). NepalDistrictMap / LocationAnalytics
 *      read members.province_id / district_id / local_level_id. The permanent
 *      address is that triple's upstream; the temporary address must never touch it.
 */
class AddressServiceTest extends TestCase
{
    use RefreshDatabase;

    private Province $lumbini;

    private District $rolpa;

    private LocalLevel $rolpaMun;

    protected function setUp(): void
    {
        parent::setUp();

        $this->lumbini = Province::create([
            'name_en' => 'Lumbini', 'name_ne' => 'लुम्बिनी', 'is_active' => true,
        ]);
        $this->rolpa = District::create([
            'province_id' => $this->lumbini->id,
            'name_en' => 'Rolpa', 'name_ne' => 'रोल्पा', 'is_active' => true,
        ]);
        $this->rolpaMun = LocalLevel::create([
            'district_id' => $this->rolpa->id,
            'name_en' => 'Rolpa Municipality', 'name_ne' => 'रोल्पा नगरपालिका', 'is_active' => true,
        ]);
    }

    private function service(): AddressService
    {
        return app(AddressService::class);
    }

    /** @return array<string, mixed> */
    private function nepalValues(int $ward = 7): array
    {
        return [
            'country_code' => 'NP',
            'province_id' => $this->lumbini->id,
            'district_id' => $this->rolpa->id,
            'local_level_id' => $this->rolpaMun->id,
            'ward' => $ward,
        ];
    }

    /**
     * REGRESSION GUARD: the card's {{permanent_address}} token resolves
     * `custom:permanent_address` and requires is_scalar(). A structured address
     * would resolve to NULL and Rolpali's cards would print blank.
     */
    public function test_it_dual_writes_the_flattened_string_into_the_legacy_permanent_custom_field(): void
    {
        $request = MembershipRequest::factory()->create();

        $this->service()->save($request, Address::KIND_PERMANENT, $this->nepalValues());

        $this->assertSame(
            'Ward 7, Rolpa Municipality, Rolpa, Lumbini, Nepal',
            $request->fresh()->custom_field_values['permanent_address'] ?? null,
            'The ID card reads this scalar. If it is null, Rolpali cards print blank.'
        );
    }

    /**
     * REGRESSION GUARD: the card's {{temporary_address}} token resolves
     * `custom:temporary_address` and requires is_scalar().
     *
     * CORRECTED 2026-07-14 (Task 6-9 implementer). This test previously asserted on
     * `membership_requests.user_address`, because that is where the slot was bound
     * when Task 4 shipped. PR #289 DROPPED that column, promoted the legacy
     * `user_address` RegistrationField to `temporary_address`, and repointed every
     * ID-card template version to `custom:temporary_address`. Asserting on the old
     * column raised `SQLSTATE[42S22] Unknown column 'user_address'`.
     *
     * The assertion below is now pinned to the store the card ACTUALLY reads —
     * TenantIdCard::defaultFieldSlotMap() → ['token' => 'temporary_address',
     * 'source' => 'custom:temporary_address']. Do not relax it back to a column.
     */
    public function test_it_dual_writes_the_temporary_address_into_the_custom_field_the_card_reads(): void
    {
        $request = MembershipRequest::factory()->create();

        $this->service()->save($request, Address::KIND_TEMPORARY, [
            'country_code' => 'AE',
            'administrative_area' => 'Dubai',
            'locality' => 'Al Barsha',
        ]);

        $this->assertSame(
            'Al Barsha, Dubai, United Arab Emirates',
            $request->fresh()->custom_field_values['temporary_address'] ?? null,
            'custom:temporary_address is what the card prints for {{temporary_address}}. '
            .'If it is null, Rolpali cards print a blank second address line.'
        );
    }

    /**
     * The two kinds land in two DIFFERENT custom fields — saving one must never
     * clobber the other. (They were two different STORES before #289; now that
     * both are custom fields on the same JSON blob, a careless array overwrite
     * would silently drop one.)
     */
    public function test_the_two_kinds_do_not_overwrite_each_other(): void
    {
        $request = MembershipRequest::factory()->create();

        $this->service()->save($request, Address::KIND_PERMANENT, $this->nepalValues());
        $this->service()->save($request, Address::KIND_TEMPORARY, [
            'country_code' => 'QA',
            'locality' => 'Doha',
        ]);

        $custom = $request->fresh()->custom_field_values;

        $this->assertSame('Ward 7, Rolpa Municipality, Rolpa, Lumbini, Nepal', $custom['permanent_address'] ?? null);
        $this->assertSame('Doha, Qatar', $custom['temporary_address'] ?? null);
    }

    /** A Member subject dual-writes onto the request the card actually reads. */
    public function test_saving_on_a_member_dual_writes_onto_its_latest_membership_request(): void
    {
        $member = Member::factory()->create();
        $request = MembershipRequest::factory()->create([
            'user_id' => $member->user_id,
            'submitted_at' => now(),
        ]);

        $this->service()->save($member, Address::KIND_PERMANENT, $this->nepalValues());

        $this->assertSame(
            'Ward 7, Rolpa Municipality, Rolpa, Lumbini, Nepal',
            $request->fresh()->custom_field_values['permanent_address'] ?? null,
            'IssueService resolves custom fields off member->latestMembershipRequest.'
        );
    }

    /** REGRESSION GUARD: the district choropleth reads members.province_id/district_id/local_level_id. */
    public function test_a_nepal_permanent_address_derives_the_member_location_fk_triple(): void
    {
        $member = Member::factory()->create(['province_id' => null]);

        $this->service()->save($member, Address::KIND_PERMANENT, $this->nepalValues());

        $member->refresh();

        $this->assertSame($this->lumbini->id, $member->province_id);
        $this->assertSame($this->rolpa->id, $member->district_id, 'Choropleth would lose this member.');
        $this->assertSame($this->rolpaMun->id, $member->local_level_id);
    }

    public function test_a_foreign_permanent_address_nulls_the_triple_so_the_nepal_map_stays_honest(): void
    {
        $member = Member::factory()->create([
            'province_id' => $this->lumbini->id,
            'district_id' => $this->rolpa->id,
            'local_level_id' => $this->rolpaMun->id,
        ]);

        $this->service()->save($member, Address::KIND_PERMANENT, [
            'country_code' => 'AE',
            'administrative_area' => 'Dubai',
            'locality' => 'Al Barsha',
        ]);

        $member->refresh();

        $this->assertNull($member->district_id);
        $this->assertNull($member->province_id);
        $this->assertNull($member->local_level_id);
    }

    public function test_a_temporary_address_never_touches_the_fk_triple(): void
    {
        $member = Member::factory()->create([
            'province_id' => $this->lumbini->id,
            'district_id' => $this->rolpa->id,
            'local_level_id' => $this->rolpaMun->id,
        ]);

        $this->service()->save($member, Address::KIND_TEMPORARY, [
            'country_code' => 'QA',
            'locality' => 'Doha',
        ]);

        $this->assertSame(
            $this->rolpa->id,
            $member->fresh()->district_id,
            'Only the PERMANENT address drives the map. A member living in Doha is still from Rolpa.'
        );
    }

    /** One row per (subject, kind) — the unique index says so, and a re-save must update it. */
    public function test_saving_the_same_kind_twice_updates_the_one_row_and_clears_the_other_tier(): void
    {
        $member = Member::factory()->create();

        $this->service()->save($member, Address::KIND_PERMANENT, $this->nepalValues());
        $address = $this->service()->save($member, Address::KIND_PERMANENT, [
            'country_code' => 'QA',
            'locality' => 'Doha',
        ]);

        $this->assertSame(1, Address::query()->count(), 'A second save must update, not insert.');
        $this->assertNull($address->province_id, 'A country switch must not leave stale Nepal FKs behind.');
        $this->assertNull($address->district_id);
        $this->assertNull($address->local_level_id);
        $this->assertNull($address->ward);
        $this->assertSame('Doha, Qatar', $address->formatted);
    }
}
