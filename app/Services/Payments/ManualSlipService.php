<?php

namespace App\Services\Payments;

use App\Events\PaymentReceived;
use App\Events\PaymentSucceeded;
use App\Models\AdminUser;
use App\Models\File;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\PaymentMethodAccount;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class ManualSlipService
{
    public function __construct(private readonly InvoiceService $invoiceService) {}

    public function submitSlip(Invoice $invoice, UploadedFile|File $file, int $userId, ?PaymentMethodAccount $account = null): Payment
    {
        $invoice->loadMissing('paymentMethod');

        if ($invoice->status !== Invoice::STATUS_ISSUED) {
            throw ValidationException::withMessages([
                'invoice' => __('The invoice is not currently accepting manual payments.'),
            ]);
        }

        $existingPending = $invoice->payments()
            ->where('status', Payment::STATUS_PENDING_REVIEW)
            ->exists();

        if ($existingPending) {
            throw ValidationException::withMessages([
                'invoice' => __('A slip is already pending review for this invoice.'),
            ]);
        }

        if ($file instanceof UploadedFile) {
            $diskName = 'private';
            $disk = Storage::disk($diskName);
            $directory = 'payments/slips/'.$invoice->id;
            $disk->makeDirectory($directory);

            $filename = uniqid('slip_', true).'.'.$file->getClientOriginalExtension();
            $path = $disk->putFileAs($directory, $file, $filename);

            $fileModel = File::query()->create([
                'disk' => $diskName,
                'path' => $path,
                'original_name' => $file->getClientOriginalName(),
                'mime_type' => $file->getClientMimeType(),
                'size' => $file->getSize(),
                'scope' => 'private',
                'collection' => 'payment_slip',
            ]);
        } else {
            $fileModel = $file;
            $path = $fileModel->path;
        }

        $method = match ($invoice->paymentMethod?->driver) {
            PaymentMethod::DRIVER_GATEWAY => Payment::METHOD_GATEWAY_CARD,
            default => Payment::METHOD_MANUAL_SLIP,
        };

        $payment = $invoice->payments()->create([
            'payment_method_id' => $invoice->payment_method_id,
            'payment_method_account_id' => $account?->id,
            'method' => $method,
            'source' => Payment::SOURCE_MANUAL_SLIP,
            'amount_npr' => $invoice->amount_npr,
            'status' => Payment::STATUS_PENDING_REVIEW,
            'review_channel' => 'manual',
            'slip_path' => $path,
            'slip_file_id' => $fileModel->id,
            'slip_original_name' => $fileModel->original_name,
            'slip_mime' => $fileModel->mime_type,
            'slip_size' => $fileModel->size,
            'submitted_by' => $userId,
            'submitted_at' => now(),
        ]);

        PaymentReceived::dispatch($payment->fresh());

        return $payment;
    }

    public function approve(Payment $payment, AdminUser $reviewer, ?string $notes = null): Payment
    {
        if ($payment->status !== Payment::STATUS_PENDING_REVIEW) {
            return $payment;
        }

        // Only a still-ISSUED invoice may be credited. Refuse to approve a slip
        // against a VOID invoice (an admin deliberately cancelled it) or an
        // already-PAID one: otherwise the payment would be marked SUCCEEDED
        // while markAsPaid() no-ops on the void, leaving a SUCCEEDED payment
        // against a VOID invoice. Mirrors the ISSUED gate submitSlip() and
        // EsewaController::verify() apply. Re-read the invoice fresh so a void
        // committed after the slip was submitted is seen.
        $invoice = $payment->invoice()->first();

        if (! $invoice || $invoice->status !== Invoice::STATUS_ISSUED) {
            throw ValidationException::withMessages([
                'invoice' => __('This invoice can no longer be settled (it may have been voided or already paid).'),
            ]);
        }

        $payment->forceFill([
            'status' => Payment::STATUS_SUCCEEDED,
            'reviewed_by' => $reviewer->id,
            'reviewed_at' => now(),
            'review_notes' => $notes,
        ])->save();

        $this->invoiceService->markAsPaid($invoice, $reviewer, $notes);

        PaymentReceived::dispatch($payment->fresh());

        // Fire the public Accounting hook for the manual-slip approval path.
        // The InvoiceService::markAsPaid pathway fires it for admin-override
        // payments; this branch covers the member-uploaded-slip → approve flow.
        event(new PaymentSucceeded($payment->fresh()));

        return $payment->fresh();
    }

    public function reject(Payment $payment, AdminUser $reviewer, ?string $notes = null): Payment
    {
        if ($payment->status !== Payment::STATUS_PENDING_REVIEW) {
            return $payment;
        }

        $payment->forceFill([
            'status' => Payment::STATUS_FAILED,
            'reviewed_by' => $reviewer->id,
            'reviewed_at' => now(),
            'review_notes' => $notes,
        ])->save();

        PaymentReceived::dispatch($payment->fresh());

        return $payment->fresh();
    }
}
