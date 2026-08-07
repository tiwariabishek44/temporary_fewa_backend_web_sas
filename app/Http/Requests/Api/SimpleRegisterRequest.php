<?php

namespace App\Http\Requests\Api;

use App\Support\Phone\PhoneNumber;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SimpleRegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Canonicalize the phone to the bare 10-digit login form BEFORE validation,
     * so the `unique:users,phone` rule below compares the SAME value the login
     * resolver derives. Without this, "+977 98…" and a stored "98…" slip past
     * `unique` as different strings — then either collide at the DB (500) or,
     * worse, register a duplicate-in-disguise the owner can never log into.
     */
    protected function prepareForValidation(): void
    {
        $phone = $this->input('phone');

        if (is_string($phone)) {
            $this->merge(['phone' => PhoneNumber::normalize($phone)]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'unique:users,email'],
            // Phone is ALWAYS required now — harmless in email_password mode and
            // mandatory for the phone_password / phone_otp modes. Unique per
            // tenant (users.phone carries a UNIQUE index).
            'phone' => ['required', 'string', 'max:25', Rule::unique('users', 'phone')],
            'password' => ['required', 'string', 'min:8'],
        ];
    }
}
