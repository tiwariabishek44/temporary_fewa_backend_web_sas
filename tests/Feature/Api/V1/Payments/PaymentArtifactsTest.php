<?php

namespace Tests\Feature\Api\V1\Payments;

use App\Models\File;
use App\Models\Invoice;
use App\Models\MembershipRequest;
use App\Models\MembershipType;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\User;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PaymentArtifactsTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_view_payment_history_and_download_artifacts(): void
    {
        Storage::fake('private');

        $user = User::factory()->create();
        $type = MembershipType::factory()->create([
            'default_renewal_charge' => 5000,
            'period_months' => 12,
        ]);

        $request = MembershipRequest::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $type->id,
            'status' => 'awaiting_payment',
        ]);

        $pdfPath = 'invoices/sample.pdf';
        Storage::disk('private')->put($pdfPath, 'PDF data');

        $pdfFile = File::factory()->create([
            'disk' => 'private',
            'path' => $pdfPath,
            'original_name' => 'invoice.pdf',
            'mime_type' => 'application/pdf',
            'size' => 1200,
            'scope' => 'private',
        ]);

        $method = PaymentMethod::query()->create([
            'code' => 'manual-slip',
            'driver' => PaymentMethod::DRIVER_MANUAL_SLIP,
            'name_en' => 'Manual Slip',
            'name_ne' => 'म्यानुअल स्लिप',
            'instructions_en' => 'Upload receipt.',
            'instructions_ne' => 'रसीद अपलोड गर्नुहोस्।',
            'is_active' => true,
            'is_default' => true,
            'sort_order' => 1,
        ]);

        $invoice = Invoice::query()->create([
            'membership_request_id' => $request->id,
            'amount_npr' => 5000,
            'status' => Invoice::STATUS_ISSUED,
            'invoice_type' => 'initial',
            'issued_at' => now(),
            'reference_no' => 'INV-2025-1001',
            'pdf_file_id' => $pdfFile->id,
            'payment_method_id' => $method->id,
        ]);

        $receiptPath = 'receipts/receipt.pdf';
        Storage::disk('private')->put($receiptPath, 'Receipt data');

        $receiptFile = File::factory()->create([
            'disk' => 'private',
            'path' => $receiptPath,
            'original_name' => 'receipt.pdf',
            'mime_type' => 'application/pdf',
            'size' => 800,
            'scope' => 'private',
        ]);

        $payment = Payment::query()->create([
            'invoice_id' => $invoice->id,
            'payment_method_id' => $method->id,
            'amount_npr' => 5000,
            'method' => Payment::METHOD_MANUAL_SLIP,
            'source' => Payment::SOURCE_MANUAL_SLIP,
            'status' => Payment::STATUS_PENDING_REVIEW,
            'submitted_at' => now()->subDay(),
            'submitted_by' => $user->id,
            'receipt_file_id' => $receiptFile->id,
        ]);

        $history = $this->actingAs($user, 'sanctum')->getJson('/api/v1/payments');

        $history->assertOk()
            ->assertJsonPath('data.items.0.id', $payment->id);

        $invoiceDownload = $this->actingAs($user, 'sanctum')
            ->getJson("/api/v1/invoices/{$invoice->id}/download");

        $invoiceDownload->assertOk()
            ->assertJsonPath('data.download.download_url', fn ($url) => ! empty($url));

        $invoiceUrl = $invoiceDownload->json('data.download.download_url');
        $invoiceDownloadResponse = $this->get($invoiceUrl);
        $invoiceDownloadResponse->assertOk();
        $this->assertStringContainsString('invoice.pdf', (string) $invoiceDownloadResponse->headers->get('content-disposition'));

        $receiptMeta = $this->actingAs($user, 'sanctum')
            ->getJson("/api/v1/payments/{$payment->id}/receipt");

        $receiptMeta->assertOk()
            ->assertJsonPath('data.receipt.download.download_url', fn ($url) => ! empty($url));

        $receiptUrl = $receiptMeta->json('data.receipt.download.download_url');

        $receiptDownloadResponse = $this->get($receiptUrl);
        $receiptDownloadResponse->assertOk();
        $this->assertStringContainsString('receipt.pdf', (string) $receiptDownloadResponse->headers->get('content-disposition'));
    }
}
