<?php

namespace App\Http\Requests\Api\V1\Site;

use App\Http\Requests\Api\BaseApiRequest;

class ContactMessageRequest extends BaseApiRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:160'],
            'email' => ['required', 'string', 'email', 'max:160'],
            'message' => ['required', 'string', 'max:2000'],
        ];
    }
}
