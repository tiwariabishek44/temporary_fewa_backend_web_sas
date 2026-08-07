<?php

namespace App\Http\Requests\Api\V1\Me;

use App\Http\Requests\Api\BaseApiRequest;

class UpdatePharmacyDdaRequest extends BaseApiRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'dda_license_no' => ['required', 'string', 'max:64'],
            'pharmacist_in_charge_name' => ['nullable', 'string', 'max:255'],
            'next_renewal_date' => ['nullable', 'date'],
        ];
    }
}
