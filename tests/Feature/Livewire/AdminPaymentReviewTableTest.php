<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Admin\Payments\PaymentReviewTable;
use App\Models\AdminUser;
use App\Models\Invoice;
use App\Models\MembershipRequest;
use App\Models\MembershipType;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Permission;
use App\Models\User;
use Database\Seeders\PaymentMethodSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class AdminPaymentReviewTableTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_approve_pending_payment(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(PaymentMethodSeeder::class);

        $admin = AdminUser::factory()->create(['is_active' => true]);
        $admin->permissions()->attach(Permission::where('name', 'payments.review')->value('id'));

        $memberUser = User::factory()->create();

        $membershipType = MembershipType::factory()->create(['default_renewal_charge' => 2500]);
        $request = MembershipRequest::factory()->create([
            'user_id' => $memberUser->id,
            'membership_type_id' => $membershipType->id,
        ]);

        $paymentMethod = PaymentMethod::firstOrFail();

        $invoice = $request->invoices()->create([
            'member_id' => null,
            'payment_method_id' => $paymentMethod->id,
            'amount_npr' => 2500,
            'status' => Invoice::STATUS_ISSUED,
            'invoice_type' => 'initial',
            'issued_at' => now(),
            'reference_no' => 'INV-2025-00001',
        ]);

        $payment = Payment::query()->create([
            'invoice_id' => $invoice->id,
            'payment_method_id' => $paymentMethod->id,
            'method' => Payment::METHOD_MANUAL_SLIP,
            'amount_npr' => $invoice->amount_npr,
            'status' => Payment::STATUS_PENDING_REVIEW,
            'review_channel' => 'manual',
            'submitted_by' => $memberUser->id,
            'submitted_at' => now(),
        ]);

        Livewire::actingAs($admin, 'admin')
            ->test(PaymentReviewTable::class)
            ->call('approve', $payment->id)
            ->assertHasNoErrors();

        $this->assertDatabaseHas('payments', [
            'id' => $payment->id,
            'status' => Payment::STATUS_SUCCEEDED,
        ]);

        $this->assertSame(Invoice::STATUS_PAID, $invoice->fresh()->status);
    }

    public function test_payment_review_renders_slip_preview_button(): void
    {
        Storage::fake('private');
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(PaymentMethodSeeder::class);

        $admin = AdminUser::factory()->create(['is_active' => true]);
        $admin->permissions()->attach(Permission::where('name', 'payments.review')->value('id'));

        $memberUser = User::factory()->create();
        $membershipType = MembershipType::factory()->create();
        $request = MembershipRequest::factory()->create([
            'user_id' => $memberUser->id,
            'membership_type_id' => $membershipType->id,
        ]);

        $paymentMethod = PaymentMethod::firstOrFail();

        $invoice = $request->invoices()->create([
            'member_id' => null,
            'payment_method_id' => $paymentMethod->id,
            'amount_npr' => 2500,
            'status' => Invoice::STATUS_ISSUED,
            'invoice_type' => 'initial',
            'issued_at' => now(),
            'reference_no' => 'INV-2025-00002',
        ]);

        Payment::query()->create([
            'invoice_id' => $invoice->id,
            'payment_method_id' => $paymentMethod->id,
            'method' => Payment::METHOD_MANUAL_SLIP,
            'amount_npr' => $invoice->amount_npr,
            'status' => Payment::STATUS_PENDING_REVIEW,
            'review_channel' => 'manual',
            'slip_path' => 'payments/slips/'.$invoice->id.'/test.pdf',
            'slip_original_name' => 'test.pdf',
            'slip_mime' => 'application/pdf',
            'slip_size' => 1234,
            'submitted_by' => $memberUser->id,
            'submitted_at' => now(),
        ]);

        Livewire::actingAs($admin, 'admin')
            ->test(PaymentReviewTable::class)
            ->assertSeeHtml('data-document-preview-trigger');
    }
}
