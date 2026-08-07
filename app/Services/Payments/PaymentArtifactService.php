<?php

namespace App\Services\Payments;

use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Support\Facades\URL;

class PaymentArtifactService
{
    public function invoiceDownloadUrl(User $user, Invoice $invoice, int $minutes = 15): ?array
    {
        if (! $invoice->pdfFile) {
            return null;
        }

        $expiresAt = now()->addMinutes($minutes);

        $url = URL::temporarySignedRoute(
            'api.v1.invoices.pdf',
            $expiresAt,
            [
                'invoice' => $invoice->id,
                'uid' => $user->id,
            ]
        );

        return [
            'download_url' => $url,
            'expires_at' => $expiresAt->toIso8601String(),
            'file_name' => $invoice->pdfFile->original_name,
            'mime' => $invoice->pdfFile->mime_type,
            'size' => $invoice->pdfFile->size,
        ];
    }

    public function paymentReceiptDownloadUrl(User $user, Payment $payment, int $minutes = 15): ?array
    {
        if (! $payment->receiptFile) {
            return null;
        }

        if (! $this->paymentBelongsToUser($payment, $user->id)) {
            return null;
        }

        $expiresAt = now()->addMinutes($minutes);

        $url = URL::temporarySignedRoute(
            'api.v1.payments.receipt.download',
            $expiresAt,
            [
                'payment' => $payment->id,
                'uid' => $user->id,
            ]
        );

        return [
            'download_url' => $url,
            'expires_at' => $expiresAt->toIso8601String(),
            'file_name' => $payment->receiptFile->original_name,
            'mime' => $payment->receiptFile->mime_type,
            'size' => $payment->receiptFile->size,
        ];
    }

    public function paymentBelongsToUser(Payment $payment, int $userId): bool
    {
        $payment->loadMissing('invoice.membershipRequest.user', 'invoice.member.user');

        if ($payment->invoice?->membershipRequest?->user_id === $userId) {
            return true;
        }

        return $payment->invoice?->member?->user_id === $userId;
    }

    public function invoiceBelongsToUser(Invoice $invoice, int $userId): bool
    {
        $invoice->loadMissing('membershipRequest.user', 'member.user');

        if ($invoice->membershipRequest?->user_id === $userId) {
            return true;
        }

        return $invoice->member?->user_id === $userId;
    }
}
