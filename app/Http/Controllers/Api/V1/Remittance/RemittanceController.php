<?php

namespace App\Http\Controllers\Api\V1\Remittance;

use App\Http\Controllers\Controller;
use App\Models\RemittanceEntry;
use App\Models\RemittancePage;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * Read-only mobile API mirror of the public Remittance page
 * (App\Http\Controllers\Web\PublicRemittanceController + the
 * resources/views/public/remittance/index.blade.php grid).
 *
 * Returns the admin-managed page header plus every is_active provider entry
 * (regardless of is_example, matching the web controller), with locale
 * resolution + logo/badge fallbacks mirrored verbatim from the blade closures.
 *
 * Public (no auth); gated by the `remittance` module via the route middleware.
 */
class RemittanceController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $isNe = $this->resolveLocale($request) === 'ne';

        $page = RemittancePage::query()->first() ?? new RemittancePage;
        $pc = $page->custom_fields ?? [];

        $entries = RemittanceEntry::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $providers = $entries->map(function (RemittanceEntry $entry) use ($isNe): array {
            $cf = $entry->custom_fields ?? [];

            $logoPath = $cf['logo'] ?? null;
            $logoUrl = (is_string($logoPath) && $logoPath !== '')
                ? Storage::disk('public')->url($logoPath)
                : null;

            $website = $cf['website'] ?? null;

            return [
                'id' => $entry->id,
                'name' => $this->localeValue($cf, 'name', $isNe),
                'description' => $this->localeValue($cf, 'description', $isNe),
                'logo_url' => $logoUrl,
                'badge_color' => (string) ($cf['badge_color'] ?? '#6B7280'),
                'badge_short_name' => (string) ($cf['badge_short_name'] ?? ''),
                'website' => (is_string($website) && $website !== '') ? $website : null,
                'sort_order' => (int) $entry->sort_order,
            ];
        })->values()->all();

        return ApiResponse::success([
            'page' => [
                'title' => $this->pageValue($pc, 'intro_title', $isNe),
                'subtitle' => $this->pageValue($pc, 'intro_subtitle', $isNe),
                'address' => $this->pageValue($pc, 'address', $isNe),
                'description' => $this->pageValue($pc, 'description', $isNe),
                'note' => $this->pageValue($pc, 'note', $isNe),
            ],
            'providers' => $providers,
        ]);
    }

    /**
     * Canonical API locale: ?lang=en|ne, defaulting to the app locale. Anything
     * that is not 'ne' collapses to English, mirroring the blade `$isNe` flag.
     */
    private function resolveLocale(Request $request): string
    {
        return $request->query('lang', app()->getLocale()) === 'ne' ? 'ne' : 'en';
    }

    /**
     * Resolve a page-header `{base}_{locale}` value, falling back to the other
     * locale, else ''. Mirrors the blade `$pcLocale` closure.
     *
     * @param  array<string, mixed>  $pc
     */
    private function pageValue(array $pc, string $base, bool $isNe): string
    {
        $primary = $isNe ? ($pc[$base.'_ne'] ?? null) : ($pc[$base.'_en'] ?? null);
        if ($primary === null || $primary === '') {
            $primary = $isNe ? ($pc[$base.'_en'] ?? null) : ($pc[$base.'_ne'] ?? null);
        }

        return (string) ($primary ?? '');
    }

    /**
     * Resolve an entry `{base}_{locale}` value, falling back to the other
     * locale, else ''. Mirrors the blade `$entryName` / `$entryDescription`
     * closures.
     *
     * @param  array<string, mixed>  $cf
     */
    private function localeValue(array $cf, string $base, bool $isNe): string
    {
        $primary = $isNe ? ($cf[$base.'_ne'] ?? null) : ($cf[$base.'_en'] ?? null);
        $fallback = $isNe ? ($cf[$base.'_en'] ?? null) : ($cf[$base.'_ne'] ?? null);

        return (string) (($primary !== null && $primary !== '') ? $primary : ($fallback ?? ''));
    }
}
