<?php

namespace Tests\Feature\Api\V1;

use App\Models\Invoice;
use App\Models\MembershipRequest;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\User;
use Database\Seeders\PaymentMethodSeeder;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class InvoiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_member_can_list_invoices(): void
    {
        $this->seed(PaymentMethodSeeder::class);

        $user = User::factory()->create();
        $membershipRequest = MembershipRequest::factory()->create([
            'user_id' => $user->id,
        ]);

        $method = PaymentMethod::query()->firstOrFail();

        Invoice::query()->create([
            'membership_request_id' => $membershipRequest->id,
            'member_id' => null,
            'payment_method_id' => $method->id,
            'amount_npr' => 2500,
            'status' => Invoice::STATUS_ISSUED,
            'invoice_type' => 'initial',
            'issued_at' => now(),
            'reference_no' => 'INV-API-00001',
        ]);

        $response = $this->actingAs($user, 'sanctum')->getJson('/api/v1/invoices');

        $response->assertOk()
            ->assertJsonPath('data.items.0.reference', 'INV-API-00001');
    }

    public function test_member_can_submit_manual_payment_via_api(): void
    {
        Storage::fake('private');
        $this->seed(PaymentMethodSeeder::class);

        $user = User::factory()->create();
        $membershipRequest = MembershipRequest::factory()->create([
            'user_id' => $user->id,
        ]);
        $method = PaymentMethod::query()->firstOrFail();

        $invoice = Invoice::query()->create([
            'membership_request_id' => $membershipRequest->id,
            'member_id' => null,
            'payment_method_id' => $method->id,
            'amount_npr' => 3000,
            'status' => Invoice::STATUS_ISSUED,
            'invoice_type' => 'initial',
            'issued_at' => now(),
            'reference_no' => 'INV-API-00002',
        ]);

        $response = $this->actingAs($user, 'sanctum')->post('/api/v1/payments', [
            'invoice_id' => $invoice->id,
            'file' => UploadedFile::fake()->create('slip.pdf', 120, 'application/pdf'),
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.payment.status', Payment::STATUS_PENDING_REVIEW);

        $this->assertDatabaseHas('payments', [
            'invoice_id' => $invoice->id,
            'submitted_by' => $user->id,
        ]);
    }
}
