<?php

namespace Tests\Feature\Web;

use App\Livewire\Public\RegistrationWizard;
use App\Models\AppSetting;
use App\Models\MembershipRequest;
use App\Models\MembershipType;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\PaymentMethodAccount;
use App\Support\Settings\Settings;
use Illuminate\Http\Testing\File;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * WS2 — Optional payment slip ("pay later / pay in person").
 *
 * A paid membership type still creates the request (pending_review /
 * payment_status pending) BEFORE the payment step. The slip upload is therefore
 * optional: an applicant may submit the slip step WITHOUT a slip and finish on
 * the confirmation page, leaving the request awaiting payment for an admin to
 * reconcile in person. Submitting WITH a slip still records a pending Payment as
 * before. The eSewa branch is untouched.
 */
class RegistrationWizardOptionalSlipTest extends TestCase
{
    use RefreshDatabase;

    private function enablePayments(): void
    {
        AppSetting::query()->updateOrCreate(['key' => 'modules.payments'], ['value_bool' => true]);
        AppSetting::query()->updateOrCreate(['key' => 'membership.requires_payment'], ['value_bool' => true]);
        Settings::flushCache();
    }

    private function makeManualSlipMethod(): PaymentMethod
    {
        $method = PaymentMethod::query()->create([
            'code' => 'bank',
            'driver' => PaymentMethod::DRIVER_MANUAL_SLIP,
            'name_en' => 'Bank Transfer',
            'name_ne' => 'बैंक',
            'is_active' => true,
            'is_default' => true,
            'sort_order' => 1,
        ]);

        PaymentMethodAccount::query()->create([
            'payment_method_id' => $method->id,
            'label' => 'Main Account',
            'account_name_en' => 'Org Account',
            'account_number' => '0123456789',
            'bank_name_en' => 'Test Bank',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        return $method;
    }

    private function paidTypeAtPaymentStep(string $email): array
    {
        $this->enablePayments();
        $type = MembershipType::factory()->create([
            'is_active' => true,
            'payment_mode' => 'paid',
            'default_renewal_charge' => 1500,
        ]);

        $component = Livewire::test(RegistrationWizard::class)
            ->set('membershipTypeId', $type->id)->call('selectType')
            ->set('name', 'Jane Doe')->set('email', $email)->set('phone', '9800000000')
            ->set('password', 'secret123')->call('saveAccount')
            ->assertSet('currentStep', 5)
            ->set('acceptTerms', true)
            ->call('submit')
            ->assertHasNoErrors()
            ->assertSet('currentStep', 6);

        return [$type, $component];
    }

    public function test_submitting_the_slip_step_with_no_slip_succeeds_and_request_stays_pending(): void
    {
        Storage::fake('private');
        $this->makeManualSlipMethod();
        [, $component] = $this->paidTypeAtPaymentStep('jane.noslip@example.com');

        $invoiceId = $component->get('invoiceId');

        // No slip set — submitting "pay later" must still finish cleanly.
        $component
            ->call('payWithSlip')
            ->assertHasNoErrors()
            ->assertRedirect(route('register.submitted'));

        // The request was created before the payment step and remains awaiting payment.
        $request = MembershipRequest::where('email', 'jane.noslip@example.com')->firstOrFail();
        $this->assertSame('pending_review', $request->status);
        $this->assertSame('pending', $request->payment_status);

        // No Payment record is created when no slip is submitted.
        $this->assertDatabaseMissing('payments', [
            'invoice_id' => $invoiceId,
        ]);
    }

    public function test_submitting_the_slip_step_with_a_slip_still_records_a_pending_payment(): void
    {
        Storage::fake('private');
        $this->makeManualSlipMethod();
        [, $component] = $this->paidTypeAtPaymentStep('jane.withslip@example.com');

        $invoiceId = $component->get('invoiceId');
        $this->assertNotNull($invoiceId);

        $component
            ->set('paymentSlip', File::image('slip.jpg'))
            ->call('payWithSlip')
            ->assertHasNoErrors()
            ->assertRedirect(route('register.submitted'));

        $this->assertDatabaseHas('payments', [
            'invoice_id' => $invoiceId,
            'status' => Payment::STATUS_PENDING_REVIEW,
            'source' => Payment::SOURCE_MANUAL_SLIP,
        ]);
    }
}
