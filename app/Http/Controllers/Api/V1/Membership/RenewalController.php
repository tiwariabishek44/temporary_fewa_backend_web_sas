<?php

namespace App\Http\Controllers\Api\V1\Membership;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Membership\PreviewRenewalRequest;
use App\Http\Requests\Api\V1\Membership\RenewMembershipRequest;
use App\Services\Membership\RenewalService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

class RenewalController extends Controller
{
    public function store(RenewMembershipRequest $request, RenewalService $renewalService): JsonResponse
    {
        $user = $request->user();

        $member = $user?->member()->with(['membershipType', 'currentMembershipTerm'])->first();

        if (! $member) {
            return ApiResponse::error('PRECONDITION_FAILED', __('No active membership found for renewal.'), [], 412);
        }

        if ($member->is_lifetime || optional($member->currentMembershipTerm)->is_lifetime) {
            return ApiResponse::error('LIFETIME_MEMBER', __('Lifetime memberships do not require renewal.'), [], 422);
        }

        // Free membership: renew immediately without invoice
        $paymentRequired = $member->membershipType?->requiresPayment() ?? true;

        if (! $paymentRequired) {
            try {
                $newTerm = $renewalService->renewFree($member);
            } catch (ValidationException $exception) {
                $errors = $exception->errors();
                $code = 'VALIDATION_ERROR';

                if (isset($errors['membership']) && collect($errors['membership'])->contains(fn ($message) => str_contains(strtolower($message), 'lifetime'))) {
                    $code = 'LIFETIME_MEMBER';
                }

                return ApiResponse::error($code, $exception->getMessage(), $errors, 422);
            }

            return ApiResponse::success([
                'renewed' => true,
                'requires_payment' => false,
                'membership' => [
                    'id' => $newTerm->id,
                    'status' => $newTerm->status,
                    'term_start' => optional($newTerm->term_start)->toDateString(),
                    'term_end' => optional($newTerm->term_end)->toDateString(),
                ],
            ], status: 201);
        }

        try {
            $invoice = $renewalService->issueRenewal($member);
        } catch (ValidationException $exception) {
            $errors = $exception->errors();
            $code = 'VALIDATION_ERROR';

            if (isset($errors['membership']) && collect($errors['membership'])->contains(fn ($message) => str_contains(strtolower($message), 'lifetime'))) {
                $code = 'LIFETIME_MEMBER';
            }

            return ApiResponse::error($code, $exception->getMessage(), $errors, 422);
        }

        return ApiResponse::success([
            'invoice' => [
                'id' => $invoice->id,
                'reference' => $invoice->reference_no,
                'status' => $invoice->status,
                'amount_npr' => (float) $invoice->amount_npr,
                'invoice_type' => $invoice->invoice_type,
                'issued_at' => optional($invoice->issued_at)->toIso8601String(),
                'due_at' => optional($invoice->due_at)->toIso8601String(),
            ],
            'requires_payment' => true,
        ], status: 201);
    }

    public function eligibility(RenewalService $renewalService): JsonResponse
    {
        $user = request()->user();

        $member = $user?->member;

        if (! $member) {
            return ApiResponse::success([
                'eligible' => false,
                'reason' => __('No membership found.'),
            ]);
        }

        $result = $renewalService->eligibility($member);

        return ApiResponse::success($result);
    }

    public function preview(PreviewRenewalRequest $request, RenewalService $renewalService): JsonResponse
    {
        $user = $request->user();
        $member = $user?->member;

        if (! $member) {
            return ApiResponse::error('PRECONDITION_FAILED', __('No membership found.'), [], 412);
        }

        $result = $renewalService->preview($member);

        return ApiResponse::success($result);
    }
}
