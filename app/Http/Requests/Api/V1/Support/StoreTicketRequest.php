<?php

namespace App\Http\Requests\Api\V1\Support;

use App\Http\Requests\Api\BaseApiRequest;
use App\Models\SupportTicket;
use Illuminate\Validation\Rule;

class StoreTicketRequest extends BaseApiRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'subject' => ['required', 'string', 'max:190'],
            'message' => ['required', 'string'],
            'category' => ['nullable', Rule::in([
                SupportTicket::CATEGORY_GENERAL,
                SupportTicket::CATEGORY_BILLING,
                SupportTicket::CATEGORY_TECHNICAL,
            ])],
            'attachment_file_id' => ['nullable', 'integer', 'exists:files,id'],
        ];
    }
}
