<?php

namespace App\Http\Requests\Api\V1\Fundraiser;

use App\Http\Requests\Api\BaseApiRequest;

/**
 * Slip submission on the PUBLIC guest path
 * (POST /api/v1/fundraiser/donations/{frDonation:reference_no}/slip/guest).
 *
 * Split out of StoreFrSlipRequest to close an authorization hole. The guest
 * route is unauthenticated and binds the donation by `reference_no`, which is
 * sequential and date-predictable (`FR-YYYYMMDD-0001`, see
 * FrDonation::generateReferenceNo()) and therefore trivially ENUMERABLE. The
 * only thing standing between an enumerated reference and a stranger attaching
 * a slip to someone else's donation is the donor_email match — and while this
 * request was shared with the authenticated route, `donor_email` was
 * `nullable`, so the controller's `if (isset($validated['donor_email']) && ...)`
 * guard was skipped entirely just by omitting the field.
 *
 * Making it REQUIRED here means the guard can no longer be short-circuited: an
 * anonymous caller must present BOTH the reference number and the email the
 * donation was recorded with. The authenticated request is untouched.
 */
class StoreFrGuestSlipRequest extends BaseApiRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'slip_file_id' => ['required', 'integer', 'exists:files,id'],
            'payment_method_account_id' => ['nullable', 'integer', 'exists:payment_method_accounts,id'],
            // REQUIRED — this is the guest path's only ownership proof.
            'donor_email' => ['required', 'email', 'max:254'],
        ];
    }
}
