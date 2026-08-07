<?php

namespace App\Http\Requests\Api\V1\ProductListings;

use App\Http\Requests\Api\BaseApiRequest;

class UpdateProductRequest extends BaseApiRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:5000'],
            'price' => ['nullable', 'numeric', 'min:0'],
            'is_negotiable' => ['boolean'],
            'is_available' => ['boolean'],
            'product_category_id' => ['nullable', 'integer', 'exists:product_categories,id'],
            'images' => ['array', 'max:6'],
            'images.*' => ['image', 'max:5120'],
        ];
    }
}
