<?php

namespace App\Http\Requests\Api;

use Illuminate\Validation\Rule;

class RegisterMemberRequest extends BaseApiRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $documents = collect($this->input('documents', []))
            ->map(function ($document) {
                if (! isset($document['code']) && isset($document['key'])) {
                    $document['code'] = $document['key'];
                }

                return $document;
            })
            ->toArray();

        $this->merge(['documents' => $documents]);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', Rule::unique('users', 'email')],
            'phone' => ['required', 'string', 'max:25'],
            'password' => ['required', 'string', 'min:8'],
            'membership_type_id' => ['required', Rule::exists('membership_types', 'id')->where('is_active', true)],
            'pan_number_en' => ['required', 'string', 'max:32'],
            'pan_number_ne' => ['required', 'string', 'max:32'],
            'accept_terms' => ['accepted'],
            'documents' => ['required', 'array'],
            'documents.*.code' => ['required', 'string'],
            'documents.*.filename' => ['required', 'string'],
            'documents.*.content' => ['required', 'string'],
        ];
    }
}
