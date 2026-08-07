<?php

namespace App\Http\Requests\Api\V1\AppSlider;

use App\Http\Requests\Api\BaseApiRequest;

class GetAppSliderRequest extends BaseApiRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'lang' => ['nullable', 'in:en,ne'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:20'],
        ];
    }
}
