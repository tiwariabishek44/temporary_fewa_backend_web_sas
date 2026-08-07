<?php

namespace App\Http\Requests\Api\V1\Membership;

use App\Http\Requests\Api\BaseApiRequest;

class StoreApplicantPaymentRequest extends BaseApiRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'invoice_id' => ['required', 'integer', 'exists:invoices,id'],
            'slip_file_id' => ['required', 'integer', 'exists:files,id'],
        ];
    }
}
