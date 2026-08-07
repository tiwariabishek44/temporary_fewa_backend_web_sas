<?php

namespace Tests\Unit\Address;

use App\Models\Address;
use App\Models\District;
use App\Models\LocalLevel;
use App\Models\Member;
use App\Models\Province;
use App\Support\Address\AddressFormatter;
use Illuminate\Database\QueryException;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * The formatter produces the ONE flattened line that Task 4 dual-writes into
 * the legacy text custom field the ID card reads. If it is wrong, Rolpali's
 * cards print wrong; if it is empty, they print blank.
 */
class AddressFormatterTest extends TestCase
{
    use RefreshDatabase;

    private function formatter(): AddressFormatter
    {
        return app(AddressFormatter::class);
    }

    private function makeNepalAddress(
        string $province = 'Lumbini',
        string $district = 'Rolpa',
        string $localLevel = 'Rolpa Municipality',
        ?int $ward = 7,
        ?string $street = null,
    ): Address {
        $provinceModel = Province::create([
            'name_en' => $province, 'name_ne' => 'लुम्बिनी', 'is_active' => true,
        ]);
        $districtModel = District::create([
            'province_id' => $provinceModel->id, 'name_en' => $district, 'name_ne' => 'रोल्पा', 'is_active' => true,
        ]);
        $localLevelModel = LocalLevel::create([
            'district_id' => $districtModel->id, 'name_en' => $localLevel,
            'name_ne' => 'रोल्पा नगरपालिका', 'is_active' => true,
        ]);

        return Address::factory()->make([
            'country_code' => 'NP',
            'province_id' => $provinceModel->id,
            'district_id' => $districtModel->id,
            'local_level_id' => $localLevelModel->id,
            'ward' => $ward,
            'address_line1' => $street,
        ]);
    }

    public function test_it_formats_a_nepal_address_from_the_inside_out(): void
    {
        $address = $this->makeNepalAddress(
            province: 'Lumbini', district: 'Rolpa',
            localLevel: 'Rolpa Municipality', ward: 7
        );

        $this->assertSame(
            'Ward 7, Rolpa Municipality, Rolpa, Lumbini, Nepal',
            $this->formatter()->format($address)
        );
    }

    public function test_a_nepal_tole_leads_the_line_as_the_most_specific_part(): void
    {
        $address = $this->makeNepalAddress(ward: 7, street: 'Ganesh Tole');

        $this->assertSame(
            'Ganesh Tole, Ward 7, Rolpa Municipality, Rolpa, Lumbini, Nepal',
            $this->formatter()->format($address)
        );
    }

    public function test_a_nepal_address_is_formatted_in_nepali_when_the_locale_is_nepali(): void
    {
        $address = $this->makeNepalAddress();

        app()->setLocale('ne');

        $this->assertSame(
            'वडा नं. 7, रोल्पा नगरपालिका, रोल्पा, लुम्बिनी, नेपाल',
            $this->formatter()->format($address)
        );
    }

    public function test_a_partially_filled_nepal_address_never_emits_empty_segments(): void
    {
        $address = $this->makeNepalAddress(ward: null);

        $this->assertSame(
            'Rolpa Municipality, Rolpa, Lumbini, Nepal',
            $this->formatter()->format($address),
            'A null ward must not leave a dangling ", ," in the ID card line.'
        );
    }

    public function test_it_formats_an_intl_address_using_the_country_postal_format(): void
    {
        $address = Address::factory()->make([
            'country_code' => 'AE',
            'administrative_area' => 'Dubai',
            'locality' => 'Al Barsha',
            'address_line1' => 'Street 12, Building 4',
        ]);

        $this->assertSame(
            'Street 12, Building 4, Al Barsha, Dubai, United Arab Emirates',
            $this->formatter()->format($address)
        );
    }

    /**
     * The AE schema stores the emirate as libaddressinput's subdivision CODE
     * ("DU"), because that is the value of the select option. The card must
     * never print "DU".
     */
    public function test_it_resolves_a_subdivision_code_to_its_human_name(): void
    {
        $address = Address::factory()->make([
            'country_code' => 'AE',
            'administrative_area' => 'DU',
            'address_line1' => 'Street 12',
        ]);

        $this->assertSame('Street 12, Dubai, United Arab Emirates', $this->formatter()->format($address));
    }

    /**
     * Field ORDER is the country's, not ours. Germany writes the postcode before
     * the city; the USA writes it after. One formatter, no country-specific code.
     */
    public function test_intl_field_order_follows_the_country(): void
    {
        $germany = Address::factory()->make([
            'country_code' => 'DE',
            'address_line1' => 'Torstrasse 1',
            'locality' => 'Berlin',
            'postal_code' => '10119',
        ]);

        $usa = Address::factory()->make([
            'country_code' => 'US',
            'address_line1' => '1600 Amphitheatre Parkway',
            'locality' => 'Mountain View',
            'administrative_area' => 'CA',
            'postal_code' => '94043',
        ]);

        $this->assertSame('Torstrasse 1, 10119, Berlin, Germany', $this->formatter()->format($germany));
        $this->assertSame(
            '1600 Amphitheatre Parkway, Mountain View, California, 94043, United States',
            $this->formatter()->format($usa)
        );
    }

    public function test_a_country_with_no_postal_system_formats_cleanly(): void
    {
        $address = Address::factory()->make(['country_code' => 'QA', 'locality' => 'Doha']);

        $this->assertSame('Doha, Qatar', $this->formatter()->format($address));
    }

    /**
     * The Rolpali backfill (Phase 1, Task 9) writes ONLY country_code=NP and the
     * old free text into address_line1 — every structured column stays NULL.
     * Such a row must still format to something an ID card can print.
     */
    public function test_an_unstructured_backfilled_address_still_formats(): void
    {
        $address = Address::factory()->make([
            'country_code' => 'NP',
            'province_id' => null,
            'district_id' => null,
            'local_level_id' => null,
            'ward' => null,
            'address_line1' => 'Sulichaur, Rolpa',
        ]);

        $this->assertSame('Sulichaur, Rolpa, Nepal', $this->formatter()->format($address));
    }

    public function test_a_completely_empty_address_formats_to_an_empty_string_not_a_stray_country(): void
    {
        $address = Address::factory()->make(['country_code' => '', 'address_line1' => null]);

        $this->assertSame('', $this->formatter()->format($address));
    }

    // --- HasAddresses -----------------------------------------------------

    public function test_has_addresses_exposes_the_permanent_and_temporary_address(): void
    {
        $member = Member::factory()->create();

        $this->assertNull($member->permanentAddress, 'No address yet → null, never an exception.');
        $this->assertNull($member->temporaryAddress);

        $member->addresses()->create(['kind' => Address::KIND_PERMANENT, 'country_code' => 'NP']);
        $member->addresses()->create(['kind' => Address::KIND_TEMPORARY, 'country_code' => 'QA', 'locality' => 'Doha']);

        $member->refresh();

        $this->assertInstanceOf(Address::class, $member->permanentAddress);
        $this->assertSame('NP', $member->permanentAddress->country_code);
        $this->assertSame('QA', $member->temporaryAddress->country_code);
        $this->assertCount(2, $member->addresses);
    }

    public function test_one_address_per_subject_per_kind_is_enforced_by_the_database(): void
    {
        $member = Member::factory()->create();
        $member->addresses()->create(['kind' => Address::KIND_PERMANENT, 'country_code' => 'NP']);

        $this->expectException(QueryException::class);

        $member->addresses()->create(['kind' => Address::KIND_PERMANENT, 'country_code' => 'AE']);
    }
}
