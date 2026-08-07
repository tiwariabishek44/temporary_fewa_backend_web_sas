<?php

namespace App\Http\Resources;

use App\Models\NcdaBusinessListing;
use App\Models\NcdaBusinessListingFieldDefinition;
use App\Models\NcdaBusinessListingFieldValue;
use App\Support\I18n\LocalePicker;
use App\Support\I18n\ApiLocale;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * Serializes a NcdaBusinessListing for the public + member API (fork of
 * BusinessListingResource).
 *
 * Field values are emitted as an `items` list (one entry per definition)
 * with the definition's `key`, `label`, and `type` inlined so consumers
 * can render without a second fields-schema call.
 *
 * Pass `?include_all_locales=1` (handled upstream) to surface both
 * `*_en` and `*_ne` labels.
 *
 * @property NcdaBusinessListing $resource
 */
class NcdaBusinessListingResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $locale = ApiLocale::resolve($request);

        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'owner_user_id' => $this->user_id,
            'business_name' => $this->business_name,
            'phone_primary' => $this->phone_primary,
            'status' => $this->status,
            // Fixed business identity images. `cover_image_url` and
            // `banner_image_url` are aliases of the same banner file
            // (cover_* kept for nearby-API parity; banner_* is the canonical
            // name). `profile_image_url` is the square avatar/logo.
            'cover_image_url' => $this->publicUrl($this->banner_path),
            'banner_image_url' => $this->publicUrl($this->banner_path),
            'profile_image_url' => $this->publicUrl($this->profile_image_path),
            'category' => $this->whenLoaded('category', function () use ($locale) {
                if ($this->category === null) {
                    return null;
                }

                return [
                    'id' => $this->category->id,
                    'name' => $this->category->localized('name', $locale),
                    'slug' => $this->category->slug,
                ];
            }),
            'location' => [
                'province_id' => $this->province_id,
                'district_id' => $this->district_id,
                'local_level_id' => $this->local_level_id,
                'province' => $this->whenLoaded('province', fn () => $this->localizedName($this->province, $locale)),
                'district' => $this->whenLoaded('district', fn () => $this->localizedName($this->district, $locale)),
                'local_level' => $this->whenLoaded('localLevel', fn () => $this->localizedName($this->localLevel, $locale)),
            ],
            'gps' => $this->gps_lat !== null && $this->gps_lng !== null
                ? ['lat' => (float) $this->gps_lat, 'lng' => (float) $this->gps_lng]
                : null,
            'fields' => $this->buildFields($locale),
            'submitted_at' => $this->submitted_at?->toIso8601String(),
            'approved_at' => $this->approved_at?->toIso8601String(),
            'rejected_at' => $this->rejected_at?->toIso8601String(),
            'reject_reason' => $this->reject_reason,
            'unlisted_at' => $this->unlisted_at?->toIso8601String(),
        ];
    }

    /**
     * Build the inlined `fields` payload — one entry per definition that
     * has a populated value for this listing.
     *
     * @return array<int, array<string, mixed>>
     */
    private function buildFields(string $locale): array
    {
        if (! $this->relationLoaded('fieldValues')) {
            return [];
        }

        return $this->fieldValues
            ->filter(fn (NcdaBusinessListingFieldValue $fv) => $fv->definition !== null)
            ->map(function (NcdaBusinessListingFieldValue $fv) use ($locale) {
                $def = $fv->definition;

                return [
                    'key' => $def->key,
                    'label' => $def->localized('label', $locale),
                    'type' => $def->type,
                    'value' => $this->resolveFieldValue($fv, $def),
                ];
            })
            ->values()
            ->all();
    }

    private function resolveFieldValue(NcdaBusinessListingFieldValue $fv, NcdaBusinessListingFieldDefinition $def): mixed
    {
        return match ($def->type) {
            NcdaBusinessListingFieldDefinition::TYPE_NUMBER => $fv->value_number !== null ? (float) $fv->value_number : null,
            NcdaBusinessListingFieldDefinition::TYPE_IMAGE => $fv->value_image_path
                ? Storage::disk('public')->url($fv->value_image_path)
                : null,
            default => $fv->value_text,
        };
    }

    /**
     * Resolve a public-disk storage path to a fully-qualified URL, or null
     * when the listing has no image stored for that slot.
     */
    private function publicUrl(?string $path): ?string
    {
        return $path ? Storage::disk('public')->url($path) : null;
    }

    private function localizedName(?object $model, string $locale): ?string
    {
        if ($model === null) {
            return null;
        }

        return LocalePicker::fromModel($model, 'name', $locale);
    }
}
