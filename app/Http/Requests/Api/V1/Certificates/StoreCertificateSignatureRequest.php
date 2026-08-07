<?php

namespace App\Http\Requests\Api\V1\Certificates;

use App\Http\Requests\Api\BaseApiRequest;

class StoreCertificateSignatureRequest extends BaseApiRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'signature_file_id' => ['required', 'integer', 'exists:files,id'],
        ];
    }
}
