<?php

namespace App\Http\Requests\Api\V1\Fundraiser;

use App\Http\Requests\Api\BaseApiRequest;

/**
 * Slip submission on the AUTHENTICATED path
 * (POST /api/v1/fundraiser/donations/{frDonation}/slip).
 *
 * This request used to be shared with the public guest route, which is how the
 * guest authorization hole arose: `donor_email` was `nullable` here, and the
 * guest controller only compared it `if (isset(...))`, so omitting the field
 * skipped the check outright. The guest route now has its own
 * StoreFrGuestSlipRequest with `donor_email` REQUIRED; this request is left
 * unchanged so the shipped mobile app's contract is byte-for-byte identical.
 * `donor_email` is accepted-but-unused here (the caller is authenticated, so
 * ownership is decided by user id, never by a client-supplied email).
 */
class StoreFrSlipRequest extends BaseApiRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            // `exists:files,id` is a cheap existence pre-filter ONLY and is NOT
            // an authorization check — any user can name any file row in the
            // tenant. The controller re-resolves the file scoped to
            // scope=private AND owner_user_id=<caller> AND
            // collection='fundraiser_slip'. The first two mirror
            // Api\V1\Payments\PaymentController::submitSlip(); the third is
            // extra, and stops a member binding their own member_document or ADR
            // report as a slip, which the reviewing admin would then read
            // through the donation. See the controller for the compatibility
            // evidence behind the collection constraint.
            'slip_file_id' => ['required', 'integer', 'exists:files,id'],
            'payment_method_account_id' => ['nullable', 'integer', 'exists:payment_method_accounts,id'],
            'donor_email' => ['nullable', 'email', 'max:254'],
        ];
    }
}
