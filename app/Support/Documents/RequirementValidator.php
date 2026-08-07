<?php

namespace App\Support\Documents;

use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Validates + maps a single document_types working array to a persistable
 * payload. Extracted from the (to-be-retired) tenant-admin
 * DocumentManagement::validateDocument/mapDocumentPayload so the superadmin
 * MemberTypesTab can reuse the exact same rules without duplicating them.
 *
 * NOTE: the `code` uniqueness rule queries the CURRENT database connection, so
 * callers in the superadmin tab MUST invoke this inside `$tenant->run(...)`
 * (document_types lives in the tenant DB).
 *
 * `allowed_mime` is accepted as a comma-separated STRING on input (matching the
 * sub-form control) and mapped to the array column the model casts. This
 * validator deliberately does NOT validate `for_membership_type_ids` — in the
 * superadmin tab the per-type assignment is applied directly via
 * RequirementService::setForMembershipTypes, not through a checkbox array.
 */
class RequirementValidator
{
    /**
     * Validate a document working array and return the mapped, persistable payload.
     *
     * @param  array<string, mixed>  $document
     * @return array<string, mixed>
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function validate(array $document): array
    {
        $rules = [
            'code' => [
                'required',
                'string',
                'max:120',
                'regex:/^[a-z0-9_]+$/',
                Rule::unique('document_types', 'code')->ignore($document['id'] ?? null),
            ],
            'name_en' => ['required', 'string', 'max:160'],
            'name_ne' => ['nullable', 'string', 'max:160'],
            'description_en' => ['nullable', 'string'],
            'description_ne' => ['nullable', 'string'],
            'allowed_mime' => ['nullable', 'string'],
            'max_size_kb' => ['required', 'integer', 'min:256', 'max:8192'],
            'is_active' => ['boolean'],
        ];

        $messages = [
            'code.regex' => __('settings.documents.validation.code_format'),
        ];

        Validator::make($document, $rules, $messages)->validate();

        return $this->mapPayload($document);
    }

    /**
     * @param  array<string, mixed>  $document
     * @return array<string, mixed>
     */
    private function mapPayload(array $document): array
    {
        $allowedMime = $document['allowed_mime'] ?? null;

        return [
            'code' => Str::snake($document['code']),
            'name_en' => $document['name_en'],
            'name_ne' => $document['name_ne'] ?? null,
            'description_en' => $document['description_en'] ?? null,
            'description_ne' => $document['description_ne'] ?? null,
            'allowed_mime' => $allowedMime !== null && $allowedMime !== ''
                ? array_values(array_filter(array_map('trim', explode(',', $allowedMime))))
                : null,
            'max_size_kb' => $document['max_size_kb'],
            'is_active' => (bool) ($document['is_active'] ?? false),
        ];
    }
}
