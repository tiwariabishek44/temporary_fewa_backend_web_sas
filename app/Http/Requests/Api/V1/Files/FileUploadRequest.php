<?php

namespace App\Http\Requests\Api\V1\Files;

use App\Http\Requests\Api\BaseApiRequest;

class FileUploadRequest extends BaseApiRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $collection = $this->input('collection');

        // Image-only public collections (professional directory + banner) allow
        // webp and a larger size envelope; everything else keeps the generic
        // document upload rules.
        $imageCollections = ['profile_banner', 'professional_photo', 'professional_cover'];

        return [
            'file' => in_array($collection, $imageCollections, true)
                ? ['required', 'file', 'max:8192', 'mimes:png,jpg,jpeg,webp']
                : ['required', 'file', 'max:5120', 'mimes:pdf,png,jpg,jpeg'],
            'scope' => ['nullable', 'in:public,private'],
            'collection' => ['nullable', 'string', 'max:100'],
        ];
    }
}
