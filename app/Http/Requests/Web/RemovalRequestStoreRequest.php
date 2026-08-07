<?php

namespace App\Http\Requests\Web;

use Illuminate\Foundation\Http\FormRequest;

class RemovalRequestStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:160'],
            'phone' => ['required', 'string', 'max:25'],
            'email' => ['nullable', 'string', 'email', 'max:160'],
            'reason' => ['required', 'string', 'max:2000'],
            // Honeypot: bots fill every field, humans never see this one. It
            // must arrive empty (size:0). Non-empty → validation fails silently.
            'website' => ['nullable', 'size:0'],
        ];
    }
}
