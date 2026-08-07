<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\FrCampaign;
use App\Models\PaymentMethodAccount;
use App\Services\Fundraiser\FundraiserDonationService;
use App\Services\Fundraiser\FundraiserSlipService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PublicFundraiserDonateController extends Controller
{
    public function store(Request $request, FrCampaign $frCampaign, FundraiserDonationService $donationService, FundraiserSlipService $slipService): RedirectResponse
    {
        $user = auth()->user();

        $rules = [
            'amount_npr' => ['required', 'numeric', 'min:'.$frCampaign->min_donation_npr],
            'tier_id' => ['nullable', 'integer', 'exists:fr_campaign_tiers,id'],
            'message' => ['nullable', 'string', 'max:500'],
            'is_anonymous' => ['nullable', 'boolean'],
            'payment_method_account_id' => ['nullable', 'integer', 'exists:payment_method_accounts,id'],
            'slip_file' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
        ];

        if (! $user) {
            $rules['donor_name'] = ['required', 'string', 'max:200'];
            $rules['donor_email'] = ['nullable', 'email', 'max:254'];
            $rules['donor_phone'] = ['nullable', 'string', 'max:30'];
        }

        if ($frCampaign->max_donation_npr) {
            $rules['amount_npr'][] = 'max:'.$frCampaign->max_donation_npr;
        }

        $validated = $request->validate($rules);

        $donation = $donationService->createDonation($frCampaign, $validated, $user);

        if ($request->hasFile('slip_file')) {
            $account = isset($validated['payment_method_account_id'])
                ? PaymentMethodAccount::find($validated['payment_method_account_id'])
                : null;

            $slipService->submitSlip($donation, $request->file('slip_file'), $user?->id, $account);
        }

        return redirect()
            ->route('public.fundraiser.donation.status', $donation->reference_no)
            ->with('success', __('Thank you for your donation!'));
    }
}
