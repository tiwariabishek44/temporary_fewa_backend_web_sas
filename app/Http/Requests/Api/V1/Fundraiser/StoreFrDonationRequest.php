<?php

namespace App\Http\Requests\Api\V1\Fundraiser;

use App\Http\Requests\Api\BaseApiRequest;

class StoreFrDonationRequest extends BaseApiRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Trim `amount_npr` before validation. `decimal:0,2` rejects " 500" and
     * "500 " outright, which main accepted — a pure regression with no upside,
     * since surrounding whitespace carries no meaning for a number. The
     * genuinely-invalid shapes (too many decimal places, "1e3") still fail.
     */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('amount_npr'))) {
            $this->merge(['amount_npr' => trim($this->input('amount_npr'))]);
        }
    }

    /**
     * The mobile app surfaces `error.message`/details verbatim to the donor, so
     * the decimal rule needs to say what to do, not just that something is
     * wrong. The Flutter client currently only guards `amount == null ||
     * amount <= 0`, so a value like 500.999 genuinely reaches us.
     */
    public function messages(): array
    {
        return [
            'amount_npr.decimal' => __('Enter an amount with at most 2 decimal places (for example 500 or 500.50).'),
            'amount_npr.max' => __('That amount is too large. Enter an amount up to :max.', ['max' => '100,000,000']),
            'amount_npr.min' => __('Enter an amount of at least NPR 1.'),
            'slip_file.mimes' => __('The slip must be a PDF, PNG or JPG file.'),
            'slip_file.max' => __('The slip must be 5 MB or smaller.'),
        ];
    }

    public function rules(): array
    {
        return [
            // `decimal:0,2` pins the scale to what the column actually stores
            // (fr_donations.amount_npr casts decimal:2) — without it "500.999"
            // validated fine and was SILENTLY truncated on save, so the amount
            // the donor stated and the amount recorded disagreed. The max is a
            // sanity ceiling only; the real per-campaign bounds
            // (min_donation_npr / max_donation_npr) are enforced by
            // FundraiserDonationService::createDonation().
            'amount_npr' => ['required', 'numeric', 'decimal:0,2', 'min:1', 'max:100000000'],
            'tier_id' => ['nullable', 'integer', 'exists:fr_campaign_tiers,id'],
            'message' => ['nullable', 'string', 'max:500'],
            'is_anonymous' => ['nullable', 'boolean'],

            // One-call donate: an OPTIONAL manual bank-transfer slip submitted
            // in the SAME multipart request as the donation, so a donor is
            // never left with an orphaned `pending_payment` donation because a
            // follow-up call failed. Absent => donation-only, byte-for-byte the
            // pre-existing behaviour the shipped mobile app still depends on.
            //
            // Mirrors the files convention (FileUploadRequest and the web
            // PublicFundraiserDonateController): pdf/png/jpg only, 5 MB. webp
            // is deliberately NOT allowed — it is permitted only for the
            // image-first collections (profile/professional photos), never for
            // documents.
            //
            // `mimes:` is sufficient on its own here: it validates
            // UploadedFile::guessExtension(), which content-sniffs via finfo and
            // ignores both the client filename and the declared content type. An
            // earlier revision added a second mime_content_type() check in the
            // controller for "defence in depth"; it was unreachable — removing
            // it left every test green — so it was deleted rather than kept as
            // decoration. Do not re-add one without a case that defeats `mimes:`.
            'slip_file' => ['nullable', 'file', 'mimes:pdf,png,jpg,jpeg', 'max:5120'],

            // Which published bank account the donor says they paid into.
            //
            // Validated ONLY when a slip is attached, because that is the only
            // path that consumes it — the donation-only path discards the value
            // entirely. Enforcing `exists` there would 422 a request over a
            // field that changes nothing, which main accepted; no shipped client
            // sends it without a slip today, but a latent 201→422 flip on the
            // donate endpoint is not worth carrying. With a slip the `exists`
            // rule is a cheap pre-filter only: the controller additionally
            // requires the account to be ACTIVE and to belong to a payment
            // method linked to THIS campaign.
            'payment_method_account_id' => $this->hasFile('slip_file')
                ? ['nullable', 'integer', 'exists:payment_method_accounts,id']
                : ['nullable'],
        ];
    }
}
