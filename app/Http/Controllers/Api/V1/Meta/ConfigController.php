<?php

namespace App\Http\Controllers\Api\V1\Meta;

use App\Http\Controllers\Controller;
use App\Support\Api\ApiResponse;
use App\Support\Settings\Settings;
use App\Support\Theme\Theme;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;

class ConfigController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return ApiResponse::success([
            'org' => [
                'name' => Settings::get('org.name_en'),
                'name_ne' => Settings::get('org.name_ne'),
                'phone' => Settings::get('org.phone'),
                'email' => Settings::get('org.email'),
                'address_en' => Settings::get('org.address_en'),
                'address_ne' => Settings::get('org.address_ne'),
                'signatures' => [
                    'chief_secretary' => $this->signatureUrl(Settings::get('org.signature.chief_secretary_path')),
                    'president' => $this->signatureUrl(Settings::get('org.signature.president_path')),
                ],
            ],
            'i18n' => [
                'default_locale' => Settings::defaultLocaleApp(),
                'supported_locales' => Settings::supportedLocales(),
            ],
            'features' => [
                'enable_push' => (bool) Settings::get('features.enable_push', true),
                'enable_sms' => (bool) Settings::get('features.enable_sms', false),
                'dashboard' => [
                    'show_notices' => (bool) Settings::get('features.dashboard.show_notices', true),
                    'show_news' => (bool) Settings::get('features.dashboard.show_news', true),
                    'show_prices' => (bool) Settings::get('features.dashboard.show_prices', true),
                    'show_media' => (bool) Settings::get('features.dashboard.show_media', true),
                    'show_downloads' => (bool) Settings::get('features.dashboard.show_downloads', true),
                    'show_notifications' => (bool) Settings::get('features.dashboard.show_notifications', true),
                ],
            ],
            'auth' => [
                // UI hint for the app's login screen. The backend login endpoint
                // stays permissive (phone OR email) regardless of this value.
                'login_mode' => Settings::loginMode(),
                'registration_requires_phone' => true,
                'otp_channel' => Settings::otpChannel(),
            ],
            'legal' => [
                'privacy_url' => Settings::get('legal.privacy_url'),
                'terms_url' => Settings::get('legal.terms_url'),
            ],
            'modules' => Settings::enabledModules(),
            'guest' => [
                'allow_browsing' => Settings::isGuestBrowsingEnabled(),
                'access' => Settings::guestAccessFlags(),
            ],
            'banners' => [
                'allowed_slots' => Settings::get('banners.allowed_slots', []),
            ],
            'marquee' => [
                'enabled' => (bool) Theme::get('theme.marquee.enabled', false),
                'background_hex' => Theme::get('theme.marquee.background_hex', '#C8102E'),
                'text_hex' => Theme::get('theme.marquee.text_hex', '#FFFFFF'),
            ],
            'payment' => [
                'qr_image_url' => $this->assetUrl(Settings::get('payment.qr_image_path')),
                'bank_details_en' => Settings::get('payment.bank_details_en'),
                'bank_details_ne' => Settings::get('payment.bank_details_ne'),
                'esewa_details_en' => Settings::get('payment.esewa_details_en'),
                'esewa_details_ne' => Settings::get('payment.esewa_details_ne'),
                'instructions_en' => Settings::get('payment.instructions_en'),
                'instructions_ne' => Settings::get('payment.instructions_ne'),
            ],
        ]);
    }

    /**
     * Resolve a stored asset path to an absolute URL. Already-absolute URLs
     * (how PaymentSettingsForm persists the QR) pass through unchanged; bare
     * storage paths are expanded via the public disk. Null/empty → null.
     */
    private function assetUrl(?string $path): ?string
    {
        if (! $path) {
            return null;
        }

        if (filter_var($path, FILTER_VALIDATE_URL)) {
            return $path;
        }

        return Storage::disk('public')->url($path);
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
