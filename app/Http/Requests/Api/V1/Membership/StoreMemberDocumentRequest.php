<?php

namespace App\Http\Requests\Api\V1\Membership;

use App\Http\Requests\Api\BaseApiRequest;

class StoreMemberDocumentRequest extends BaseApiRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'document_type_code' => ['required', 'string'],
            'file_id' => ['required', 'integer', 'exists:files,id'],
            'membership_id' => ['nullable', 'integer'],
        ];
    }
}
