<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\BusinessListing;
use App\Models\BusinessListingFieldDefinition;
use App\Models\ProductListing;
use App\Services\ProductListings\ProductListingSettings;
use App\Support\Settings\Settings;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Public per-business detail page at /businesses/{slug}.
 *
 * Read-only. 404 unless the listing is active AND the
 * business_directory.public_enabled kill switch is not explicitly false.
 * The module:business_directory middleware handles module gating.
 */
class PublicBusinessShowController extends Controller
{
    public function __invoke(BusinessListing $listing): View
    {
        abort_unless($listing->isActive(), Response::HTTP_NOT_FOUND);

        $directory = Settings::getArray('business_directory', []);
        if (array_key_exists('public_enabled', $directory) && $directory['public_enabled'] === false) {
            abort(Response::HTTP_NOT_FOUND);
        }

        $listing->load([
            'category',
            'province',
            'district',
            'localLevel',
            'fieldValues.definition',
        ]);

        $locale = app()->getLocale();
        $localeKey = $locale === 'ne' ? 'name_ne' : 'name_en';

        // Public image custom-field values, keyed for cover/avatar resolution.
        $imageValues = $listing->fieldValues->filter(
            fn ($fv) => $fv->definition !== null
                && $fv->definition->is_public
                && $fv->definition->type === BusinessListingFieldDefinition::TYPE_IMAGE
                && $fv->value_image_path,
        );

        $matchImage = function (string ...$needles) use ($imageValues) {
            foreach ($imageValues as $fv) {
                $label = Str::lower((string) $fv->definition->label_en);
                foreach ($needles as $needle) {
                    if (Str::contains($label, $needle)) {
                        return $fv;
                    }
                }
            }

            return null;
        };

        $coverValue = $matchImage('banner', 'cover');
        $avatarValue = $matchImage('profile', 'logo');

        $coverUrl = $listing->banner_path
            ? Storage::disk('public')->url($listing->banner_path)
            : ($coverValue ? Storage::disk('public')->url($coverValue->value_image_path) : null);

        $avatarUrl = $avatarValue
            ? Storage::disk('public')->url($avatarValue->value_image_path)
            : null;

        // Custom fields consumed by the header are excluded from the Details card.
        $consumedIds = collect([$coverValue, $avatarValue])
            ->filter()
            ->pluck('id')
            ->all();

        $category = $listing->category
            ? ($listing->category->{$localeKey} ?: $listing->category->name_en)
            : null;
        $locationParts = array_filter([
            $listing->localLevel?->{$localeKey} ?: $listing->localLevel?->name_en,
            $listing->district?->{$localeKey} ?: $listing->district?->name_en,
            $listing->province?->{$localeKey} ?: $listing->province?->name_en,
        ]);
        $location = implode(', ', $locationParts);

        $description = trim(implode(' ', array_filter([
            $listing->business_name.($category ? ' — '.$category : '').'.',
            $location ? 'Located in '.$location.'.' : '',
            $listing->phone_primary ? 'Contact '.$listing->phone_primary.'.' : '',
        ])));

        $jsonLd = array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'LocalBusiness',
            'name' => $listing->business_name,
            'telephone' => $listing->phone_primary ?: null,
            'address' => $location ? [
                '@type' => 'PostalAddress',
                'addressLocality' => $listing->localLevel?->name_en,
                'addressRegion' => $listing->province?->name_en,
                'addressCountry' => 'NP',
            ] : null,
            'geo' => ($listing->gps_lat && $listing->gps_lng) ? [
                '@type' => 'GeoCoordinates',
                'latitude' => (string) $listing->gps_lat,
                'longitude' => (string) $listing->gps_lng,
            ] : null,
        ], fn ($v) => $v !== null);

        $products = (Settings::isModuleEnabled('product_listings') && ProductListingSettings::isPublicEnabled())
            ? ProductListing::query()->forBusiness($listing->id)->active()
                ->with(['primaryImage', 'category'])
                ->orderByDesc('approved_at')->orderByDesc('id')->take(24)->get()
            : collect();

        return view('public.businesses.show', [
            'listing' => $listing,
            'category' => $category,
            'location' => $location,
            'coverUrl' => $coverUrl,
            'avatarUrl' => $avatarUrl,
            'consumedFieldValueIds' => $consumedIds,
            'seoTitle' => $listing->business_name,
            'seoDescription' => $description,
            'seoImage' => $coverUrl ?: $avatarUrl,
            'jsonLd' => $jsonLd,
            'products' => $products,
        ]);
    }
}
