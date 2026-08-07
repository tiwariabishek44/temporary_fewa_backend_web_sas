<?php

namespace App\Http\Requests\Api\Membership;

use App\Http\Requests\Api\BaseApiRequest;

class UpdateMembershipRequestRequest extends BaseApiRequest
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
        return [
            'membership_type_id' => ['sometimes', 'integer', 'min:1'],
            'name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'province_id' => ['sometimes', 'nullable', 'integer', 'exists:provinces,id'],
            'district_id' => ['sometimes', 'nullable', 'integer', 'exists:districts,id'],
            'local_level_id' => ['sometimes', 'nullable', 'integer', 'exists:local_levels,id'],
        ];
    }
}
