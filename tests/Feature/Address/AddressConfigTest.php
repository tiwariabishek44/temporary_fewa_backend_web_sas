<?php

namespace Tests\Feature\Address;

use App\Livewire\Admin\Settings\MembershipSettings;
use App\Models\AppSetting;
use App\Models\MembershipType;
use App\Support\Address\AddressConfig;
use App\Support\Settings\Settings;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * The gate that makes this feature Rolpali-only WITHOUT a single hardcoded slug.
 *
 * Isolation is STRUCTURAL, not conventional: the values live as rows in the
 * tenant's own `app_settings` table, and the config default is `enabled => false`.
 * A tenant that never flips the toggle never enters the new code path — there is
 * no `only_tenants` array, no sector gate and no `rolpali` string to grep for.
 */
class AddressConfigTest extends TestCase
{
    use RefreshDatabase;

    private MembershipType $newRegistration;

    private MembershipType $renewal;

    protected function setUp(): void
    {
        parent::setUp();

        $this->newRegistration = MembershipType::factory()->create([
            'name_en' => 'New Registration', 'name_ne' => 'नयाँ दर्ता',
        ]);
        $this->renewal = MembershipType::factory()->create([
            'name_en' => 'Renewal', 'name_ne' => 'नवीकरण',
        ]);
    }

    private function config(): AddressConfig
    {
        return app(AddressConfig::class);
    }

    /**
     * @param  list<int>  $permanentTypes  [] = every type
     * @param  list<int>  $temporaryTypes
     */
    private function enableAddressCapture(array $permanentTypes = [], array $temporaryTypes = []): void
    {
        AppSetting::updateValue('membership.address.enabled', ['value_bool' => true]);
        AppSetting::updateValue('membership.address.permanent.membership_type_ids', ['value_json' => $permanentTypes]);
        AppSetting::updateValue('membership.address.temporary.membership_type_ids', ['value_json' => $temporaryTypes]);

        Settings::flushCache();
    }

    public function test_it_is_disabled_by_default_so_other_tenants_are_untouched(): void
    {
        $this->assertFalse(
            $this->config()->enabled(),
            'Absent config MUST mean byte-identical current behaviour for all 28 tenants.'
        );

        $this->assertSame([], $this->config()->kindsFor($this->newRegistration->id));
        $this->assertFalse($this->config()->isRequired('permanent'));
    }

    /** Per-kind rows alone must not open the gate — the master toggle is the gate. */
    public function test_the_master_toggle_alone_decides_whether_anything_is_collected(): void
    {
        AppSetting::updateValue('membership.address.permanent.enabled', ['value_bool' => true]);
        AppSetting::updateValue('membership.address.permanent.required', ['value_bool' => true]);
        Settings::flushCache();

        $this->assertSame([], $this->config()->kindsFor($this->newRegistration->id));

        AppSetting::updateValue('membership.address.enabled', ['value_bool' => true]);
        Settings::flushCache();

        $this->assertContains('permanent', $this->config()->kindsFor($this->newRegistration->id));
    }

    /**
     * THE requirement carried over from the superseded feature/rolpali-permanent-address
     * effort: you do not re-ask a renewing member for their permanent address. That
     * branch's test files drove a plain-text approach and an artisan command that was
     * never written, so they could never pass; this test is now the sole carrier of the
     * requirement.
     */
    public function test_permanent_address_is_collected_on_new_registration_but_not_on_renewal(): void
    {
        $this->enableAddressCapture(permanentTypes: [$this->newRegistration->id]);

        $this->assertContains('permanent', $this->config()->kindsFor($this->newRegistration->id));
        $this->assertNotContains('permanent', $this->config()->kindsFor($this->renewal->id));
    }

    /** Temporary is collected on BOTH types for Rolpali — an empty list means every type. */
    public function test_an_empty_membership_type_list_means_every_type(): void
    {
        $this->enableAddressCapture(permanentTypes: [$this->newRegistration->id]);

        $this->assertContains('temporary', $this->config()->kindsFor($this->newRegistration->id));
        $this->assertContains('temporary', $this->config()->kindsFor($this->renewal->id));
    }

    /** A kind restricted to specific types must not leak into a type-less context. */
    public function test_a_restricted_kind_is_not_collected_without_a_membership_type(): void
    {
        $this->enableAddressCapture(permanentTypes: [$this->newRegistration->id]);

        $this->assertNotContains('permanent', $this->config()->kindsFor(null));
        $this->assertContains('temporary', $this->config()->kindsFor(null));
    }

    public function test_required_flags_and_default_countries_come_from_the_settings(): void
    {
        $this->enableAddressCapture();

        $this->assertTrue($this->config()->isRequired('permanent'), 'Permanent defaults to required.');
        $this->assertFalse($this->config()->isRequired('temporary'), 'Temporary defaults to optional.');

        $this->assertSame('NP', $this->config()->defaultCountry('permanent'));
        $this->assertNull($this->config()->defaultCountry('temporary'), 'Temporary forces an explicit pick.');

        AppSetting::updateValue('membership.address.temporary.default_country', ['value_string' => 'ae']);
        AppSetting::updateValue('membership.address.permanent.required', ['value_bool' => false]);
        Settings::flushCache();

        $this->assertSame('AE', $this->config()->defaultCountry('temporary'), 'Country codes are normalised.');
        $this->assertFalse($this->config()->isRequired('permanent'));
    }

    // --- which countries float to the top of the picker -----------------------

    /**
     * The pinned list is DERIVED from the tenant's own default country. It is not a
     * second setting to keep in sync, and — the whole point — it is not a constant in
     * shared code: a tenant in Qatar reorders their own picker by changing
     * `default_country`, with no release and no effect on the other 27.
     */
    public function test_a_kinds_own_default_country_is_pinned_to_the_top_of_its_picker(): void
    {
        $this->enableAddressCapture();

        AppSetting::updateValue('membership.address.permanent.default_country', ['value_string' => 'qa']);
        Settings::flushCache();

        $this->assertSame(['QA'], $this->config()->pinnedCountries('permanent'), 'Pinned follows the setting, normalised.');
    }

    /**
     * TEMPORARY IS THE INTERESTING CASE. Its default country is deliberately null —
     * the tenant wants an explicit pick, and PINNING IS NOT PRESELECTING (the picker
     * still opens on the "select a country" placeholder; AddressPickerTest pins that).
     * But "make them choose" is not "make them hunt": the member most likely to fill a
     * temporary address is the same member whose permanent one is in the tenant's home
     * country. So a kind with no default of its own inherits the OTHER kinds' defaults
     * as pins — still tenant-configured, still no country named in code.
     */
    public function test_a_kind_with_no_default_inherits_the_other_kinds_default_as_its_pin(): void
    {
        $this->enableAddressCapture();

        $this->assertNull($this->config()->defaultCountry('temporary'), 'Precondition: temporary forces an explicit pick.');
        $this->assertSame(['NP'], $this->config()->pinnedCountries('temporary'), "Permanent's country is still the likeliest temporary one.");
    }

    /** A kind WITH its own default leads with it, and keeps the other as a runner-up. */
    public function test_a_kinds_own_default_outranks_the_inherited_one(): void
    {
        $this->enableAddressCapture();

        AppSetting::updateValue('membership.address.temporary.default_country', ['value_string' => 'AE']);
        Settings::flushCache();

        $this->assertSame(['AE', 'NP'], $this->config()->pinnedCountries('temporary'));
        $this->assertSame(['NP', 'AE'], $this->config()->pinnedCountries('permanent'));
    }

    /** No default anywhere ⇒ nothing pinned ⇒ the picker is the plain alphabetical list. */
    public function test_no_configured_default_pins_nothing(): void
    {
        $this->enableAddressCapture();

        AppSetting::updateValue('membership.address.permanent.default_country', ['value_string' => '']);
        AppSetting::updateValue('membership.address.temporary.default_country', ['value_string' => '']);
        Settings::flushCache();

        $this->assertSame([], $this->config()->pinnedCountries('permanent'));
        $this->assertSame([], $this->config()->pinnedCountries('temporary'));
    }

    /** The feature is off ⇒ there is no picker to reorder. */
    public function test_nothing_is_pinned_while_the_master_gate_is_off(): void
    {
        $this->assertSame([], $this->config()->pinnedCountries('permanent'));
    }

    /** A kind switched off is not collected, whatever its membership-type list says. */
    public function test_a_disabled_kind_is_never_collected(): void
    {
        $this->enableAddressCapture();

        AppSetting::updateValue('membership.address.temporary.enabled', ['value_bool' => false]);
        Settings::flushCache();

        $kinds = $this->config()->kindsFor($this->newRegistration->id);

        $this->assertContains('permanent', $kinds);
        $this->assertNotContains('temporary', $kinds);
        $this->assertFalse($this->config()->isRequired('temporary'));
    }

    /**
     * Spec §6: the address block already asks for province/district/local level, and
     * the FK triple is DERIVED from it. Leaving `require_location` on would ask the
     * member for their Nepal location a second time, in a different part of the form.
     */
    public function test_switching_the_master_toggle_on_also_switches_require_location_off(): void
    {
        AppSetting::updateValue('membership.require_location', ['value_bool' => true]);
        Settings::flushCache();

        Livewire::test(MembershipSettings::class)
            ->set('addressEnabled', true)
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('requireLocation', false);

        $this->assertTrue(Settings::getBool('membership.address.enabled'));
        $this->assertFalse(
            Settings::getBool('membership.require_location'),
            'Otherwise members are asked for their Nepal location twice.'
        );
    }

    public function test_the_addresses_section_round_trips_its_settings(): void
    {
        Livewire::test(MembershipSettings::class)
            ->set('addressEnabled', true)
            ->set('addressPermanentEnabled', true)
            ->set('addressPermanentRequired', true)
            ->set('addressPermanentDefaultCountry', 'NP')
            ->set('addressPermanentTypeIds', [$this->newRegistration->id])
            ->set('addressTemporaryEnabled', true)
            ->set('addressTemporaryRequired', false)
            ->set('addressTemporaryDefaultCountry', '')
            ->set('addressTemporaryTypeIds', [])
            ->call('save')
            ->assertHasNoErrors();

        $config = $this->config();

        $this->assertTrue($config->enabled());
        $this->assertContains('permanent', $config->kindsFor($this->newRegistration->id));
        $this->assertNotContains('permanent', $config->kindsFor($this->renewal->id));
        $this->assertContains('temporary', $config->kindsFor($this->renewal->id));
        $this->assertSame('NP', $config->defaultCountry('permanent'));
        $this->assertNull($config->defaultCountry('temporary'), 'A blank country must persist as null, not "".');

        // The saved membership-type list must survive a reload of the screen.
        Livewire::test(MembershipSettings::class)
            ->assertSet('addressEnabled', true)
            ->assertSet('addressPermanentTypeIds', [$this->newRegistration->id]);
    }

    public function test_an_unknown_membership_type_cannot_be_saved_into_the_type_list(): void
    {
        Livewire::test(MembershipSettings::class)
            ->set('addressEnabled', true)
            ->set('addressPermanentTypeIds', [999999])
            ->call('save')
            ->assertHasErrors('addressPermanentTypeIds.0');
    }
}
