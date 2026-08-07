<?php

namespace Tests\Feature\Address;

use App\Livewire\Concerns\WithAddressCapture;
use App\Models\Address;
use App\Models\AppSetting;
use App\Models\District;
use App\Models\LocalLevel;
use App\Models\MembershipRequest;
use App\Models\Province;
use App\Services\Address\AddressService;
use App\Support\Address\CountryRepository;
use App\Support\Settings\Settings;
use Livewire\Component;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * The smallest possible host: exactly what the four real ones do (use the trait,
 * seed it, render the partial per kind) and nothing else. Keeping it minimal is
 * the point — anything the picker needs that is NOT here is a hidden coupling to
 * a host, and the whole design rests on the cascade being implemented ONCE.
 */
class AddressPickerHarness extends Component
{
    use WithAddressCapture;

    public ?int $membershipTypeId = null;

    public function mount(?int $membershipTypeId = null): void
    {
        $this->membershipTypeId = $membershipTypeId;
        $this->initAddresses();
    }

    public function render(): string
    {
        return <<<'BLADE'
            <div>
                @foreach ($this->addressKinds() as $kind)
                    @php($picker = $this->addressPickerFor($kind))
                    <x-address.picker
                        :kind="$kind"
                        :fields="$picker['fields']"
                        :searchable="$picker['searchable']"
                        :countries="$picker['countries']"
                        :values="$picker['values']"
                        :required="$picker['required']" />
                @endforeach
            </div>
        BLADE;
    }
}

/**
 * The picker is SCHEMA-DRIVEN. One trait and one Blade partial render Nepal's
 * four-tier province→district→local level→ward cascade AND the UAE's emirate
 * dropdown, and neither contains a single line of country-specific logic: the
 * resolved AddressSchema is the only thing either one reads.
 *
 * These tests pin the two properties that make that safe to believe:
 *
 *   1. Switching the country RESHAPES the form — different labels, different
 *      fields — and DISCARDS the old country's answers. A Nepali local_level_id
 *      surviving a switch to the UAE would be written straight into the
 *      `addresses` row by AddressService (which writes every column it is given),
 *      putting a member on a Nepali choropleth tile they never chose.
 *
 *   2. Changing a parent tier clears its descendants, transitively. A district
 *      left behind after its province changed is a district in the WRONG
 *      province — `exists:districts,id` would happily accept it.
 */
class AddressPickerTest extends TestCase
{
    use RefreshDatabase;

    private Province $lumbini;

    private Province $bagmati;

    private District $rolpa;

    private District $kathmandu;

    private LocalLevel $rolpaMun;

    protected function setUp(): void
    {
        parent::setUp();

        $this->lumbini = Province::create(['name_en' => 'Lumbini', 'name_ne' => 'लुम्बिनी', 'is_active' => true]);
        $this->bagmati = Province::create(['name_en' => 'Bagmati', 'name_ne' => 'बागमती', 'is_active' => true]);

        $this->rolpa = District::create([
            'province_id' => $this->lumbini->id,
            'name_en' => 'Rolpa', 'name_ne' => 'रोल्पा', 'is_active' => true,
        ]);
        $this->kathmandu = District::create([
            'province_id' => $this->bagmati->id,
            'name_en' => 'Kathmandu', 'name_ne' => 'काठमाडौं', 'is_active' => true,
        ]);

        $this->rolpaMun = LocalLevel::create([
            'district_id' => $this->rolpa->id,
            'name_en' => 'Rolpa Municipality', 'name_ne' => 'रोल्पा नगरपालिका', 'is_active' => true,
        ]);

        $this->enableAddressCapture();
    }

    private function enableAddressCapture(): void
    {
        AppSetting::updateValue('membership.address.enabled', ['value_bool' => true]);
        Settings::flushCache();
    }

    // --- the country drives the SHAPE ----------------------------------------

    /**
     * A field is asserted by its rendered `id` (which is its SCHEMA KEY), never by
     * its label text.
     *
     * The plan's original draft asserted `assertSee('Emirate')`. That can never
     * fail: the picker always renders the full country dropdown, and the dropdown
     * always contains **"United Arab Emirates"** — which literally contains the
     * substring "Emirate". The assertion passes whether or not the UAE schema
     * rendered at all, so it proves precisely nothing. Same trap for any country
     * whose NAME contains a field label. Assert the marker you actually mean.
     */
    private function fieldId(string $kind, string $key): string
    {
        return 'id="address-'.$kind.'-'.$key.'"';
    }

    public function test_changing_the_country_reshapes_the_form_and_clears_stale_answers(): void
    {
        Livewire::test(AddressPickerHarness::class)
            ->set('addresses.permanent.country_code', 'NP')
            ->set('addresses.permanent.province_id', $this->lumbini->id)
            ->set('addresses.permanent.district_id', $this->rolpa->id)
            ->assertSeeHtml($this->fieldId('permanent', 'province_id'))
            ->set('addresses.permanent.country_code', 'AE')
            ->assertSet('addresses.permanent.province_id', null, 'A Nepali province id must not survive a switch to the UAE.')
            ->assertSet('addresses.permanent.district_id', null)
            // The form RESHAPED: Nepal's tiers are gone, the UAE's emirate is here.
            ->assertSeeHtml($this->fieldId('permanent', 'administrative_area'))
            ->assertDontSeeHtml($this->fieldId('permanent', 'province_id'))
            ->assertDontSeeHtml($this->fieldId('permanent', 'local_level_id'));
    }

    /**
     * Just the one kind's `<section>`, so counting controls in it cannot be thrown
     * off by the OTHER kind's picker sharing the same rendered component.
     */
    private function sectionFor(string $kind, string $html): string
    {
        $start = strpos($html, 'data-address-picker="'.$kind.'"');
        $this->assertNotFalse($start, "The {$kind} picker did not render at all.");

        $end = strpos($html, '</section>', $start);
        $this->assertNotFalse($end);

        return substr($html, $start, $end - $start);
    }

    /**
     * SELECTS-ONLY, COUNTED — the headline requirement, asserted by counting the
     * controls rather than by naming the fields we happen to remember.
     *
     * Nepal is exactly FOUR selects — country, province, district, local level — and
     * ZERO text or number inputs. The old version of this test asserted a FIFTH tier
     * (`ward`, a number input) and a `Tole / Street` text box; both are gone by owner
     * instruction, so the test was rewritten, not weakened: it now pins the total
     * count, which the old one never did and which is the only form of this assertion
     * that a regression cannot slip past.
     *
     * The `type="search"` box on the country list is NOT a field — it is a CONTROL
     * that filters the `<select>` below it, and the answer still comes from that
     * select. Asserted explicitly below so the distinction is deliberate, not an
     * oversight.
     */
    public function test_nepal_renders_exactly_four_selects_and_zero_text_inputs(): void
    {
        $html = Livewire::test(AddressPickerHarness::class)
            ->set('addresses.permanent.country_code', 'NP')
            ->html();

        $permanent = $this->sectionFor('permanent', $html);

        $this->assertSame(4, substr_count($permanent, '<select'), 'Country + province + district + local level. Nothing else.');

        foreach ([$this->fieldId('permanent', 'province_id'),
            $this->fieldId('permanent', 'district_id'),
            $this->fieldId('permanent', 'local_level_id')] as $id) {
            $this->assertStringContainsString($id, $permanent);
        }

        $this->assertStringNotContainsString('type="text"', $permanent, 'No free-text field may exist in an address.');
        $this->assertStringNotContainsString('type="number"', $permanent, 'Ward was the last number input; it is gone.');
        $this->assertStringNotContainsString($this->fieldId('permanent', 'ward'), $permanent);
        $this->assertStringNotContainsString($this->fieldId('permanent', 'address_line1'), $permanent);
        $this->assertStringNotContainsString($this->fieldId('permanent', 'administrative_area'), $permanent);
    }

    /**
     * A country with ONE subdivision tier: the country select and its emirate, and
     * nothing else. Same partial, same trait — only the schema differs.
     */
    public function test_the_uae_renders_the_country_and_an_emirate_select_only(): void
    {
        $html = Livewire::test(AddressPickerHarness::class)
            ->set('addresses.permanent.country_code', 'AE')
            ->html();

        $permanent = $this->sectionFor('permanent', $html);

        $this->assertSame(2, substr_count($permanent, '<select'), 'Country + emirate.');
        $this->assertStringContainsString($this->fieldId('permanent', 'administrative_area'), $permanent);
        $this->assertStringContainsString('Dubai', $permanent);

        $this->assertStringNotContainsString('type="text"', $permanent);
        $this->assertStringNotContainsString('type="number"', $permanent);
        $this->assertStringNotContainsString($this->fieldId('permanent', 'province_id'), $permanent);
        $this->assertStringNotContainsString($this->fieldId('permanent', 'postal_code'), $permanent);
    }

    /**
     * QATAR — THE COUNTRY, AND NOTHING ELSE.
     *
     * libaddressinput ships ZERO subdivision data for QA (as it does for SA, KW, OM,
     * BH, GB, PT, IL and 188 others). The old design answered that with a free-text
     * "City" box. The new one answers it honestly: there is nothing we can OFFER, so
     * there is nothing we ASK. One select, no inputs.
     */
    public function test_qatar_renders_the_country_select_and_nothing_else(): void
    {
        $html = Livewire::test(AddressPickerHarness::class)
            ->set('addresses.permanent.country_code', 'QA')
            ->html();

        $permanent = $this->sectionFor('permanent', $html);

        $this->assertSame(1, substr_count($permanent, '<select'), 'The country select, full stop.');
        $this->assertStringContainsString($this->fieldId('permanent', 'country'), $permanent);

        $this->assertStringNotContainsString('type="text"', $permanent, 'QA used to render a free-text locality here.');
        $this->assertStringNotContainsString('type="number"', $permanent);
        $this->assertStringNotContainsString($this->fieldId('permanent', 'locality'), $permanent);
        $this->assertStringNotContainsString($this->fieldId('permanent', 'administrative_area'), $permanent);
    }

    /**
     * The sweep, at the RENDER level. AddressSchemaResolverTest proves no schema can
     * emit a non-select; this proves the Blade cannot render one either — a partial
     * with a stray `<input type="text">` would pass the former and fail this.
     */
    public function test_no_country_renders_a_text_or_number_input_anywhere(): void
    {
        foreach (['NP', 'AE', 'QA', 'IN', 'US', 'JP', 'KR', 'GB', 'MY', 'AU'] as $countryCode) {
            $html = Livewire::test(AddressPickerHarness::class)
                ->set('addresses.permanent.country_code', $countryCode)
                ->html();

            $permanent = $this->sectionFor('permanent', $html);

            $this->assertStringNotContainsString('type="text"', $permanent, "{$countryCode} rendered a text input.");
            $this->assertStringNotContainsString('type="number"', $permanent, "{$countryCode} rendered a number input.");
        }
    }

    /** No country chosen yet ⇒ the country select and nothing else. */
    public function test_no_country_means_no_fields(): void
    {
        AppSetting::updateValue('membership.address.permanent.default_country', ['value_string' => '']);
        Settings::flushCache();

        Livewire::test(AddressPickerHarness::class)
            ->assertSeeHtml($this->fieldId('permanent', 'country'))
            ->assertDontSeeHtml($this->fieldId('permanent', 'province_id'))
            ->assertDontSeeHtml($this->fieldId('permanent', 'administrative_area'));
    }

    // --- the cascade ----------------------------------------------------------

    public function test_changing_the_province_clears_district_and_local_level(): void
    {
        Livewire::test(AddressPickerHarness::class)
            ->set('addresses.permanent.country_code', 'NP')
            ->set('addresses.permanent.province_id', $this->lumbini->id)
            ->set('addresses.permanent.district_id', $this->rolpa->id)
            ->set('addresses.permanent.local_level_id', $this->rolpaMun->id)
            ->set('addresses.permanent.province_id', $this->bagmati->id)
            ->assertSet('addresses.permanent.district_id', null)
            ->assertSet('addresses.permanent.local_level_id', null, 'Clearing must be transitive, not one tier deep.');
    }

    /** A district's options are the chosen province's districts — and only those. */
    public function test_a_dependent_tier_only_offers_its_parents_children(): void
    {
        Livewire::test(AddressPickerHarness::class)
            ->set('addresses.permanent.country_code', 'NP')
            ->set('addresses.permanent.province_id', $this->lumbini->id)
            ->assertSeeHtml('<option value="'.$this->rolpa->id.'">Rolpa</option>')
            ->assertDontSeeHtml('<option value="'.$this->kathmandu->id.'">Kathmandu</option>');
    }

    // --- validation -----------------------------------------------------------

    /**
     * THE FK-INTEGRITY GUARD. `exists:districts,id` alone accepts a district from
     * ANY province — a crafted Livewire payload would put the member on the wrong
     * tile of the choropleth. The guard is generic (a dependent select must hold
     * one of the options its parent produces), so it covers the UAE for free.
     */
    public function test_a_district_from_another_province_is_rejected(): void
    {
        Livewire::test(AddressPickerHarness::class)
            ->set('addresses.permanent.country_code', 'NP')
            ->set('addresses.permanent.province_id', $this->lumbini->id)
            // Bypass the cascade the way a tampered payload would: set the child
            // directly, so the reset hook never runs.
            ->set('addresses.permanent.district_id', $this->kathmandu->id)
            ->call('validateAddresses')
            ->assertHasErrors('addresses.permanent.district_id');
    }

    public function test_a_required_permanent_address_rejects_a_blank_province(): void
    {
        Livewire::test(AddressPickerHarness::class)
            ->set('addresses.permanent.country_code', 'NP')
            ->call('validateAddresses')
            ->assertHasErrors('addresses.permanent.province_id');
    }

    /** A country requiring a field must not make an OPTIONAL kind mandatory. */
    public function test_an_optional_kind_may_be_left_entirely_blank(): void
    {
        Livewire::test(AddressPickerHarness::class)
            ->set('addresses.permanent.country_code', 'NP')
            ->set('addresses.permanent.province_id', $this->lumbini->id)
            ->set('addresses.permanent.district_id', $this->rolpa->id)
            ->set('addresses.permanent.local_level_id', $this->rolpaMun->id)
            ->set('addresses.permanent.ward', 7)
            // temporary is optional by default; the UAE requires an emirate, but
            // that must not leak into a kind the tenant never demanded.
            ->set('addresses.temporary.country_code', 'AE')
            ->call('validateAddresses')
            ->assertHasNoErrors();
    }

    // --- persistence ----------------------------------------------------------

    public function test_it_saves_one_row_per_kind_through_the_address_service(): void
    {
        $request = MembershipRequest::factory()->create();

        Livewire::test(AddressPickerHarness::class)
            ->set('addresses.permanent.country_code', 'NP')
            ->set('addresses.permanent.province_id', $this->lumbini->id)
            ->set('addresses.permanent.district_id', $this->rolpa->id)
            ->set('addresses.permanent.local_level_id', $this->rolpaMun->id)
            ->set('addresses.permanent.ward', 7)
            ->set('addresses.temporary.country_code', 'QA')
            ->set('addresses.temporary.locality', 'Doha')
            ->call('saveAddresses', $request);

        $request->refresh();

        $this->assertSame('NP', $request->permanentAddress?->country_code);
        $this->assertSame(
            'Ward 7, Rolpa Municipality, Rolpa, Lumbini, Nepal',
            $request->permanentAddress?->formatted
        );
        $this->assertSame('QA', $request->temporaryAddress?->country_code);
        $this->assertSame('Doha, Qatar', $request->temporaryAddress?->formatted);
    }

    /**
     * An untouched OPTIONAL kind whose country was merely pre-selected is not an
     * address. Persisting it would write `formatted = "Nepal"` and DUAL-WRITE that
     * onto the ID card, blanking a real address the tenant already had.
     */
    public function test_a_country_alone_is_not_an_address_and_is_not_saved(): void
    {
        $request = MembershipRequest::factory()->create();

        Livewire::test(AddressPickerHarness::class)
            ->set('addresses.temporary.country_code', 'NP')
            ->call('saveAddresses', $request);

        $this->assertNull($request->fresh()->temporaryAddress);
        $this->assertSame(0, Address::query()->where('kind', Address::KIND_TEMPORARY)->count());
    }

    /** Editing an existing subject re-hydrates its stored answers into the form. */
    public function test_it_hydrates_from_an_existing_address(): void
    {
        $request = MembershipRequest::factory()->create();

        app(AddressService::class)->save($request, Address::KIND_PERMANENT, [
            'country_code' => 'NP',
            'province_id' => $this->lumbini->id,
            'district_id' => $this->rolpa->id,
            'local_level_id' => $this->rolpaMun->id,
            'ward' => 7,
        ]);

        $component = new AddressPickerHarness;
        $component->initAddresses($request->fresh());

        $this->assertSame('NP', $component->addresses['permanent']['country_code']);
        $this->assertSame($this->rolpa->id, $component->addresses['permanent']['district_id']);
        $this->assertSame(7, $component->addresses['permanent']['ward']);
    }

    // --- the ward tier, and why there isn't one -------------------------------

    /**
     * The two tests that used to sit here — `the ward becomes a select once the local
     * level declares a ward_count` and `the ward falls back to a bounded number input`
     * — were DELETED, not weakened. Ward is not a select and cannot be made into one
     * (`ward_count` has never been seeded on any tenant), so by the selects-only rule
     * the field must not exist. This asserts the deletion instead of the behaviour.
     *
     * A tampered payload can still POST a `ward`, because AddressService writes every
     * column it is handed and the eight backfilled rows need it to survive hydration —
     * so it stays BOUNDED by addressRules(). It just cannot be ASKED for.
     */
    public function test_the_ward_is_not_offered_even_when_the_local_level_declares_a_ward_count(): void
    {
        $withWards = LocalLevel::create([
            'district_id' => $this->rolpa->id,
            'name_en' => 'Runtigadhi', 'ward_count' => 9, 'is_active' => true,
        ]);

        $html = Livewire::test(AddressPickerHarness::class)
            ->set('addresses.permanent.country_code', 'NP')
            ->set('addresses.permanent.province_id', $this->lumbini->id)
            ->set('addresses.permanent.district_id', $this->rolpa->id)
            ->set('addresses.permanent.local_level_id', $withWards->id)
            ->assertDontSee('Ward 9')
            ->html();

        $this->assertStringNotContainsString(
            $this->fieldId('permanent', 'ward'),
            $this->sectionFor('permanent', $html),
            'A seeded ward_count must NOT resurrect the ward tier.'
        );
    }

    /** …but an out-of-range ward that arrives by CRAFTED payload is still bounded. */
    public function test_a_crafted_ward_is_still_validated_even_though_it_cannot_be_offered(): void
    {
        Livewire::test(AddressPickerHarness::class)
            ->set('addresses.permanent.country_code', 'NP')
            ->set('addresses.permanent.province_id', $this->lumbini->id)
            ->set('addresses.permanent.district_id', $this->rolpa->id)
            ->set('addresses.permanent.local_level_id', $this->rolpaMun->id)
            ->set('addresses.permanent.ward', 'not-an-integer')
            ->call('validateAddresses')
            ->assertHasErrors('addresses.permanent.ward');
    }

    // --- the country SEARCH ---------------------------------------------------

    /**
     * ~200 countries in one `<select>` is unusable, so the country list gets a search
     * box. It is Livewire-driven (`wire:model.live.debounce`) and filters the options
     * SERVER-SIDE, mirroring the per-tier `$search` in WithLocationCascade.
     *
     * NO ALPINE, and no JS combobox: the public registration layout ships only
     * `@vite(app.js)`, so anything Alpine-driven would work in the admin panel and
     * die silently on the one form that matters most.
     *
     * The box is a CONTROL, not a field — the value still comes from the `<select>`,
     * which is why it does not violate the selects-only rule.
     */
    private function countryCodes(string $kind, AddressPickerHarness $harness): array
    {
        return array_column($harness->addressPickerFor($kind)['countries'], 'value');
    }

    public function test_the_country_search_filters_the_option_list(): void
    {
        $component = Livewire::test(AddressPickerHarness::class)
            ->set('addressSearch.permanent.country_code', 'nep');

        $codes = $this->countryCodes('permanent', $component->instance());

        $this->assertContains('NP', $codes, 'Searching "nep" must keep Nepal.');
        $this->assertNotContains('AF', $codes, 'Afghanistan does not match "nep" and must be filtered out.');
        $this->assertLessThan(20, count($codes), 'The whole point is that the list actually narrows.');

        // …and that is what RENDERS, not merely what the trait computed.
        $permanent = $this->sectionFor('permanent', $component->html());
        $this->assertStringContainsString('<option value="NP">', $permanent);
        $this->assertStringNotContainsString('<option value="AF">', $permanent);
    }

    /** Someone who knows their country is "AE" should be able to type exactly that. */
    public function test_the_country_search_also_matches_an_exact_country_code(): void
    {
        $component = Livewire::test(AddressPickerHarness::class)
            ->set('addressSearch.permanent.country_code', 'AE');

        $this->assertContains('AE', $this->countryCodes('permanent', $component->instance()));
    }

    /**
     * The search box binds to `addressSearch`, NEVER to `addresses` — a control that
     * wrote into the answer array would put a search term where a country code belongs.
     */
    public function test_searching_does_not_touch_the_chosen_country(): void
    {
        Livewire::test(AddressPickerHarness::class)
            ->set('addresses.permanent.country_code', 'AE')
            ->set('addressSearch.permanent.country_code', 'nep')
            ->assertSet('addresses.permanent.country_code', 'AE', 'Typing in the search box must not change the answer.')
            // …and the chosen country is force-included, so it can never vanish from
            // its own dropdown just because the filter no longer matches it.
            ->assertSeeHtml('<option value="AE">');
    }

    // --- the country list's ORDER --------------------------------------------

    /**
     * Reported from production: ~200 countries, alphabetical, and नेपाल sits in the
     * middle of the list on a Nepali organisation's Nepali-language site.
     *
     * The fix pins the TENANT'S CONFIGURED DEFAULT COUNTRY, not Nepal. Grep this file,
     * WithAddressCapture, CountryRepository and picker.blade.php for 'NP' — the only
     * places it may appear are a test's own fixture and a tenant's app_settings row.
     * A constant in shared code is the exact bug being fixed elsewhere in this repo
     * today (the first client's name baked into the shared lang files, inherited by
     * all 28 tenants).
     */
    public function test_the_tenants_default_country_leads_the_picker(): void
    {
        AppSetting::updateValue('membership.address.permanent.default_country', ['value_string' => 'NP']);
        Settings::flushCache();

        $component = Livewire::test(AddressPickerHarness::class);
        $codes = $this->countryCodes('permanent', $component->instance());

        $this->assertSame('NP', $codes[0]);
        $this->assertSame(1, count(array_keys($codes, 'NP', true)), 'It must MOVE, not be copied to the top.');

        // …and that is what actually renders, not merely what the trait computed.
        $html = $component->html();
        $this->assertLessThan(
            strpos($html, '<option value="AF">'),          // Afghanistan: first alphabetically
            strpos($html, '<option value="NP">'),
            'The pinned country must render above the alphabetical head of the list.',
        );
    }

    /**
     * A DIFFERENT tenant, a different country, ZERO code change — the property that
     * makes this fix safe for the fleet.
     */
    public function test_a_tenant_that_configures_another_country_gets_that_one_first(): void
    {
        AppSetting::updateValue('membership.address.permanent.default_country', ['value_string' => 'QA']);
        AppSetting::updateValue('membership.address.temporary.default_country', ['value_string' => '']);
        Settings::flushCache();

        $codes = $this->countryCodes('permanent', Livewire::test(AddressPickerHarness::class)->instance());

        $this->assertSame('QA', $codes[0]);
        $this->assertNotSame('NP', $codes[1], 'Nepal has no privileged position; it is just a setting.');
    }

    /**
     * PINNING IS NOT PRESELECTING. The temporary kind's default is deliberately null
     * (the owner wants an explicit pick), so the select must still open on the
     * "-- select a country --" placeholder — while the tenant's home country sits at
     * the top of the list waiting to be chosen, because it is still the likeliest one.
     */
    public function test_the_optional_kind_pins_the_home_country_without_preselecting_it(): void
    {
        $component = Livewire::test(AddressPickerHarness::class);

        $component->assertSet('addresses.temporary.country_code', null, 'The temporary kind must force an explicit pick.');

        $this->assertSame('NP', $this->countryCodes('temporary', $component->instance())[0]);
    }

    /**
     * PINNING SURVIVES THE SEARCH — the two features added on this branch meeting
     * each other, which is exactly where a regression would hide.
     *
     * PR #292 floats the tenant's configured default country to the top of a ~200-long
     * alphabetical list. The search box then FILTERS that same list. If the filter ran
     * against the raw alphabetical list instead of the pinned one, the pin would
     * silently stop working the moment a member typed anything — and no existing test
     * would have noticed, because every one of them searches nothing.
     */
    public function test_the_pinned_default_country_still_leads_the_list_while_searching(): void
    {
        AppSetting::updateValue('membership.address.permanent.default_country', ['value_string' => 'NP']);
        Settings::flushCache();

        // A term that matches Nepal AND several other countries, so "first" is a real
        // claim about ordering rather than an artefact of a one-item list.
        $component = Livewire::test(AddressPickerHarness::class)
            ->set('addressSearch.permanent.country_code', 'ne');

        $codes = $this->countryCodes('permanent', $component->instance());

        $this->assertGreaterThan(1, count($codes), 'Sanity: "ne" must match more than Nepal alone.');
        $this->assertSame('NP', $codes[0], 'The pin must survive the filter, not be undone by it.');
        $this->assertSame(1, count(array_keys($codes, 'NP', true)), 'It must MOVE, not be copied.');
    }

    /** The pin is the TENANT'S setting under search too — never a hardcoded 'NP'. */
    public function test_another_tenants_pinned_country_also_survives_the_search(): void
    {
        AppSetting::updateValue('membership.address.permanent.default_country', ['value_string' => 'AE']);
        Settings::flushCache();

        // "a" matches the United Arab Emirates and a great many others.
        $codes = $this->countryCodes(
            'permanent',
            Livewire::test(AddressPickerHarness::class)
                ->set('addressSearch.permanent.country_code', 'a')
                ->instance()
        );

        $this->assertSame('AE', $codes[0], 'Whatever the tenant pinned leads, under search as without it.');
    }

    /**
     * THE NO-REGRESSION TEST. A tenant with no default country configured sees the
     * list exactly as it shipped: plain alphabetical, nothing floated.
     */
    public function test_with_no_default_country_the_list_is_the_untouched_alphabetical_one(): void
    {
        AppSetting::updateValue('membership.address.permanent.default_country', ['value_string' => '']);
        AppSetting::updateValue('membership.address.temporary.default_country', ['value_string' => '']);
        Settings::flushCache();

        $harness = Livewire::test(AddressPickerHarness::class)->instance();
        $alphabetical = array_column(app(CountryRepository::class)->options(), 'value');

        $this->assertSame($alphabetical, $this->countryCodes('permanent', $harness));
        $this->assertSame($alphabetical, $this->countryCodes('temporary', $harness));
    }
}
