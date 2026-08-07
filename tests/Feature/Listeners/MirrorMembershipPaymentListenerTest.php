<?php

namespace Tests\Feature\Listeners;

use App\Events\PaymentReversed;
use App\Events\PaymentSucceeded;
use App\Models\AccountingCategory;
use App\Models\AccountingTransaction;
use App\Models\AppSetting;
use App\Models\Invoice;
use App\Models\MembershipRequest;
use App\Models\MembershipType;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\User;
use App\Support\Settings\Settings;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class MirrorMembershipPaymentListenerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['queue.default' => 'sync']);
        Settings::flushCache();

        // Auto-discovery is environment-conditional in PHPUnit; subscribe the
        // listener explicitly so the test exercises the wiring without
        // depending on cached event maps.
        app('events')->subscribe(\App\Listeners\Accounting\MirrorMembershipPaymentListener::class);
    }

    private function ensureModuleEnabled(): void
    {
        AppSetting::updateValue('modules.accounting', ['value_bool' => true]);
        Settings::flushCache();
    }

    private function makePayment(): Payment
    {
        $user = User::factory()->create(['is_member' => true]);
        $pm = PaymentMethod::create([
            'code' => 'm_'.uniqid(),
            'driver' => PaymentMethod::DRIVER_MANUAL_SLIP,
            'name_en' => 'Manual',
            'is_active' => true,
            'sort_order' => 1,
        ]);
        $type = MembershipType::factory()->create();
        $request = MembershipRequest::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $type->id,
        ]);
        $invoice = Invoice::create([
            'membership_request_id' => $request->id,
            'payment_method_id' => $pm->id,
            'amount_npr' => 800,
            'status' => Invoice::STATUS_PAID,
            'invoice_type' => 'initial',
            'issued_at' => now(),
            'paid_at' => now(),
            'reference_no' => 'INV-LST-'.uniqid(),
        ]);

        return Payment::create([
            'invoice_id' => $invoice->id,
            'payment_method_id' => $pm->id,
            'method' => Payment::METHOD_ADMIN_OVERRIDE,
            'source' => Payment::SOURCE_ADMIN_OVERRIDE,
            'amount_npr' => 800,
            'status' => Payment::STATUS_SUCCEEDED,
            'submitted_by' => $user->id,
            'submitted_at' => now()->subDay(),
            'reviewed_at' => now(),
        ]);
    }

    public function test_listener_mirrors_on_payment_succeeded(): void
    {
        $this->ensureModuleEnabled();
        AccountingCategory::factory()->membershipIncome()->create();
        $payment = $this->makePayment();

        event(new PaymentSucceeded($payment));

        $this->assertSame(1, AccountingTransaction::query()->mirrored()->count());
    }

    public function test_listener_voids_on_payment_reversed(): void
    {
        $this->ensureModuleEnabled();
        AccountingCategory::factory()->membershipIncome()->create();
        $payment = $this->makePayment();

        event(new PaymentSucceeded($payment));
        event(new PaymentReversed($payment));

        $mirror = AccountingTransaction::query()->mirrored()->first();
        $this->assertNotNull($mirror);
        $this->assertNotNull($mirror->voided_at);
    }

    public function test_listener_skips_when_module_disabled(): void
    {
        // Module not installed (no app_settings.modules.accounting row).
        AppSetting::updateValue('modules.accounting', ['value_bool' => false]);
        Settings::flushCache();
        AccountingCategory::factory()->membershipIncome()->create();
        $payment = $this->makePayment();

        event(new PaymentSucceeded($payment));

        $this->assertSame(0, AccountingTransaction::query()->mirrored()->count());
    }

    public function test_listener_skips_when_include_membership_income_disabled(): void
    {
        $this->ensureModuleEnabled();
        AppSetting::updateValue('accounting.include_membership_income', ['value_bool' => false]);
        Settings::flushCache();
        AccountingCategory::factory()->membershipIncome()->create();
        $payment = $this->makePayment();

        event(new PaymentSucceeded($payment));

        $this->assertSame(0, AccountingTransaction::query()->mirrored()->count());
    }

    public function test_listener_is_idempotent(): void
    {
        $this->ensureModuleEnabled();
        AccountingCategory::factory()->membershipIncome()->create();
        $payment = $this->makePayment();

        event(new PaymentSucceeded($payment));
        event(new PaymentSucceeded($payment));
        event(new PaymentSucceeded($payment));

        $this->assertSame(1, AccountingTransaction::query()->mirrored()->count());
    }
}
