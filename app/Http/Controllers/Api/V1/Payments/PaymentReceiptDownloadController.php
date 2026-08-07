<?php

namespace App\Http\Controllers\Api\V1\Payments;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Services\Payments\PaymentArtifactService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

class PaymentReceiptDownloadController extends Controller
{
    public function __construct(private readonly PaymentArtifactService $artifacts) {}

    public function __invoke(Request $request, Payment $payment): Response
    {
        if (! $request->hasValidSignature()) {
            abort(401);
        }

        $userId = (int) $request->query('uid');

        if (! $this->artifacts->paymentBelongsToUser($payment, $userId)) {
            return ApiResponse::error('NOT_FOUND', __('Payment not found.'), [], 404);
        }

        if (! $payment->receiptFile) {
            return ApiResponse::error('NOT_FOUND', __('Receipt not available.'), [], 404);
        }

        return Storage::disk($payment->receiptFile->disk)
            ->download($payment->receiptFile->path, $payment->receiptFile->original_name);
    }
}
