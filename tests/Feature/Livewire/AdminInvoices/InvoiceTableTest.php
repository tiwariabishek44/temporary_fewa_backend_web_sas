<?php

namespace Tests\Feature\Livewire\AdminInvoices;

use App\Livewire\Admin\Invoices\InvoiceTable;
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

class InvoiceTableTest extends TestCase
{
    use RefreshDatabase;

    public function test_invoice_detail_renders_slip_modal_trigger(): void
    {
        Storage::fake('private');
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(PaymentMethodSeeder::class);

        $admin = AdminUser::factory()->create(['is_active' => true]);
        $admin->permissions()->attach(Permission::where('name', 'invoices.view')->value('id'));

        $member = User::factory()->create();
        $membershipType = MembershipType::factory()->create();
        $request = MembershipRequest::factory()->create([
            'user_id' => $member->id,
            'membership_type_id' => $membershipType->id,
        ]);

        $paymentMethod = PaymentMethod::firstOrFail();

        $invoice = $request->invoices()->create([
            'member_id' => null,
            'payment_method_id' => $paymentMethod->id,
            'amount_npr' => 1800,
            'status' => Invoice::STATUS_ISSUED,
            'invoice_type' => 'initial',
            'issued_at' => now(),
            'reference_no' => 'INV-2025-00010',
        ]);

        Payment::query()->create([
            'invoice_id' => $invoice->id,
            'payment_method_id' => $paymentMethod->id,
            'method' => Payment::METHOD_MANUAL_SLIP,
            'amount_npr' => $invoice->amount_npr,
            'status' => Payment::STATUS_PENDING_REVIEW,
            'review_channel' => 'manual',
            'slip_path' => 'payments/slips/'.$invoice->id.'/invoice.pdf',
            'slip_original_name' => 'invoice.pdf',
            'slip_mime' => 'application/pdf',
            'slip_size' => 512,
            'submitted_by' => $member->id,
            'submitted_at' => now(),
        ]);

        Livewire::actingAs($admin, 'admin')
            ->test(InvoiceTable::class)
            ->set('openInvoiceId', $invoice->id)
            ->assertSeeHtml('data-document-preview-trigger');
    }
}
