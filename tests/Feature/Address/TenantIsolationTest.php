<?php

namespace Tests\Feature\Address;

use App\Livewire\Public\RegistrationWizard;
use App\Models\Address;
use App\Models\MembershipRequest;
use App\Models\MembershipType;
use App\Support\Address\AddressConfig;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * THE MERGE GATE.
 *
 * The owner's requirement, verbatim: "for now only Rolpali needs country-level
 * address." This test proves that holds STRUCTURALLY, not by convention. A tenant
 * that never writes the `membership.address.*` settings — which is all 27 others —
 * renders its registration wizard byte-identical to today and cannot be dragged
 * into the new code path by any input.
 *
 * Isolation here is NOT a second tenant with the flag off: this worktree's test DB
 * IS a tenant that never enabled the feature. The default `enabled => false` is the
 * whole mechanism — there is no `only_tenants` array, no sector gate, no `rolpali`
 * string. If this test fails, the feature is leaking into 27 other tenants. STOP
 * and report — do NOT adjust the test to make it pass.
 */
class TenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    private function freeType(): MembershipType
    {
        return MembershipType::factory()->create([
            'is_active' => true, 'payment_mode' => 'free', 'default_renewal_charge' => 0,
        ]);
    }

    /** The gate. */
    public function test_a_tenant_without_the_setting_sees_no_change_whatsoever(): void
    {
        // Not one AppSetting row is written — this is the resting state of every
        // tenant that has not opted in.
        $this->assertFalse(
            app(AddressConfig::class)->enabled(),
            'Absent config MUST mean byte-identical current behaviour for all 28 tenants.'
        );

        $type = $this->freeType();

        // A membership type with NO dynamic fields. Today, saveAccount skips the
        // (empty) details step and lands straight on review (step 5). If address
        // capture leaked in, hasDetailsStep() would be true and the wizard would
        // stop on step 3 to render an address form.
        $component = Livewire::test(RegistrationWizard::class)
            ->set('membershipTypeId', $type->id)->call('selectType')
            ->set('name', 'Untouched Tenant')->set('email', 'plain@example.com')
            ->set('phone', '9811111111')->set('password', 'secret123')
            ->call('saveAccount')
            ->assertSet('currentStep', 5, 'No details step exists without address capture or dynamic fields — behaviour is unchanged.');

        // And not a shred of the picker is in the rendered wizard.
        $html = $component->html();
        $this->assertStringNotContainsString('data-address-picker', $html);
        $this->assertStringNotContainsString('Permanent Address', $html);
        $this->assertStringNotContainsString('Select a country', $html);

        // No member-level column was added; the FK triple stays the only member
        // location the choropleth reads.
        $this->assertFalse(
            Schema::hasColumn('members', 'country_code'),
            'No column was added to members. The FK triple is the only member-level location.'
        );
    }

    /**
     * The write path is inert too, not merely the render path. Even a CRAFTED
     * request that sets address properties on a disabled tenant creates no
     * `addresses` row — the gate lives in the trait's enabled() check, which no
     * client input can flip.
     */
    public function test_a_crafted_address_payload_is_ignored_when_the_feature_is_off(): void
    {
        $type = $this->freeType();

        Livewire::test(RegistrationWizard::class)
            ->set('membershipTypeId', $type->id)->call('selectType')
            ->set('name', 'Crafted Payload')->set('email', 'crafted@example.com')
            ->set('phone', '9822222222')->set('password', 'secret123')
            ->call('saveAccount')
            // Inject address answers a disabled tenant should never honour.
            ->set('addresses.permanent.country_code', 'NP')
            ->set('addresses.permanent.address_line1', 'Injected')
            ->set('acceptTerms', true)->call('submit')
            ->assertHasNoErrors();

        $request = MembershipRequest::query()->firstOrFail();

        $this->assertSame(0, Address::query()->count(), 'A disabled tenant must never write an addresses row.');
        $this->assertNull($request->permanentAddress);
        $this->assertArrayNotHasKey('permanent_address', $request->custom_field_values ?? []);
    }

    /** The config helpers all short-circuit to "nothing" while the master gate is off. */
    public function test_the_config_collects_nothing_while_disabled(): void
    {
        $type = $this->freeType();

        $config = app(AddressConfig::class);

        $this->assertSame([], $config->kindsFor($type->id));
        $this->assertSame([], $config->kindsFor(null));
        $this->assertFalse($config->isRequired('permanent'));
        $this->assertFalse($config->kindEnabled('temporary'));
    }
}
