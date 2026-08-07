<?php

namespace App\Http\Requests\Api\V1\Support;

use App\Http\Requests\Api\BaseApiRequest;

class StoreTicketMessageRequest extends BaseApiRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'message' => ['required', 'string'],
            'attachment_file_id' => ['nullable', 'integer', 'exists:files,id'],
        ];
    }
}
