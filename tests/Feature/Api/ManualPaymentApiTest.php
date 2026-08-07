<?php

namespace Tests\Feature\Api;

use App\Models\File;
use App\Models\Invoice;
use App\Models\MembershipRequest;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\User;
use Database\Seeders\PaymentMethodSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class ManualPaymentApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_member_submits_manual_payment_via_api(): void
    {
        Storage::fake('private');
        $this->seed(PaymentMethodSeeder::class);

        $user = User::factory()->create();

        $membershipRequest = MembershipRequest::factory()->create([
            'user_id' => $user->id,
            'status' => 'awaiting_payment',
        ]);

        $method = PaymentMethod::query()->firstOrFail();

        $invoice = Invoice::query()->create([
            'membership_request_id' => $membershipRequest->id,
            'member_id' => null,
            'payment_method_id' => $method->id,
            'amount_npr' => 1500,
            'status' => Invoice::STATUS_ISSUED,
            'invoice_type' => 'initial',
            'issued_at' => now(),
            'reference_no' => 'INV-API-00001',
        ]);

        $uploadResponse = $this->actingAs($user, 'sanctum')->post('/api/v1/files', [
            'file' => UploadedFile::fake()->create('slip.pdf', 200, 'application/pdf'),
        ]);

        $uploadResponse->assertCreated();
        $fileId = $uploadResponse->json('data.file.id');

        $paymentResponse = $this->actingAs($user, 'sanctum')->postJson('/api/v1/payments', [
            'invoice_id' => $invoice->id,
            'slip_file_id' => $fileId,
        ]);

        $paymentResponse->assertCreated()
            ->assertJsonPath('data.payment.status', Payment::STATUS_PENDING_REVIEW);

        $this->assertDatabaseHas('payments', [
            'invoice_id' => $invoice->id,
            'slip_file_id' => $fileId,
            'submitted_by' => $user->id,
            'status' => Payment::STATUS_PENDING_REVIEW,
        ]);
    }

    public function test_member_cannot_submit_another_users_slip_file(): void
    {
        // Owner-scope: a private slip file owned by a DIFFERENT user must be
        // rejected even for the member's own payable invoice.
        Storage::fake('private');
        $this->seed(PaymentMethodSeeder::class);

        $user = User::factory()->create();
        $stranger = User::factory()->create();

        $membershipRequest = MembershipRequest::factory()->create([
            'user_id' => $user->id,
            'status' => 'awaiting_payment',
        ]);

        $method = PaymentMethod::query()->firstOrFail();

        $invoice = Invoice::query()->create([
            'membership_request_id' => $membershipRequest->id,
            'member_id' => null,
            'payment_method_id' => $method->id,
            'amount_npr' => 1500,
            'status' => Invoice::STATUS_ISSUED,
            'invoice_type' => 'initial',
            'issued_at' => now(),
            'reference_no' => 'INV-API-00002',
        ]);

        // A private slip file owned by the stranger (not the paying member).
        $strangerFile = File::factory()->create([
            'scope' => 'private',
            'collection' => 'payment_slip',
            'owner_user_id' => $stranger->id,
            'disk' => 'private',
            'path' => 'payments/slips/'.uniqid('stranger_').'.pdf',
            'mime_type' => 'application/pdf',
        ]);

        $response = $this->actingAs($user, 'sanctum')->postJson('/api/v1/payments', [
            'invoice_id' => $invoice->id,
            'slip_file_id' => $strangerFile->id,
        ]);

        $response->assertStatus(422);
        $this->assertDatabaseMissing('payments', ['invoice_id' => $invoice->id]);
    }
}
