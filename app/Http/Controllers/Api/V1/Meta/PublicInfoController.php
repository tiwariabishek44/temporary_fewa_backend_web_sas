<?php

namespace App\Http\Controllers\Api\V1\Meta;

use App\Http\Controllers\Controller;
use App\Support\Api\ApiResponse;
use App\Support\Settings\Settings;
use App\Support\Theme\Theme;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;

class PublicInfoController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $supportedLocales = Settings::supportedLocales();
        $defaultLocale = Settings::defaultLocaleApp();

        $locale = strtolower((string) $request->query('lang', $defaultLocale));
        if (! in_array($locale, $supportedLocales, true)) {
            $locale = $defaultLocale;
        }

        $organization = [
            'name' => $this->valueForLocale('org.name', $locale) ?? '',
            'name_en' => Settings::get('org.name_en'),
            'name_ne' => Settings::get('org.name_ne'),
            'address' => $this->valueForLocale('org.address', $locale),
            'address_en' => Settings::get('org.address_en'),
            'address_ne' => Settings::get('org.address_ne'),
            'established_year' => Settings::getInt('org.established_year'),
            'signatures' => [
                'chief_secretary' => $this->signatureUrl(Settings::get('org.signature.chief_secretary_path')),
                'president' => $this->signatureUrl(Settings::get('org.signature.president_path')),
            ],
        ];

        $contact = [
            'phone_primary' => Settings::get('org.phone_primary', Settings::get('org.phone')),
            'phone_secondary' => Settings::get('org.phone_secondary'),
            'email' => Settings::get('org.email'),
            'social_links' => Arr::where([
                'facebook' => Settings::get('org.social.facebook'),
                'instagram' => Settings::get('org.social.instagram'),
                'youtube' => Settings::get('org.social.youtube'),
                'x' => Settings::get('org.social.x'),
                'tiktok' => Settings::get('org.social.tiktok'),
            ], fn ($value) => filled($value)),
        ];

        $branding = [
            'logos' => [
                'primary' => Theme::assetUrl(Theme::get('theme.logo.primary_path'), 'icons/logo.png'),
                'favicon' => Theme::assetUrl(Theme::get('theme.logo.favicon_path'), 'icons/favicon.png'),
            ],
        ];

        $features = [
            'enable_push' => Settings::getBool('features.enable_push', true),
            'enable_sms' => Settings::getBool('features.enable_sms', false),
            'dashboard' => [
                'show_notices' => Settings::getBool('features.dashboard.show_notices', true),
                'show_news' => Settings::getBool('features.dashboard.show_news', true),
                'show_prices' => Settings::getBool('features.dashboard.show_prices', true),
                'show_media' => Settings::getBool('features.dashboard.show_media', true),
                'show_downloads' => Settings::getBool('features.dashboard.show_downloads', true),
                'show_notifications' => Settings::getBool('features.dashboard.show_notifications', true),
            ],
        ];

        $localization = [
            'default_locale' => $defaultLocale,
            'supported_locales' => $supportedLocales,
        ];

        return ApiResponse::success([
            'organization' => $organization,
            'contact' => $contact,
            'branding' => $branding,
            'features' => $features,
            'localization' => $localization,
        ], [
            'locale' => $locale,
        ]);
    }

    private function valueForLocale(string $baseKey, string $locale): ?string
    {
        $localizedKey = sprintf('%s_%s', $baseKey, $locale);
        $value = Settings::get($localizedKey);

        if (filled($value)) {
            return $value;
        }

        return Settings::get($baseKey.'_en');
    }

    private function signatureUrl(?string $path): ?string
    {
        if (! $path) {
            return null;
        }

        if (filter_var($path, FILTER_VALIDATE_URL)) {
            return $path;
        }

        return Storage::disk('public')->url($path);
    }
}
