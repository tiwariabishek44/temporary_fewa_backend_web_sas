<?php

namespace App\Http\Requests\Api\Notifications;

use App\Http\Requests\Api\BaseApiRequest;

class UpdateNotificationPreferencesRequest extends BaseApiRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'preferences' => ['required', 'array'],
            'preferences.*.channel' => ['required', 'string', 'in:in_app,push,sms,email'],
            'preferences.*.topic' => ['nullable', 'string', 'max:120'],
            'preferences.*.enabled' => ['required', 'boolean'],
        ];
    }
}
