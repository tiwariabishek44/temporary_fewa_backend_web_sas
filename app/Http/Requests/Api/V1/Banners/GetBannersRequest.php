<?php

namespace App\Http\Requests\Api\V1\Banners;

use App\Http\Requests\Api\BaseApiRequest;

class GetBannersRequest extends BaseApiRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'slot' => ['required', 'string', 'max:100'],
            'lang' => ['nullable', 'in:en,ne'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:20'],
        ];
    }
}
