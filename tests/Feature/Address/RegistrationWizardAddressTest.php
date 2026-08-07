<?php

namespace Tests\Feature\Address;

use App\Livewire\Public\RegistrationWizard;
use App\Models\AppSetting;
use App\Models\District;
use App\Models\LocalLevel;
use App\Models\MembershipRequest;
use App\Models\MembershipType;
use App\Models\Province;
use App\Models\RegistrationField;
use App\Support\Settings\Settings;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * The public registration wizard, end-to-end, WITH address capture enabled.
 *
 * This is where the whole engine meets the one surface that matters most: the
 * public form a diaspora member actually fills in. It proves the additive
 * contract holds — a member registers with a Nepal permanent address AND a
 * foreign temporary one, both land as `addresses` rows, the choropleth triple is
 * derived from the permanent one, and a blank REQUIRED address stops the submit
 * dead (no orphan User, no MembershipRequest).
 *
 * The mirror-image proof — that a tenant which never enables the setting sees a
 * byte-identical wizard — is TenantIsolationTest (the merge gate).
 */
class RegistrationWizardAddressTest extends TestCase
{
    use RefreshDatabase;

    private MembershipType $newRegistration;

    private MembershipType $renewal;

    private Province $lumbini;

    private District $rolpa;

    private LocalLevel $rolpaMun;

    protected function setUp(): void
    {
        parent::setUp();

        $this->newRegistration = MembershipType::factory()->create([
            'is_active' => true, 'payment_mode' => 'free', 'default_renewal_charge' => 0,
            'name_en' => 'New Registration', 'name_ne' => 'नयाँ दर्ता',
        ]);
        $this->renewal = MembershipType::factory()->create([
            'is_active' => true, 'payment_mode' => 'free', 'default_renewal_charge' => 0,
            'name_en' => 'Renewal', 'name_ne' => 'नवीकरण',
        ]);

        $this->lumbini = Province::create(['name_en' => 'Lumbini', 'name_ne' => 'लुम्बिनी', 'is_active' => true]);
        $this->rolpa = District::create([
            'province_id' => $this->lumbini->id, 'name_en' => 'Rolpa', 'name_ne' => 'रोल्पा', 'is_active' => true,
        ]);
        $this->rolpaMun = LocalLevel::create([
            'district_id' => $this->rolpa->id, 'name_en' => 'Rolpa Municipality', 'name_ne' => 'रोल्पा नगरपालिका',
            'is_active' => true,
        ]);
    }

    /** Rolpali's real configuration: permanent on New Registration only, temporary on both. */
    private function enableAddressCapture(): void
    {
        AppSetting::updateValue('membership.address.enabled', ['value_bool' => true]);
        AppSetting::updateValue('membership.address.permanent.membership_type_ids', ['value_json' => [$this->newRegistration->id]]);
        AppSetting::updateValue('membership.address.temporary.membership_type_ids', ['value_json' => []]);
        Settings::flushCache();
    }

    public function test_a_member_registers_with_a_nepal_permanent_and_a_qatar_temporary_address(): void
    {
        $this->enableAddressCapture();

        Livewire::test(RegistrationWizard::class)
            ->set('membershipTypeId', $this->newRegistration->id)->call('selectType')
            ->set('name', 'Ram Bahadur')->set('email', 'ram@example.com')
            ->set('phone', '9800000001')->set('password', 'secret123')
            ->call('saveAccount')
            ->assertSet('currentStep', 3, 'Address capture makes the details step visible even with no dynamic fields.')
            ->set('addresses.permanent.country_code', 'NP')
            ->set('addresses.permanent.province_id', $this->lumbini->id)
            ->set('addresses.permanent.district_id', $this->rolpa->id)
            ->set('addresses.permanent.local_level_id', $this->rolpaMun->id)
            ->set('addresses.permanent.ward', 7)
            ->set('addresses.temporary.country_code', 'QA')
            ->set('addresses.temporary.locality', 'Doha')
            ->call('saveFields')
            ->set('acceptTerms', true)->call('submit')
            ->assertHasNoErrors();

        $request = MembershipRequest::query()->firstOrFail();

        $this->assertSame('NP', $request->permanentAddress?->country_code);
        $this->assertSame('QA', $request->temporaryAddress?->country_code);
        $this->assertSame(
            'Ward 7, Rolpa Municipality, Rolpa, Lumbini, Nepal',
            $request->permanentAddress?->formatted
        );
        $this->assertSame('Doha, Qatar', $request->temporaryAddress?->formatted);

        // The choropleth triple is DERIVED from the permanent address (spec §6).
        $this->assertSame($this->rolpa->id, $request->district_id, 'FK triple derived from the permanent address.');

        // …and dual-written for the ID card (spec §5).
        $this->assertSame(
            'Ward 7, Rolpa Municipality, Rolpa, Lumbini, Nepal',
            $request->custom_field_values['permanent_address'] ?? null
        );
        $this->assertSame('Doha, Qatar', $request->custom_field_values['temporary_address'] ?? null);
    }

    public function test_a_blank_required_permanent_address_blocks_the_submit_entirely(): void
    {
        $this->enableAddressCapture();

        Livewire::test(RegistrationWizard::class)
            ->set('membershipTypeId', $this->newRegistration->id)->call('selectType')
            ->set('name', 'Sita Rana')->set('email', 'sita@example.com')
            ->set('phone', '9800000002')->set('password', 'secret123')
            ->call('saveAccount')
            ->assertSet('currentStep', 3)
            // Permanent is REQUIRED and left blank; only a temporary is filled.
            ->set('addresses.temporary.country_code', 'QA')
            ->set('addresses.temporary.locality', 'Doha')
            ->call('saveFields')
            ->assertHasErrors('addresses.permanent.province_id')
            ->assertSet('currentStep', 3, 'A blank required address must not let the wizard advance.');

        // No account, no request — the submit never happened.
        $this->assertSame(0, MembershipRequest::query()->count());
        $this->assertDatabaseMissing('users', ['email' => 'sita@example.com']);
    }

    /**
     * Renewal deliberately does NOT collect a permanent address (spec §4) — a
     * renewing member's permanent address is already on file. Only the temporary
     * one is asked for, and a member can complete the wizard without a permanent.
     */
    public function test_renewal_does_not_demand_a_permanent_address(): void
    {
        $this->enableAddressCapture();

        Livewire::test(RegistrationWizard::class)
            ->set('membershipTypeId', $this->renewal->id)->call('selectType')
            ->set('name', 'Hari Thapa')->set('email', 'hari@example.com')
            ->set('phone', '9800000003')->set('password', 'secret123')
            ->call('saveAccount')
            ->assertSet('currentStep', 3)
            ->set('addresses.temporary.country_code', 'QA')
            ->set('addresses.temporary.locality', 'Doha')
            ->call('saveFields')
            ->set('acceptTerms', true)->call('submit')
            ->assertHasNoErrors();

        $request = MembershipRequest::query()->firstOrFail();

        $this->assertNull($request->permanentAddress, 'Renewal must not collect a permanent address.');
        $this->assertSame('QA', $request->temporaryAddress?->country_code);
    }

    // --- WHERE the address renders (the "index is mismatch" fix) ---------------

    /**
     * Rolpali's real field set: a father's name, the two legacy free-text address
     * fields, and a citizenship number — the address sitting in the MIDDLE of the
     * tenant's own sequence, which is exactly what made the bug visible.
     *
     * @return array<string, \App\Models\RegistrationField>
     */
    private function rolpaliFields(): array
    {
        $made = [];

        foreach ([
            ['code' => 'father_name', 'label_en' => "Father's Name", 'order_index' => 1],
            ['code' => 'permanent_address', 'label_en' => 'Permanent Address', 'order_index' => 2],
            ['code' => 'temporary_address', 'label_en' => 'Temporary Address', 'order_index' => 3],
            ['code' => 'citizenship_no', 'label_en' => 'Citizenship No', 'order_index' => 4],
        ] as $field) {
            $made[$field['code']] = RegistrationField::create([
                'code' => $field['code'],
                'field_type' => 'text',
                'label_en' => $field['label_en'],
                'label_ne' => $field['label_en'],
                'order_index' => $field['order_index'],
                'for_membership_type_ids' => [$this->newRegistration->id, $this->renewal->id],
                'is_active' => true,
            ]);
        }

        return $made;
    }

    /** The rendered sequence of address pickers and dynamic fields, in DOM order. */
    private function renderedSequence(string $html): array
    {
        preg_match_all(
            '/data-address-picker="(\w+)"|wire:model[^=]*="fieldValues\.(\w+)"/',
            $html,
            $matches,
            PREG_SET_ORDER
        );

        $sequence = [];

        foreach ($matches as $match) {
            $item = ($match[1] ?? '') !== '' ? 'address:'.$match[1] : 'field:'.$match[2];

            // A field with several bound controls (or a re-rendered picker) must not
            // appear twice in the sequence.
            if (end($sequence) !== $item && ! in_array($item, $sequence, true)) {
                $sequence[] = $item;
            }
        }

        return $sequence;
    }

    private function detailsStepHtml(MembershipType $type): string
    {
        return Livewire::test(RegistrationWizard::class)
            ->set('membershipTypeId', $type->id)->call('selectType')
            ->set('name', 'Ram Bahadur')->set('email', 'ram@example.com')
            ->set('phone', '9800000001')->set('password', 'secret123')
            ->call('saveAccount')
            ->html();
    }

    /**
     * THE BUG THE OWNER REPORTED ("index is mismatch"): the address block was a slab
     * rendered ABOVE the tenant's dynamic fields, so the wizard asked a member for
     * their country before it asked their father's name. The address is not a preamble
     * to the form — it is a field IN it, and the tenant already said where.
     *
     * Each kind now anchors on the `order_index` of the legacy address registration
     * field it supersedes, so the picker lands exactly where the tenant put the
     * address: after बुबाको नाम, before the citizenship number.
     */
    public function test_the_address_renders_in_the_tenants_own_order_not_hoisted_above_everything(): void
    {
        $this->rolpaliFields();
        $this->enableAddressCapture();

        $sequence = $this->renderedSequence($this->detailsStepHtml($this->newRegistration));

        $this->assertSame(
            [
                'field:father_name',
                'address:permanent',
                'field:permanent_address',
                'address:temporary',
                'field:temporary_address',
                'field:citizenship_no',
            ],
            $sequence,
            'The picker sits at its legacy field\'s order_index — NOT above the whole form.'
        );

        // The regression, stated as the owner would: the address is no longer first.
        $this->assertNotSame('address:permanent', $sequence[0], 'The address must not be hoisted above the form.');
        $this->assertLessThan(
            array_search('address:permanent', $sequence, true),
            array_search('field:father_name', $sequence, true),
            "बुबाको नाम comes before the address, because the tenant ordered it that way."
        );
    }

    /**
     * THE FORWARD-COMPATIBILITY GUARD, and the reason addressOrderIndex() reads the
     * `registration_fields` table rather than the ACTIVE field list.
     *
     * The legacy free-text address field is a duplicate of the picker (the member is
     * asked the same thing twice; AddressService then overwrites what they typed), so
     * the correct remedy is for the tenant to DEACTIVATE it. The moment they do, it
     * leaves activeFieldsForMembershipType() — and an anchor that searched only that
     * list would drop the picker to the BOTTOM of the form, silently undoing the very
     * fix above at the exact moment the duplicate is cleaned up.
     *
     * The tenant's stated position for the address does not stop being their stated
     * position because they stopped asking for it as free text.
     */
    public function test_the_address_keeps_its_slot_when_the_superseded_legacy_field_is_deactivated(): void
    {
        $fields = $this->rolpaliFields();
        $this->enableAddressCapture();

        // Exactly what the fix for the duplicate would do: switch the free-text
        // address fields off and let the picker (+ the dual-write) stand alone.
        $fields['permanent_address']->update(['is_active' => false]);
        $fields['temporary_address']->update(['is_active' => false]);

        $sequence = $this->renderedSequence($this->detailsStepHtml($this->newRegistration));

        $this->assertSame(
            [
                'field:father_name',
                'address:permanent',
                'address:temporary',
                'field:citizenship_no',
            ],
            $sequence,
            'With the duplicate gone the picker inherits its slot exactly — not the end of the form.'
        );
    }

    /** No legacy address field at all ⇒ the picker goes LAST. Never first. */
    public function test_a_tenant_with_no_legacy_address_field_gets_the_picker_after_its_fields(): void
    {
        RegistrationField::create([
            'code' => 'father_name', 'field_type' => 'text',
            'label_en' => "Father's Name", 'label_ne' => "Father's Name",
            'order_index' => 1, 'for_membership_type_ids' => [$this->newRegistration->id], 'is_active' => true,
        ]);

        $this->enableAddressCapture();

        $sequence = $this->renderedSequence($this->detailsStepHtml($this->newRegistration));

        $this->assertSame(['field:father_name', 'address:permanent', 'address:temporary'], $sequence);
    }

    /**
     * A crafted district from the wrong province must be rejected by the hierarchy
     * guard even though `exists:districts,id` would accept it — the choropleth
     * would otherwise place the member on a district they never chose.
     */
    public function test_a_district_from_the_wrong_province_is_rejected(): void
    {
        $this->enableAddressCapture();

        $bagmati = Province::create(['name_en' => 'Bagmati', 'name_ne' => 'बागमती', 'is_active' => true]);

        Livewire::test(RegistrationWizard::class)
            ->set('membershipTypeId', $this->newRegistration->id)->call('selectType')
            ->set('name', 'Gita KC')->set('email', 'gita@example.com')
            ->set('phone', '9800000004')->set('password', 'secret123')
            ->call('saveAccount')
            ->set('addresses.permanent.country_code', 'NP')
            ->set('addresses.permanent.province_id', $bagmati->id)
            // Rolpa belongs to Lumbini, not Bagmati — set directly to skip the reset hook.
            ->set('addresses.permanent.district_id', $this->rolpa->id)
            ->call('saveFields')
            ->assertHasErrors('addresses.permanent.district_id');

        $this->assertSame(0, MembershipRequest::query()->count());
    }
}
