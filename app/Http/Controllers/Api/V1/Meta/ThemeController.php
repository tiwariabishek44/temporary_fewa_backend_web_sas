<?php

namespace App\Http\Controllers\Api\V1\Meta;

use App\Http\Controllers\Controller;
use App\Models\ThemeSetting;
use App\Support\Api\ApiResponse;
use App\Support\Settings\Settings;
use App\Support\Theme\Theme;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Arr;

class ThemeController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $themeSettings = ThemeSetting::query()->get()->keyBy('key');
        $paletteColors = Theme::colors();

        $iconStyle = optional($themeSettings['icon.style'] ?? null)->value_string ?? 'outline';

        $logoPrimaryPath = optional($themeSettings['theme.logo.primary_path'] ?? null)->value_string;
        $faviconPath = optional($themeSettings['theme.logo.favicon_path'] ?? null)->value_string;

        $navigation = [
            'topbar_background_hex' => $paletteColors['topbar_background'],
            'footer_background_hex' => $paletteColors['footer_background'],
            'contact_numbers' => array_values(array_filter([
                Settings::get('org.phone_primary', Settings::get('org.phone')),
                Settings::get('org.phone_secondary'),
            ])),
            'support_email' => Settings::get('org.email'),
            'social_links' => Arr::where([
                'facebook' => Settings::get('org.social.facebook'),
                'instagram' => Settings::get('org.social.instagram'),
                'youtube' => Settings::get('org.social.youtube'),
                'x' => Settings::get('org.social.x'),
                'tiktok' => Settings::get('org.social.tiktok'),
            ], fn ($value) => filled($value)),
            'logo_primary_url' => Theme::assetUrl($logoPrimaryPath, 'icons/logo.png'),
            'favicon_url' => Theme::assetUrl($faviconPath, 'icons/favicon.png'),
        ];

        return ApiResponse::success([
            'theme' => [
                'palette' => Theme::selectedPalette(),
                'brand' => [
                    'primary' => $paletteColors['primary'],
                    'secondary' => $paletteColors['secondary'],
                    'accent' => $paletteColors['accent'],
                ],
                'colors' => $paletteColors,
                'icon_style' => $iconStyle,
            ],
            'navigation' => $navigation,
        ]);
    }
}
