<?php

namespace App\Http\Requests\Api\V1\Auth;

use App\Http\Requests\Api\BaseApiRequest;
use Illuminate\Validation\Rule;

class SendOtpRequest extends BaseApiRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        // Accept EITHER an email or a phone (at least one). Phone is validated
        // loosely as a string; the controller resolves the user by whichever was
        // supplied. Existing callers that post `email` keep working unchanged.
        return [
            'email' => ['required_without:phone', 'nullable', 'email'],
            'phone' => ['required_without:email', 'nullable', 'string', 'max:25'],
            'purpose' => ['nullable', Rule::in(['login', 'forgot_password'])],
        ];
    }
}
