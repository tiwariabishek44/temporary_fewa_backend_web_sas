<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProfessionalResource extends JsonResource
{
    public bool $includeCustomFields = false;

    public function toArray(Request $request): array
    {
        $payload = [
            'id' => $this->id,
            'category_id' => $this->professional_category_id,
            'category' => $this->whenLoaded('category', fn () => [
                'id' => $this->category->id,
                'name_en' => $this->category->name_en,
                'name_ne' => $this->category->name_ne,
            ]),
            'status' => $this->status,
            'full_name' => $this->full_name,
            'license_number' => $this->license_number,
            'email' => $this->email,
            'phone' => $this->phone,
            // Public directory images. `photo_url` resolves the 1:1 profile File
            // (falling back to the legacy `photo_path`); `cover_url` resolves the
            // 16:9 cover File. Both null when unset.
            'photo_url' => $this->resource->photoUrl(),
            'cover_url' => $this->resource->coverUrl(),
            'address' => $this->address,
            // Legacy free-text fallbacks (kept for backward-compat with pre-FK
            // records). The resolved FK triple lives under `location` below.
            'city' => $this->city,
            'district' => $this->district,
            // Real location FK triple, nested to match the app's single-`location`
            // convention (BusinessListingResource / NearbyBusinessResource).
            'location' => [
                'province_id' => $this->province_id,
                'district_id' => $this->district_id,
                'local_level_id' => $this->local_level_id,
                'province' => $this->locationNode('province'),
                // `district()` is a relation while `district` is a legacy free-text
                // attribute, so resolve the relation through the model directly.
                'district' => $this->locationNode('district'),
                'local_level' => $this->locationNode('localLevel'),
            ],
        ];
        if ($this->includeCustomFields) {
            $payload['custom_fields'] = $this->filterPublicCustomFields();
            $payload['custom_fields_bs'] = $this->filterPublicCustomFieldsBs();
            $payload['rejection_reason'] = $this->rejection_reason;
            $payload['approved_at'] = $this->approved_at?->toIso8601String();
        }

        return $payload;
    }

    public function withCustom(bool $on = true): self
    {
        $this->includeCustomFields = $on;

        return $this;
    }

    /**
     * Resolve a location relation (province / district / localLevel) to a
     * compact `{id, name_en, name_ne}` node, or null when the FK is unset.
     * Lazily loads the relation so callers don't have to eager-load every node.
     */
    private function locationNode(string $relation): ?array
    {
        if (! $this->resource->relationLoaded($relation)) {
            $this->resource->load($relation);
        }

        $model = $this->resource->getRelation($relation);

        if (! $model) {
            return null;
        }

        return [
            'id' => $model->id,
            'name_en' => $model->name_en,
            'name_ne' => $model->name_ne,
        ];
    }

    private function filterPublicCustomFields(): array
    {
        $values = $this->custom_fields ?? [];
        if (! $this->resource->relationLoaded('category')) {
            $this->resource->load('category.fieldDefinitions');
        }
        if (! $this->category || ! $this->category->relationLoaded('fieldDefinitions')) {
            return [];
        }
        $publicKeys = $this->category->fieldDefinitions
            ->where('public_visible', true)
            ->pluck('key')->all();

        return array_intersect_key($values, array_flip($publicKeys));
    }

    /**
     * Return a map of { fieldKey => {y,m,d} } for every public date field
     * that has a stored BS sibling (key.'__bs') in custom_fields.
     * Only date-typed fields are considered — other field types cannot have a
     * meaningful BS sibling, and any stray __bs-shaped key is skipped.
     * Visibility filtering mirrors filterPublicCustomFields().
     */
    private function filterPublicCustomFieldsBs(): array
    {
        $values = $this->custom_fields ?? [];
        if (! $this->resource->relationLoaded('category')) {
            $this->resource->load('category.fieldDefinitions');
        }
        if (! $this->category || ! $this->category->relationLoaded('fieldDefinitions')) {
            return [];
        }

        $result = [];
        foreach ($this->category->fieldDefinitions->where('public_visible', true) as $field) {
            if ($field->type !== 'date') {
                continue;
            }
            $siblingKey = $field->key.'__bs';
            if (isset($values[$siblingKey]) && is_array($values[$siblingKey])) {
                $result[$field->key] = $values[$siblingKey];
            }
        }

        return $result;
    }
}
