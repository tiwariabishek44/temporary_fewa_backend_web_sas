<?php

namespace App\Http\Requests\Api\V1\Me;

use App\Http\Requests\Api\BaseApiRequest;

class UpdatePasswordRequest extends BaseApiRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'current_password' => ['required', 'string'],
            'new_password' => ['required', 'string', 'min:8', 'confirmed'],
        ];
    }
}
