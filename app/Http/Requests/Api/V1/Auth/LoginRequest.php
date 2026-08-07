<?php

namespace App\Http\Requests\Api\V1\Auth;

use App\Http\Requests\Api\BaseApiRequest;
use Illuminate\Validation\Validator;

class LoginRequest extends BaseApiRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        // `identifier` is the new, type-agnostic field (email OR phone).
        // `email` is kept for backward compatibility with existing clients and
        // is deliberately NOT constrained to the `email` type so a phone number
        // posted in the legacy field still passes validation and reaches the
        // resolver. At least one of the two must be present (see withValidator).
        return [
            'identifier' => ['nullable', 'string'],
            'email' => ['nullable', 'string'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:120'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($this->loginIdentifier() === '') {
                $validator->errors()->add('identifier', __('The identifier field is required.'));
            }
        });
    }

    /**
     * The single login identifier the client supplied, preferring the new
     * `identifier` field and falling back to the legacy `email` field.
     */
    public function loginIdentifier(): string
    {
        return trim((string) ($this->input('identifier') ?? $this->input('email')));
    }
}
