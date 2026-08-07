<?php

namespace App\Services\Services;

use App\Models\ServiceFieldDefinition;

class ServiceFieldValidator
{
    /** @return array<string, array<int, string>> */
    public function rulesFor(): array
    {
        $rules = [];
        foreach (ServiceFieldDefinition::query()->orderBy('sort_order')->orderBy('id')->get() as $def) {
            $rules["custom_fields.{$def->key}"] = $this->rulesForDefinition($def);
            if ($def->type === 'multiselect') {
                $opts = $this->optionValues($def);
                $rules["custom_fields.{$def->key}.*"] = $opts === '' ? ['string'] : ['string', 'in:'.$opts];
            }
        }

        return $rules;
    }

    /** @return array<int, string> */
    private function rulesForDefinition(ServiceFieldDefinition $def): array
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
            default => $base,
        };
    }

    /** Guard against a bare `in:` when a select has no options. */
    private function selectRule(ServiceFieldDefinition $def): array
    {
        $opts = $this->optionValues($def);

        return $opts === '' ? ['string'] : ['string', 'in:'.$opts];
    }

    private function optionValues(ServiceFieldDefinition $def): string
    {
        return collect($def->options ?? [])->pluck('value')->filter()->implode(',');
    }
}
