<?php

namespace App\Http\Requests\Api\V1\Notifications;

use App\Http\Requests\Api\BaseApiRequest;

class MarkNotificationsReadRequest extends BaseApiRequest
{
    public function rules(): array
    {
        return [
            'notification_ids' => ['nullable', 'array', 'min:1'],
            'notification_ids.*' => ['integer', 'min:1'],
        ];
    }
}
