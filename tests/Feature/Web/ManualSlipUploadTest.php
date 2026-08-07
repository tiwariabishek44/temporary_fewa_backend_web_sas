<?php

namespace Tests\Feature\Web;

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

class ManualSlipUploadTest extends TestCase
{
    use RefreshDatabase;

    public function test_member_can_submit_manual_payment_slip(): void
    {
        Storage::fake('private');
        $this->seed(PaymentMethodSeeder::class);

        $user = User::factory()->create();

        /** @var MembershipRequest $membershipRequest */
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
            'reference_no' => 'INV-TEST-00001',
        ]);

        $response = $this->actingAs($user, 'web')->post(route('membership.payments.manual-slip'), [
            'invoice_id' => $invoice->id,
            'slip' => UploadedFile::fake()->create('slip.pdf', 150, 'application/pdf'),
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('status');

        $this->assertDatabaseHas('payments', [
            'invoice_id' => $invoice->id,
            'submitted_by' => $user->id,
            'status' => Payment::STATUS_PENDING_REVIEW,
        ]);
    }
}
