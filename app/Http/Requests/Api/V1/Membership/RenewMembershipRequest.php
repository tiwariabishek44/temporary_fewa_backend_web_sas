<?php

namespace App\Http\Requests\Api\V1\Membership;

use App\Http\Requests\Api\BaseApiRequest;

class RenewMembershipRequest extends BaseApiRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [];
    }
}
