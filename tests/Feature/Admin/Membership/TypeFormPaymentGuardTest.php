<?php

namespace Tests\Feature\Admin\Membership;

use App\Livewire\Admin\MembershipTypes\TypeForm;
use App\Models\AdminUser;
use App\Models\AppSetting;
use App\Models\MembershipType;
use App\Models\Permission;
use App\Support\Settings\Settings;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Guards the invariant: editing a membership type while the `payments` module is
 * OFF must NEVER change payment_mode, registration_fee, or default_renewal_charge
 * from their stored values.
 *
 * When payments is disabled, the blade hides the Payment Mode / Registration fee /
 * Default renewal charge inputs (a single @if($paymentsModuleEnabled) block). The
 * matching wire-modeled properties therefore never bind from the UI, yet save()
 * previously validated + wrote them unconditionally — so any unrelated edit
 * (rename, toggle active) silently reset stored fee data to the property defaults
 * ('paid' / null / 0). Public Livewire properties are also attacker-controllable
 * input, so a payments-off tenant carrying default/bogus values on those props is a
 * real corruption surface. save() now guards the write (and the validation) behind
 * the same payments-enabled check the view uses.
 */
class TypeFormPaymentGuardTest extends TestCase
{
    use RefreshDatabase;

    private function actingAdminWithManagePermission(): AdminUser
    {
        $admin = AdminUser::factory()->create();

        $permission = Permission::query()->firstOrCreate(
            ['name' => 'membership.types.manage'],
            [
                'display_name' => 'Manage membership types',
                'group' => 'membership',
            ],
        );

        $admin->permissions()->syncWithoutDetaching([$permission->id]);

        session()->start();

        $this->actingAs($admin, 'admin');

        return $admin;
    }

    private function setPaymentsModule(bool $enabled): void
    {
        AppSetting::updateValue('modules.payments', ['value_bool' => $enabled]);
        Settings::flushCache();

        // Sanity: the toggle actually took effect for this request.
        $this->assertSame($enabled, Settings::isModuleEnabled('payments'));
    }

    public function test_editing_with_payments_off_never_touches_stored_fee_fields(): void
    {
        $this->setPaymentsModule(false);
        $this->actingAdminWithManagePermission();

        $type = MembershipType::factory()->create([
            'code_numeric' => '55',
            'name_en' => 'Original',
            'payment_mode' => 'free',
            'registration_fee' => 500.00,
            'default_renewal_charge' => 1200.00,
            'is_lifetime' => false,
        ]);

        // Edit an unrelated field. The payment props are forced to their (default /
        // bogus) values to model both the un-bound form AND attacker-supplied input:
        // the guard must refuse to persist ANY of them while payments is off.
        Livewire::test(TypeForm::class, ['membershipType' => $type])
            ->set('nameEn', 'Renamed')
            ->set('isActive', false)
            ->set('paymentMode', 'paid')
            ->set('registrationFee', null)
            ->set('defaultRenewalCharge', 0)
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('admin.membership.index', ['tab' => 'types']));

        $type->refresh();

        // The intentional, unrelated edits DID persist...
        $this->assertSame('Renamed', $type->name_en);
        $this->assertFalse((bool) $type->is_active);

        // ...but the three payment fields are UNCHANGED from their stored values.
        $this->assertSame('free', $type->payment_mode);
        $this->assertSame('500.00', (string) $type->registration_fee);
        $this->assertSame('1200.00', (string) $type->default_renewal_charge);
    }

    public function test_editing_with_payments_on_still_saves_fee_fields(): void
    {
        $this->setPaymentsModule(true);
        $this->actingAdminWithManagePermission();

        $type = MembershipType::factory()->create([
            'code_numeric' => '56',
            'name_en' => 'Paid Type',
            'payment_mode' => 'paid',
            'registration_fee' => 100.00,
            'default_renewal_charge' => 800.00,
            'is_lifetime' => false,
        ]);

        Livewire::test(TypeForm::class, ['membershipType' => $type])
            ->set('paymentMode', 'mixed')
            ->set('registrationFee', 250)
            ->set('defaultRenewalCharge', 900)
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('admin.membership.index', ['tab' => 'types']));

        $type->refresh();

        $this->assertSame('mixed', $type->payment_mode);
        $this->assertSame('250.00', (string) $type->registration_fee);
        $this->assertSame('900.00', (string) $type->default_renewal_charge);
    }

    public function test_editing_with_auto_renew_control_hidden_preserves_auto_renew_free(): void
    {
        // Payments ON, but payment_mode 'paid' → the "Auto-renew free" checkbox is
        // hidden (@if $paymentsModuleEnabled && paymentMode in [free, mixed]). The
        // fee guard does NOT cover this case (payments is on); only the compound
        // auto_renew_free guard does. Its wire-modeled property must not be able to
        // flip the stored value while the control is not rendered.
        $this->setPaymentsModule(true);
        $this->actingAdminWithManagePermission();

        $type = MembershipType::factory()->create([
            'code_numeric' => '57',
            'name_en' => 'Paid With AutoRenew',
            'payment_mode' => 'paid',
            'registration_fee' => 100.00,
            'default_renewal_charge' => 800.00,
            'is_lifetime' => false,
            'auto_renew_free' => true,
        ]);

        Livewire::test(TypeForm::class, ['membershipType' => $type])
            ->set('nameEn', 'Renamed Paid')
            ->set('autoRenewFree', false)
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('admin.membership.index', ['tab' => 'types']));

        $type->refresh();

        // The unrelated edit persisted...
        $this->assertSame('Renamed Paid', $type->name_en);
        // ...but the hidden auto-renew control did NOT overwrite the stored value.
        $this->assertTrue((bool) $type->auto_renew_free);
        // And the still-visible fee fields round-trip unchanged.
        $this->assertSame('paid', $type->payment_mode);
        $this->assertSame('800.00', (string) $type->default_renewal_charge);
    }
}
