<?php

namespace App\Support\I18n;

use App\Support\Settings\Settings;
use Illuminate\Http\Request;

/**
 * Single source of truth for the response locale on `/api/v1/*` endpoints.
 *
 * Resolution order — first SUPPORTED candidate wins:
 *   1. `?lang=`          — canonical, cache-friendly, unchanged public contract.
 *   2. `Accept-Language` — honoured as a FALLBACK only (see below).
 *   3. Settings::defaultLocaleApp() — the tenant's configured app default.
 *
 * ## Why the header is now honoured
 *
 * `docs/20-architecture/api_conventions.md` used to ban the header outright,
 * on the stated premise that "the Flutter mobile app already sends `?lang=` on
 * every request". That premise is FALSE. The mobile API client attaches
 * `Accept-Language` to every request from a shared Dio interceptor, but the
 * business-directory repository issues `GET /api/v1/directory/categories` with
 * no query string at all — so the locale was silently dropped and Nepali users
 * saw English category names ("Importer" instead of "आयातकर्ता").
 *
 * Reading the header as a fallback fixes that class of bug for every client at
 * once, instead of waiting on a release of each app.
 *
 * ## Why this is safe for caches
 *
 * The original objection was cache-key poisoning, and it is a real hazard — but
 * only for responses a SHARED cache may store. Two properties contain it:
 *
 *   - `?lang=` still WINS. Every URL that carries it returns exactly what it
 *     returns today, so existing cache entries keep their meaning. The locale
 *     only becomes header-dependent for requests that previously could not
 *     express a locale at all.
 *   - Publicly cacheable responses advertise `Vary: Accept-Language`
 *     (see App\Http\Middleware\PublicCacheControl), so a proxy/CDN segments by
 *     the header instead of serving one locale's body to the other's clients.
 *
 * The business-directory routes this currently backs are not publicly cached at
 * all (no `cache.public` middleware), so they carry no cache risk today.
 */
final class ApiLocale
{
    /**
     * Resolve the locale to serialise bilingual (`_en` / `_ne`) fields in.
     */
    public static function resolve(Request $request): string
    {
        $supported = Settings::supportedLocales();

        $candidates = [
            $request->query('lang'),
            $request->header('Accept-Language'),
        ];

        foreach ($candidates as $candidate) {
            $locale = self::normalise($candidate);

            if ($locale !== null && in_array($locale, $supported, true)) {
                return $locale;
            }
        }

        return Settings::defaultLocaleApp();
    }

    /**
     * Reduce a raw candidate to a bare primary subtag (`ne`).
     *
     * Handles the shapes a real `Accept-Language` header arrives in:
     * `ne`, `ne-NP`, `ne_NP`, and RFC-7231 quality lists such as
     * `ne-NP,ne;q=0.9,en;q=0.8`. Only the FIRST tag is considered — clients
     * send their single active locale, so full q-value negotiation would be
     * ceremony without a caller.
     */
    private static function normalise(mixed $value): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        // "ne-NP,ne;q=0.9" -> "ne-NP;q=0.9" -> "ne-NP" -> "ne"
        $first = trim(explode(',', $value)[0]);
        $first = trim(explode(';', $first)[0]);
        $primary = strtolower((string) (preg_split('/[-_]/', $first)[0] ?? ''));

        return $primary !== '' ? $primary : null;
    }
}
