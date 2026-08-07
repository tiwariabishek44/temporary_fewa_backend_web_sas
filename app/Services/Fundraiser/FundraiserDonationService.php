<?php

namespace App\Services\Fundraiser;

use App\Models\FrCampaign;
use App\Models\FrDonation;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class FundraiserDonationService
{
    public function createDonation(FrCampaign $campaign, array $data, ?User $user = null): FrDonation
    {
        if (! $campaign->isAcceptingDonations()) {
            throw ValidationException::withMessages([
                'campaign' => __('This campaign is not currently accepting donations.'),
            ]);
        }

        $amount = (float) $data['amount_npr'];

        if ($amount < (float) $campaign->min_donation_npr) {
            throw ValidationException::withMessages([
                'amount_npr' => __('Minimum donation amount is NPR :amount.', ['amount' => $campaign->min_donation_npr]),
            ]);
        }

        if ($campaign->max_donation_npr && $amount > (float) $campaign->max_donation_npr) {
            throw ValidationException::withMessages([
                'amount_npr' => __('Maximum donation amount is NPR :amount.', ['amount' => $campaign->max_donation_npr]),
            ]);
        }

        if (! $user && ! $campaign->allow_guest_donations) {
            throw ValidationException::withMessages([
                'campaign' => __('This campaign does not accept guest donations. Please log in.'),
            ]);
        }

        $donation = FrDonation::query()->create([
            'fr_campaign_id' => $campaign->id,
            'fr_campaign_tier_id' => $data['tier_id'] ?? null,
            'user_id' => $user?->id,
            'donor_name' => $data['donor_name'] ?? $user?->name,
            'donor_email' => $data['donor_email'] ?? $user?->email,
            'donor_phone' => $data['donor_phone'] ?? $user?->phone,
            'amount_npr' => $amount,
            'message' => $data['message'] ?? null,
            'is_anonymous' => $data['is_anonymous'] ?? false,
            'status' => FrDonation::STATUS_PENDING_PAYMENT,
            'reference_no' => FrDonation::generateReferenceNo(),
        ]);

        return $donation;
    }

    public function markConfirmed(FrDonation $donation): FrDonation
    {
        $donation->forceFill([
            'status' => FrDonation::STATUS_CONFIRMED,
        ])->save();

        return $donation->fresh();
    }

    public function markFailed(FrDonation $donation): FrDonation
    {
        $donation->forceFill([
            'status' => FrDonation::STATUS_FAILED,
        ])->save();

        return $donation->fresh();
    }
}
