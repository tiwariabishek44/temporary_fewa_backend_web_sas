<?php

namespace Tests\Unit\Address;

use App\Models\District;
use App\Models\LocalLevel;
use App\Models\Province;
use App\Support\Address\AddressFieldSpec;
use App\Support\Address\AddressSchemaResolver;
use App\Support\Address\Drivers\NepalAddressDriver;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Nepal is the one country libaddressinput cannot serve: it ships NO `NP`
 * subdivision data at all, and its Nepal format is just
 * `addressLine1 / addressLine2 / locality postalCode`. The whole Province →
 * District → Local level cascade comes from our own tables instead.
 *
 * ─────────────────────────────────────────────────────────────────────────────
 * The four `ward` tests here were DELETED on 2026-07-14 because the REQUIREMENT
 * changed, not because they failed. Ward was a `number` input (or a select of
 * 1..N whenever `ward_count` happened to be seeded, which it never was), and the
 * address is now selects-only — so the field no longer exists to test, and neither
 * does the `wardSpec()` method they called.
 *
 * NOTHING HERE WAS WEAKENED. Each deletion is replaced by a STRONGER assertion:
 * `test_nepal_offers_neither_a_ward_nor_a_street` pins that the fields cannot come
 * back, `test_the_driver_has_no_ward_spec_left_to_call` pins that the method
 * cannot, and `test_the_dead_columns_are_not_dropped` pins that the COLUMNS must
 * survive regardless — dead to the form, present in the database, because eight
 * live rolpali-sewa rows hold real member free text in them.
 */
class NepalAddressDriverTest extends TestCase
{
    use RefreshDatabase;

    private Province $lumbini;

    private District $rolpa;

    protected function setUp(): void
    {
        parent::setUp();

        $this->lumbini = Province::create(['name_en' => 'Lumbini', 'name_ne' => 'लुम्बिनी', 'is_active' => true]);
        $this->rolpa = District::create([
            'province_id' => $this->lumbini->id,
            'name_en' => 'Rolpa',
            'name_ne' => 'रोल्पा',
            'is_active' => true,
        ]);
    }

    private function localLevel(array $attributes = []): LocalLevel
    {
        return LocalLevel::create(array_merge([
            'district_id' => $this->rolpa->id,
            'name_en' => 'Rolpa Municipality',
            'name_ne' => 'रोल्पा नगरपालिका',
            'type' => 'municipality',
            'is_active' => true,
        ], $attributes));
    }

    /**
     * REWRITTEN 2026-07-14 — the REQUIREMENT changed, the code did not break.
     *
     * This used to assert `[province_id, district_id, local_level_id, ward,
     * address_line1]`. `ward` was a number input and `address_line1` ("Tole /
     * Street") was free text — the only two NON-select fields Nepal had, and both
     * are now gone by owner instruction. The assertion below is strictly STRONGER
     * than the one it replaces: it pins the exact key list, so a driver that
     * re-added either field fails here.
     */
    public function test_nepal_cascade_is_province_district_local_level_and_stops(): void
    {
        $this->assertSame(
            ['province_id', 'district_id', 'local_level_id'],
            app(AddressSchemaResolver::class)->for('NP')->keys(),
            'Nepal cascades largest → smallest and stops at the local level: no ward, no street.'
        );
    }

    /** The two free-text/number tiers Nepal used to have must never come back. */
    public function test_nepal_offers_neither_a_ward_nor_a_street(): void
    {
        $keys = app(AddressSchemaResolver::class)->for('NP')->keys();

        foreach (['ward', 'address_line1', 'address_line2', 'postal_code', 'locality'] as $forbidden) {
            $this->assertNotContains($forbidden, $keys, "Nepal must not offer {$forbidden}.");
        }
    }

    /** Every Nepal tier is a select — the invariant, restated at the driver level. */
    public function test_every_nepal_field_is_a_select(): void
    {
        foreach (app(AddressSchemaResolver::class)->for('NP')->fields() as $field) {
            $this->assertSame(AddressFieldSpec::TYPE_SELECT, $field->type(), "{$field->key} must be a select.");
        }
    }

    public function test_district_depends_on_province(): void
    {
        $district = app(AddressSchemaResolver::class)->for('NP')->field('district_id');

        $this->assertSame('province_id', $district->dependsOn);
        $this->assertSame(AddressFieldSpec::TYPE_SELECT, $district->type());
        $this->assertSame([], $district->options, 'Options are filled at render time from the chosen province.');
    }

    public function test_local_level_depends_on_district(): void
    {
        $localLevel = collect(app(AddressSchemaResolver::class)->for('NP')->fields())
            ->firstWhere('key', 'local_level_id');

        $this->assertSame('district_id', $localLevel->dependsOn);
    }

    public function test_province_options_are_loaded_and_only_active_ones_are_offered(): void
    {
        Province::create(['name_en' => 'Retired Province', 'is_active' => false]);

        $province = collect(app(AddressSchemaResolver::class)->for('NP')->fields())
            ->firstWhere('key', 'province_id');

        $labels = array_column($province->options, 'label');

        $this->assertContains('Lumbini', $labels);
        $this->assertNotContains('Retired Province', $labels);
        $this->assertContains('exists:provinces,id', $province->rules);
    }

    /**
     * The driver no longer has a ward at all — not a select of 1..N, not a bounded
     * number input, not a spec. The three `wardSpec()` tests that used to live here
     * were DELETED (not weakened) because the method they called does not exist any
     * more: ward is not a select, and a field that cannot be a select must not exist.
     */
    public function test_the_driver_has_no_ward_spec_left_to_call(): void
    {
        $this->assertFalse(
            method_exists(NepalAddressDriver::class, 'wardSpec'),
            'wardSpec() would be the only way to reintroduce a non-select tier.'
        );
    }

    /**
     * THE DEAD COLUMNS ARE NOT DROPPED — and this test is why the migration that
     * would drop them must never be written.
     *
     * `addresses.ward`, `.address_line1` and `local_levels.ward_count` are dead to
     * the FORM but alive in the DATABASE: eight backfilled rolpali-sewa rows carry
     * real member free text in `address_line1` (with no province at all), and that
     * text is what their ID card prints today. Dropping the columns would destroy
     * live member data for zero benefit.
     */
    public function test_the_dead_columns_are_not_dropped(): void
    {
        foreach (['ward', 'postal_code', 'address_line1', 'address_line2', 'locality', 'dependent_locality'] as $column) {
            $this->assertTrue(
                \Schema::hasColumn('addresses', $column),
                "addresses.{$column} is dead to the form but MUST survive — live rows depend on it."
            );
        }

        $this->assertTrue(
            \Schema::hasColumn('local_levels', 'ward_count'),
            'local_levels.ward_count is dead but must not be dropped.'
        );

        // …and it is genuinely dead: nothing seeds it, which is exactly why ward
        // could never have become a real select in the first place.
        $this->assertNull($this->localLevel()->fresh()->ward_count);
    }

    public function test_cascade_options_are_narrowed_by_the_chosen_parent(): void
    {
        $bagmati = Province::create(['name_en' => 'Bagmati', 'is_active' => true]);
        District::create(['province_id' => $bagmati->id, 'name_en' => 'Kathmandu', 'is_active' => true]);

        $driver = app(NepalAddressDriver::class);

        $this->assertSame(['Rolpa'], array_column($driver->districtOptions($this->lumbini->id), 'label'));
        $this->assertSame(['Kathmandu'], array_column($driver->districtOptions($bagmati->id), 'label'));

        $this->localLevel();
        $this->assertSame(
            ['Rolpa Municipality'],
            array_column($driver->localLevelOptions($this->rolpa->id), 'label')
        );
    }

    public function test_labels_follow_the_app_locale(): void
    {
        $this->localLevel();
        $driver = app(NepalAddressDriver::class);

        app()->setLocale('ne');
        $schema = $driver->schema();

        $this->assertSame('प्रदेश', $schema->field('province_id')->label);
        $this->assertSame('नेपाल', $schema->countryName());
        $this->assertSame(
            ['लुम्बिनी'],
            array_column($schema->field('province_id')->options, 'label')
        );
        $this->assertSame(['रोल्पा नगरपालिका'], array_column($driver->localLevelOptions($this->rolpa->id), 'label'));
    }
}
