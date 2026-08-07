<?php

namespace App\Support\Medicines;

use App\Services\Medicines\MedicineCatalogSettings;
use Illuminate\Http\Request;

/**
 * Medicine Catalog v2 §7.3 — the six public-visibility flags, and the ONE place
 * that decides whether a given viewer may see the thing behind one.
 *
 * ## The flags are gates, not hints
 * Every flag answers exactly one question: "may an ANONYMOUS visitor see this?".
 * An authenticated viewer is never gated by them — §7.3's switches are worded
 * "on/off switches for anonymous (not-logged-in) visitors", and the
 * supplier-phone flag is only coherent under that reading (it is literally named
 * `..._requires_login`).
 *
 * The five PAGE flags are enforced as ROUTE middleware
 * (App\Http\Middleware\EnsureMedicineCatalogVisible) so the DATA is unreachable
 * rather than merely unrendered, plus at the two places a gate cannot be a route:
 *
 *   - `brands` also gates the brand sub-list EMBEDDED in a generic payload. A
 *     route gate cannot express "this list, inside that response" — so
 *     GenericDetailResource and the public generic page ask allows() directly and
 *     OMIT the brands. A view-level @if would leave the rows in the JSON.
 *   - `supplier_phone_requires_login` is not a page at all. It rides inside the
 *     supplier list, which the `supplier_directory` flag already gated, and
 *     removes the phone column for anonymous viewers.
 *
 * ## Why the guard reads TWO guards
 * `$request->user()` resolves the DEFAULT guard (`web`). On a tenant-API route
 * that is deliberately NOT behind `auth:sanctum` — which is every public catalog
 * endpoint after Wave 3's public-vs-auth ruling — that would miss a perfectly
 * valid bearer token and redact for a logged-in app user. `sanctum` is asked
 * FIRST because it is the guard the mobile client actually authenticates with;
 * `web` covers the public website's session.
 *
 * Both guards resolve fine WITHOUT their auth middleware in the pipeline — the
 * driver reads the token/session on demand. That is exactly what makes an
 * "anonymous-allowed but auth-aware" endpoint possible at all.
 */
final class CatalogVisibility
{
    /** The generic drug library — /medicines and medicines/generics*. */
    public const GENERIC_LIBRARY = 'generic_library';

    /** The definitions / terminology page. */
    public const DEFINITIONS = 'definitions';

    /** Brands: the brand pages AND the brand sub-list under each generic. */
    public const BRANDS = 'brands';

    /** Company pages. */
    public const COMPANIES = 'companies';

    /** The supplier contact directory — who stocks a brand. */
    public const SUPPLIER_DIRECTORY = 'supplier_directory';

    /**
     * SEPARATE from SUPPLIER_DIRECTORY, by §7.3's explicit wording: a tenant may
     * publish the supplier list to the world and still hold the phone numbers
     * back until login. Never fold these two into one flag.
     */
    public const SUPPLIER_PHONE_REQUIRES_LOGIN = 'supplier_phone_requires_login';

    /**
     * The flags that gate a whole page/endpoint, and so can ride on route
     * middleware. SUPPLIER_PHONE_REQUIRES_LOGIN is deliberately NOT here: it is
     * not a page, and it INVERTS (true = withhold), so route-gating on it would
     * mean "hide the supplier list whenever phones need a login" — the opposite
     * of what it says.
     *
     * @return list<string>
     */
    public static function pageFlags(): array
    {
        return [
            self::GENERIC_LIBRARY,
            self::DEFINITIONS,
            self::BRANDS,
            self::COMPANIES,
            self::SUPPLIER_DIRECTORY,
        ];
    }

    public static function isPageFlag(string $flag): bool
    {
        return in_array($flag, self::pageFlags(), true);
    }

    /** Is there a logged-in human behind this request, on either guard? */
    public static function viewerIsAuthenticated(?Request $request = null): bool
    {
        $request ??= request();

        return $request->user('sanctum') !== null || $request->user('web') !== null;
    }

    /**
     * May THIS viewer see the thing `$flag` guards?
     *
     * Authenticated → always. Anonymous → only when the tenant switched the flag
     * on. An unknown flag is denied: MedicineCatalogSettings::isPubliclyVisible()
     * returns false for a key it does not know, and a typo must fail CLOSED.
     */
    public static function allows(string $flag, ?Request $request = null): bool
    {
        return self::viewerIsAuthenticated($request)
            || MedicineCatalogSettings::isPubliclyVisible($flag);
    }

    /**
     * May this viewer see supplier phone numbers?
     *
     * Note the inversion: the setting says whether login is REQUIRED, so an
     * anonymous viewer is refused precisely when the flag is ON. Callers must go
     * through here rather than reading the setting, or half of them will get the
     * polarity backwards.
     */
    public static function supplierPhoneVisible(?Request $request = null): bool
    {
        return self::viewerIsAuthenticated($request)
            || ! MedicineCatalogSettings::supplierPhoneRequiresLogin();
    }
}
