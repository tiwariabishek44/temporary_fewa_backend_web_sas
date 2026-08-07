<?php

namespace App\Services\Professionals;

use App\Models\ProfessionalCategory;
use App\Models\ProfessionalFieldDefinition;

class ProfessionalFieldValidator
{
    /**
     * Build Laravel validation rules for a category's dynamic field set.
     * Keys are prefixed with `custom_fields.` so they merge cleanly with form payloads.
     *
     * @return array<string, array<int, string>>
     */
    public function rulesFor(ProfessionalCategory $category): array
    {
        $rules = [];
        foreach ($category->fieldDefinitions as $def) {
            $rules["custom_fields.{$def->key}"] = $this->rulesForDefinition($def);
        }
        return $rules;
    }

    /** @return array<int, string> */
    private function rulesForDefinition(ProfessionalFieldDefinition $def): array
    {
        $base = $def->required ? ['required'] : ['nullable'];
        return match ($def->type) {
            'text'        => array_merge($base, ['string', 'max:1000']),
            'textarea'    => array_merge($base, ['string', 'max:5000']),
            'number'      => array_merge($base, ['numeric']),
            // Accept both a structured array (web composite widget) and a plain
            // ISO-8601 string (legacy mobile app). The DateFieldSubmissionHandler
            // is the authoritative gate for format/calendar validation.
            'date'        => $def->required ? ['required'] : ['nullable'],
            'select'      => array_merge($base, ['in:' . $this->optionValues($def)]),
            'multiselect' => array_merge($base, ['array']),
            'file'        => array_merge($base, ['file', 'max:5120']),
            'image'       => array_merge($base, ['image', 'max:5120']),
        };
    }

    private function optionValues(ProfessionalFieldDefinition $def): string
    {
        $values = collect($def->options ?? [])->pluck('value')->filter()->all();
        return implode(',', $values);
    }
}
