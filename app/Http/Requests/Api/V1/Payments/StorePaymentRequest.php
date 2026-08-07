<?php

namespace App\Http\Requests\Api\V1\Payments;

use App\Http\Requests\Api\BaseApiRequest;

class StorePaymentRequest extends BaseApiRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'invoice_id' => ['required', 'integer', 'exists:invoices,id'],
            'payment_method_code' => ['nullable', 'string', 'exists:payment_methods,code'],
            'payment_method_account_id' => ['nullable', 'integer', 'exists:payment_method_accounts,id'],
            'slip_file_id' => ['required', 'integer', 'exists:files,id'],
        ];
    }
}
