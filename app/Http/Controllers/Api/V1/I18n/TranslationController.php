<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\I18n;

use App\Http\Controllers\Controller;
use App\Models\Language;
use App\Support\Api\ApiResponse;
use App\Support\I18n\TranslationMap;
use App\Support\I18n\TranslationOverlay;
use App\Support\Settings\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Mobile-app dynamic i18n API (runs in TENANT context via subdomain).
 *
 *   GET /api/v1/i18n           → language registry for the picker.
 *   GET /api/v1/i18n/{locale}  → fully-resolved translation map for {locale}.
 *
 * The translation map is the compiled overlay (file ⊕ master ⊕ tenant) — the
 * same values `__()` returns with the overlay flag ON. When the flag is OFF the
 * map is still served (file values only), so apps can adopt the endpoint before
 * the flag flips; DB overrides only appear once the flag is ON.
 *
 * Caching: a strong ETag is derived from the overlay version + cache scope
 * (tenant) + locale + flag state. A matching `If-None-Match` short-circuits to
 * 304 Not Modified, so apps only re-download after a superadmin/tenant edits a
 * string (which bumps the overlay version). The bare overlay version is NOT a
 * valid 304 token on its own — it is a single global counter with no locale
 * term, so it cannot prove the client already holds THIS locale's bundle.
 */
class TranslationController extends Controller
{
    /**
     * Language registry for a language picker: active locale codes, native
     * names and the default. Drawn from the central Language registry, falling
     * back to the configured supported-locales list when the registry is empty.
     */
    public function index(Request $request): JsonResponse
    {
        $active = Settings::supportedLocales();
        $default = Settings::defaultLocale();
        $version = TranslationOverlay::version();

        $languages = Language::activeLanguages()
            ->map(fn (Language $language): array => [
                'code' => strtolower((string) $language->code),
                'name' => $language->name,
                'native_name' => $language->native_name,
                'is_default' => (bool) $language->is_default,
            ])
            ->filter(fn (array $row): bool => in_array($row['code'], $active, true))
            ->values();

        // Registry unseeded (flag-OFF file-only app): synthesise minimal rows
        // from the configured supported locales so the picker still works.
        if ($languages->isEmpty()) {
            $languages = collect($active)->map(fn (string $code): array => [
                'code' => $code,
                'name' => strtoupper($code),
                'native_name' => strtoupper($code),
                'is_default' => $code === $default,
            ])->values();
        }

        $etag = $this->etag('registry', $version, TranslationOverlay::enabled(), $active);

        if ($this->notModified($request, $etag)) {
            return $this->notModifiedResponse($etag);
        }

        return ApiResponse::success(
            [
                'default_locale' => $default,
                'active_locales' => $active,
                'version' => $version,
                'languages' => $languages->all(),
            ],
            ['count' => $languages->count()],
            Response::HTTP_OK,
            $this->cacheHeaders($etag),
        );
    }

    /**
     * Fully-resolved translation map for a single locale.
     */
    public function show(Request $request, string $locale): JsonResponse
    {
        $locale = strtolower($locale);
        $supported = Settings::supportedLocales();

        if (! in_array($locale, $supported, true)) {
            return ApiResponse::error(
                'locale_not_supported',
                "Locale '{$locale}' is not supported or not active.",
                ['supported' => $supported],
                Response::HTTP_NOT_FOUND,
            );
        }

        $version = TranslationOverlay::version();
        $enabled = TranslationOverlay::enabled();
        $etag = $this->etag($locale, $version, $enabled, $supported);

        // 304 short-circuit BEFORE compiling the (potentially large) map.
        if ($this->notModified($request, $etag)) {
            return $this->notModifiedResponse($etag);
        }

        $translations = TranslationMap::for($locale);

        return ApiResponse::success(
            [
                'locale' => $locale,
                'default_locale' => Settings::defaultLocale(),
                'version' => $version,
                'active_locales' => $supported,
                'translations' => $translations,
            ],
            ['count' => count($translations), 'dynamic' => $enabled],
            Response::HTTP_OK,
            $this->cacheHeaders($etag),
        );
    }

    /**
     * A strong ETag that changes whenever the resolved map could change:
     * overlay version bump, tenant scope, locale, flag flip, or the active
     * locale set.
     *
     * @param  array<int, string>  $locales
     */
    private function etag(string $locale, int $version, bool $enabled, array $locales): string
    {
        $seed = implode(':', [
            TranslationOverlay::scopeKey(),
            $locale,
            'v'.$version,
            $enabled ? 'on' : 'off',
            implode(',', $locales),
        ]);

        return '"'.sha1($seed).'"';
    }

    /**
     * Whether the client already holds THIS representation, proven by a matching
     * locale-seeded `If-None-Match` ETag.
     *
     * A bare `?v=` version is deliberately NOT honoured: the overlay version is a
     * single global counter (identical across locales) with no locale term, so
     * echoing it back cannot prove the client has already downloaded THIS locale.
     * Trusting it would 304-with-empty-body a locale the client never fetched
     * (e.g. `GET /ko?v=<en's version>`). Only the ETag, which folds in the
     * locale, is a safe 304 token.
     */
    private function notModified(Request $request, string $etag): bool
    {
        $ifNoneMatch = (string) $request->headers->get('If-None-Match', '');

        return $ifNoneMatch !== '' && str_contains($ifNoneMatch, trim($etag, '"'));
    }

    private function notModifiedResponse(string $etag): JsonResponse
    {
        return new JsonResponse(null, Response::HTTP_NOT_MODIFIED, $this->cacheHeaders($etag));
    }

    /**
     * @return array<string, string>
     */
    private function cacheHeaders(string $etag): array
    {
        return [
            'ETag' => $etag,
            'Cache-Control' => 'private, no-cache, must-revalidate',
        ];
    }
}
