<?php

namespace App\Http\Requests\Api\V1\Fundraiser;

use App\Http\Requests\Api\BaseApiRequest;

class StoreFrGuestDonationRequest extends BaseApiRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'amount_npr' => ['required', 'numeric', 'min:1'],
            'tier_id' => ['nullable', 'integer', 'exists:fr_campaign_tiers,id'],
            'donor_name' => ['required', 'string', 'max:200'],
            'donor_email' => ['nullable', 'email', 'max:254'],
            'donor_phone' => ['nullable', 'string', 'max:30'],
            'message' => ['nullable', 'string', 'max:500'],
            'is_anonymous' => ['nullable', 'boolean'],
        ];
    }
}
