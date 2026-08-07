<?php

namespace App\Http\Requests\Api\V1\Membership;

use App\Http\Requests\Api\BaseApiRequest;

class PreviewRenewalRequest extends BaseApiRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}
