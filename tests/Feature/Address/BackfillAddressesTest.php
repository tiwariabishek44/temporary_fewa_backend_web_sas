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
 * The Rolpali backfill (spec §9) — lossless, non-destructive, idempotent.
 *
 * It lifts a member's legacy free-text addresses out of the custom fields and into
 * the new `addresses` table as UNSTRUCTURED NP rows (country + free text only). It
 * does NOT parse the Nepali free text into district ids — a wrong guess would
 * silently mis-place a real member on the choropleth. Unstructured is honest.
 */
class BackfillAddressesTest extends TestCase
{
    use RefreshDatabase;

    /** @param  array<string, string>  $custom */
    private function memberWithLegacyText(array $custom): Member
    {
        $member = Member::factory()->create();
        MembershipRequest::factory()->create([
            'user_id' => $member->user_id,
            'submitted_at' => now(),
            'custom_field_values' => $custom,
        ]);

        return $member->fresh();
    }

    public function test_it_creates_unstructured_np_rows_from_the_legacy_free_text(): void
    {
        $member = $this->memberWithLegacyText([
            'permanent_address' => 'Rolpa, Lumbini (imported)',
            'temporary_address' => 'Dubai, UAE (imported)',
        ]);

        $this->artisan('address:backfill')->assertSuccessful();

        $permanent = $member->permanentAddress()->first();
        $temporary = $member->temporaryAddress()->first();

        $this->assertNotNull($permanent);
        $this->assertSame('NP', $permanent->country_code);
        $this->assertSame('Rolpa, Lumbini (imported)', $permanent->address_line1);
        $this->assertSame('Rolpa, Lumbini (imported)', $permanent->formatted, 'formatted is the old text verbatim, not re-formatted.');

        $this->assertNotNull($temporary);
        $this->assertSame('Dubai, UAE (imported)', $temporary->address_line1);
    }

    /**
     * DO NOT PARSE — the created row must be structurally empty of location ids, so
     * an imported member never silently lands on a district tile they never chose.
     */
    public function test_it_never_guesses_a_district_from_the_free_text(): void
    {
        // A real district named in the free text must NOT be resolved to its id.
        $lumbini = Province::create(['name_en' => 'Lumbini', 'name_ne' => 'लुम्बिनी', 'is_active' => true]);
        District::create(['province_id' => $lumbini->id, 'name_en' => 'Rolpa', 'name_ne' => 'रोल्पा', 'is_active' => true]);

        $member = $this->memberWithLegacyText(['permanent_address' => 'Rolpa Municipality, Rolpa']);

        $this->artisan('address:backfill')->assertSuccessful();

        $permanent = $member->permanentAddress()->first();

        $this->assertNull($permanent->province_id);
        $this->assertNull($permanent->district_id);
        $this->assertNull($permanent->local_level_id);
        $this->assertNull($permanent->ward);
    }

    public function test_it_is_idempotent(): void
    {
        $this->memberWithLegacyText(['permanent_address' => 'Somewhere in Rolpa']);

        $this->artisan('address:backfill')->assertSuccessful();
        $this->artisan('address:backfill')->assertSuccessful();

        $this->assertSame(1, Address::query()->where('kind', Address::KIND_PERMANENT)->count(),
            'A second run must not duplicate a row it already created.');
    }

    /**
     * NON-DESTRUCTIVE: a member who already has a STRUCTURED address (entered since,
     * or via the new picker) must never be overwritten by the free-text import.
     */
    public function test_it_does_not_clobber_an_existing_structured_address(): void
    {
        $lumbini = Province::create(['name_en' => 'Lumbini', 'name_ne' => 'लुम्बिनी', 'is_active' => true]);
        $rolpa = District::create(['province_id' => $lumbini->id, 'name_en' => 'Rolpa', 'name_ne' => 'रोल्पा', 'is_active' => true]);
        $rolpaMun = LocalLevel::create(['district_id' => $rolpa->id, 'name_en' => 'Rolpa Municipality', 'is_active' => true]);

        $member = $this->memberWithLegacyText(['permanent_address' => 'Stale free text']);

        // A structured permanent address already exists for this member.
        app(AddressService::class)->save($member, Address::KIND_PERMANENT, [
            'country_code' => 'NP',
            'province_id' => $lumbini->id,
            'district_id' => $rolpa->id,
            'local_level_id' => $rolpaMun->id,
            'ward' => 7,
        ]);

        $this->artisan('address:backfill')->assertSuccessful();

        $permanent = $member->permanentAddress()->first();

        $this->assertSame($rolpa->id, $permanent->district_id, 'The structured address must survive the backfill.');
        $this->assertSame(1, Address::query()->where('kind', Address::KIND_PERMANENT)->count());
    }

    public function test_dry_run_writes_nothing(): void
    {
        $this->memberWithLegacyText(['permanent_address' => 'Rolpa']);

        $this->artisan('address:backfill', ['--dry-run' => true])->assertSuccessful();

        $this->assertSame(0, Address::query()->count(), 'A dry run must not create any rows.');
    }

    public function test_a_member_without_legacy_text_is_left_alone(): void
    {
        $this->memberWithLegacyText(['citizenship_number' => '12-34-56789']);

        $this->artisan('address:backfill')->assertSuccessful();

        $this->assertSame(0, Address::query()->count());
    }
}
