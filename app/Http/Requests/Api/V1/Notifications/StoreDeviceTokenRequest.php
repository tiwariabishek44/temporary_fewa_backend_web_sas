<?php

namespace App\Http\Requests\Api\V1\Notifications;

use App\Http\Requests\Api\BaseApiRequest;

class StoreDeviceTokenRequest extends BaseApiRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'token' => ['required', 'string', 'max:500'],
            'platform' => ['required', 'in:android,ios,web'],
            'subscribed' => ['nullable', 'boolean'],
        ];
    }
}
