<?php

namespace App\Http\Controllers\Api\V1\Membership;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Membership\StoreApplicantPaymentRequest;
use App\Models\File;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Services\Membership\ApplicantInvoicePaymentService;
use App\Services\Payments\EsewaGatewayService;
use App\Services\Payments\ManualSlipService;
use App\Support\Api\ApiResponse;
use App\Support\Settings\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Applicant-scoped payment endpoints (auth:sanctum, NOT ensure.member).
 *
 * A not-yet-member applicant pays THEIR current open request's issued invoice.
 * Delegates to the SAME services the member PaymentController/EsewaController use
 * (ManualSlipService / EsewaGatewayService), so admin review + onboarding fire
 * identically and a confirmed payment auto-activates membership.
 */
class ApplicantPaymentController extends Controller
{
    public function store(
        StoreApplicantPaymentRequest $request,
        ApplicantInvoicePaymentService $applicantInvoices,
        ManualSlipService $manualSlipService,
    ): JsonResponse {
        if (! Settings::isModuleEnabled('payments')) {
            return ApiResponse::error('NOT_FOUND', __('Invoice not found.'), [], 404);
        }

        $validated = $request->validated();

        // Resolve + authorize the invoice (throws ModelNotFoundException -> 404
        // when not the caller's current payable invoice / paid / void).
        $invoice = $applicantInvoices->assertOwnedPayable($request->user(), (int) $validated['invoice_id']);

        // Constrain to a private payment-slip file the caller owns: owner-scoped
        // (so an applicant can't submit another user's file), scope=private, and
        // collection='payment_slip' (set by the upload path / ManualSlipService)
        // so an unrelated private file (citizenship scan, membership document)
        // can't be reused as a slip.
        $file = File::query()
            ->where('id', $validated['slip_file_id'])
            ->where('scope', 'private')
            ->where('collection', 'payment_slip')
            ->where('owner_user_id', $request->user()->id)
            ->first();

        if (! $file) {
            return ApiResponse::error('VALIDATION_ERROR', __('Selected slip file is invalid.'), [
                'slip_file_id' => [__('Selected slip file is invalid.')],
            ], 422);
        }

        try {
            $payment = $manualSlipService->submitSlip($invoice, $file, $request->user()->id);
        } catch (ValidationException $exception) {
            return ApiResponse::error('VALIDATION_ERROR', __('Unable to submit payment slip.'), $exception->errors(), 422);
        }

        return ApiResponse::success([
            'payment' => [
                'id' => $payment->id,
                'status' => $payment->status,
                'submitted_at' => optional($payment->submitted_at)->toIso8601String(),
            ],
        ], status: 201);
    }

    /**
     * POST /api/v1/membership/application/payment/esewa/initiate
     *
     * Initiate an eSewa payment for the applicant's current issued invoice.
     * Mirrors EsewaController@initiate exactly (same EsewaGatewayService call,
     * same verify URLs) so the public /payments/esewa/verify path — which runs
     * MembershipOnboardingService::handle — activates membership unchanged.
     */
    public function initiateEsewa(
        Request $request,
        ApplicantInvoicePaymentService $applicantInvoices,
        EsewaGatewayService $esewaService,
    ): JsonResponse {
        if (! Settings::isModuleEnabled('payments')) {
            return ApiResponse::error('NOT_FOUND', __('Invoice not found.'), [], 404);
        }

        $validated = $request->validate([
            'invoice_id' => ['required', 'integer', 'exists:invoices,id'],
        ]);

        // Resolve + authorize the invoice (throws ModelNotFoundException -> 404
        // when not the caller's current payable invoice / paid / void).
        $invoice = $applicantInvoices->assertOwnedPayable($request->user(), (int) $validated['invoice_id']);

        $esewaMethod = PaymentMethod::where('driver', PaymentMethod::DRIVER_ESEWA)
            ->where('is_active', true)
            ->first();

        if (! $esewaMethod) {
            return ApiResponse::error('ESEWA_NOT_CONFIGURED', 'eSewa payment is not available.', [], 422);
        }

        $baseUrl = rtrim(config('app.url'), '/');
        $successUrl = "{$baseUrl}/api/v1/payments/esewa/verify?type=success";
        $failureUrl = "{$baseUrl}/api/v1/payments/esewa/verify?type=failure";

        $formData = $esewaService->initiatePayment($invoice, $esewaMethod, $successUrl, $failureUrl);

        $payment = DB::transaction(function () use ($invoice, $esewaMethod, $request, $formData) {
            return $invoice->payments()->create([
                'payment_method_id' => $esewaMethod->id,
                'method' => Payment::METHOD_GATEWAY_CARD,
                'source' => Payment::SOURCE_GATEWAY,
                'amount_npr' => $invoice->amount_npr,
                'status' => Payment::STATUS_PENDING_REVIEW,
                'review_channel' => 'esewa',
                'txn_ref' => $formData['form_params']['transaction_uuid'],
                'submitted_by' => $request->user()->id,
                'submitted_at' => now(),
            ]);
        });

        return ApiResponse::success([
            'form_url' => $formData['form_url'],
            'form_params' => $formData['form_params'],
            'payment_id' => $payment->id,
        ]);
    }
}
