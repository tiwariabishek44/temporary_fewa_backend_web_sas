<?php

namespace App\Http\Controllers\Api\V1\Payments;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Services\Payments\PaymentArtifactService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

class InvoicePdfDownloadController extends Controller
{
    public function __construct(private readonly PaymentArtifactService $artifacts) {}

    public function __invoke(Request $request, Invoice $invoice): Response
    {
        if (! $request->hasValidSignature()) {
            abort(401);
        }

        $userId = (int) $request->query('uid');

        if (! $this->artifacts->invoiceBelongsToUser($invoice, $userId)) {
            return ApiResponse::error('NOT_FOUND', __('Invoice not found.'), [], 404);
        }

        if (! $invoice->pdfFile) {
            return ApiResponse::error('NOT_FOUND', __('Invoice PDF not available.'), [], 404);
        }

        return Storage::disk($invoice->pdfFile->disk)
            ->download($invoice->pdfFile->path, $invoice->pdfFile->original_name);
    }
}
