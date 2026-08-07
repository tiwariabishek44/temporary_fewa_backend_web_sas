<?php

namespace App\Services\Remittance;

use App\Models\RemittanceFieldDefinition;

class RemittanceFieldValidator
{
    /**
     * Build the custom_fields validation rules for a given scope ('page'|'entry').
     *
     * @return array<string, array<int, string>>
     */
    public function rulesFor(string $scope = 'entry'): array
    {
        $rules = [];
        foreach (RemittanceFieldDefinition::query()->where('scope', $scope)->orderBy('sort_order')->orderBy('id')->get() as $def) {
            $rules["custom_fields.{$def->key}"] = $this->rulesForDefinition($def);
            if ($def->type === 'multiselect') {
                $opts = $this->optionValues($def);
                $rules["custom_fields.{$def->key}.*"] = $opts === '' ? ['string'] : ['string', 'in:'.$opts];
            }
        }

        return $rules;
    }

    /** @return array<int, string> */
    private function rulesForDefinition(RemittanceFieldDefinition $def): array
    {
        $base = $def->required ? ['required'] : ['nullable'];

        return match ($def->type) {
            'text' => array_merge($base, ['string', 'max:1000']),
            'textarea' => array_merge($base, ['string', 'max:10000']),
            'number' => array_merge($base, ['numeric']),
            'date' => array_merge($base, ['array']),
            'boolean' => array_merge($base, ['boolean']),
            'multiselect' => array_merge($base, ['array']),
            'select' => array_merge($base, $this->selectRule($def)),
            // image stores a PATH STRING (the upload itself is validated separately
            // via the pendingImages.{key} rule in the Livewire form).
            'image' => array_merge($base, ['string', 'max:500']),
            'url' => array_merge($base, ['string', 'url', 'max:500']),
            'color' => array_merge($base, ['string', 'regex:/^#[0-9A-Fa-f]{6}$/', 'max:7']),
            default => $base,
        };
    }

    /** Guard against a bare `in:` when a select has no options. */
    private function selectRule(RemittanceFieldDefinition $def): array
    {
        $opts = $this->optionValues($def);

        return $opts === '' ? ['string'] : ['string', 'in:'.$opts];
    }

    private function optionValues(RemittanceFieldDefinition $def): string
    {
        return collect($def->options ?? [])->pluck('value')->filter()->implode(',');
    }
}
