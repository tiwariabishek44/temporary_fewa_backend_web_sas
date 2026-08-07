<?php

namespace App\Http\Resources;

use App\Models\NcdaBusinessListingFieldDefinition;
use App\Support\I18n\ApiLocale;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Serializes a NcdaBusinessListingFieldDefinition for the API consumers that
 * need to render the dynamic submission form (mobile app, third-party
 * integrations). Fork of BusinessFieldDefinitionResource.
 *
 * @property NcdaBusinessListingFieldDefinition $resource
 */
class NcdaBusinessFieldDefinitionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $locale = ApiLocale::resolve($request);

        return [
            'id' => $this->id,
            'key' => $this->key,
            'label' => $this->localized('label', $locale),
            'label_en' => $this->label_en,
            'label_ne' => $this->label_ne,
            'type' => $this->type,
            'is_required' => (bool) $this->is_required,
            'is_public' => (bool) $this->is_public,
            'options' => $this->options_json ?? [],
            'sort_order' => (int) $this->sort_order,
        ];
    }
}
