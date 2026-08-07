<?php

namespace App\Http\Controllers\Api\V1\Membership;

use App\Http\Controllers\Api\V1\Payments\InvoiceController;
use App\Http\Controllers\Controller;
use App\Services\Membership\ApplicantInvoicePaymentService;
use App\Support\Api\ApiResponse;
use App\Support\Settings\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Applicant-scoped invoice endpoint (auth:sanctum, NOT ensure.member).
 *
 * A not-yet-member applicant whose request is at awaiting_payment can fetch
 * THEIR current open request's latest issued (unpaid) invoice. The JSON is the
 * SAME shape as the member /invoices/{id} endpoint — we delegate to
 * InvoiceController::show with the resolved invoice so the mobile app parses
 * applicant + member invoices identically.
 */
class ApplicantInvoiceController extends Controller
{
    public function __construct(
        private readonly ApplicantInvoicePaymentService $applicantInvoices,
    ) {}

    public function show(Request $request): JsonResponse
    {
        if (! Settings::isModuleEnabled('payments')) {
            return ApiResponse::success(['invoice' => null]);
        }

        $user = $request->user();
        $invoice = $this->applicantInvoices->currentPayableInvoice($user);

        if (! $invoice) {
            return ApiResponse::success(['invoice' => null]);
        }

        // Reuse the member invoice serializer verbatim so applicant + member
        // invoices are byte-identical for the mobile app. Ownership is
        // re-checked inside; our resolver already guarantees the invoice is
        // the caller's.
        return app(InvoiceController::class)->showForUser(
            $invoice,
            $user,
            $request->input('lang', app()->getLocale()),
        );
    }
}
