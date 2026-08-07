<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\ServiceFieldDefinition;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * Public Services catalogue — a single table page listing the services an
 * admin created, gated by the `services` module (via the route group's
 * `module:services` middleware → 404 when off).
 *
 * Columns = Category + every ServiceFieldDefinition (in sort_order). There is
 * no per-field visibility flag and no per-service detail page (table only) —
 * see docs/superpowers/specs/2026-06-21-services-public-and-admin-hub-design.md.
 */
class PublicServicesController extends Controller
{
    public function index(Request $request): View
    {
        // The field definitions are the table's columns, in admin sort order.
        $allFields = ServiceFieldDefinition::query()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        // Filter tabs: active categories only, in sort order.
        $categories = ServiceCategory::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        // Optional ?category=<id> filter. Only honour it when it points at an
        // active category we actually surface as a tab; otherwise fall back to
        // "all" so a stale/hidden id never yields a confusing empty table.
        $selectedCategory = $request->integer('category') ?: null;
        if ($selectedCategory !== null && ! $categories->contains('id', $selectedCategory)) {
            $selectedCategory = null;
        }

        $services = Service::query()
            ->where('is_active', true)
            ->where('is_example', false)
            ->with('category')
            ->when($selectedCategory !== null, fn ($q) => $q->where('service_category_id', $selectedCategory))
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        // ── Language filtering ────────────────────────────────────────────────
        // Fields whose key ends with '_en' or '_ne' are locale-specific.
        // Neutral fields (no suffix) are always included.
        // For locale-suffixed fields, group by base key. For each base:
        //   - Include the field matching the current locale.
        //   - If no field exists for the current locale, include the other-locale
        //     field as a fallback (so we never silently drop the only value).
        $locale = app()->getLocale(); // 'en' or 'ne'

        $groupedByBase = [];   // base_key => ['en' => field|null, 'ne' => field|null]
        $neutralFields = [];   // fields with no locale suffix

        foreach ($allFields as $field) {
            $key = $field->key;
            if (str_ends_with($key, '_en')) {
                $base = substr($key, 0, -3);
                $groupedByBase[$base]['en'] = $groupedByBase[$base]['en'] ?? $field;
            } elseif (str_ends_with($key, '_ne')) {
                $base = substr($key, 0, -3);
                $groupedByBase[$base]['ne'] = $groupedByBase[$base]['ne'] ?? $field;
            } else {
                $neutralFields[] = $field;
            }
        }

        // Build the locale-filtered field list, preserving original sort order.
        $otherLocale = $locale === 'en' ? 'ne' : 'en';
        $localeSuffixedFields = [];

        foreach ($groupedByBase as $variants) {
            if (isset($variants[$locale])) {
                $localeSuffixedFields[] = $variants[$locale];
            } elseif (isset($variants[$otherLocale])) {
                // Fallback: no field for current locale → show the other one.
                $localeSuffixedFields[] = $variants[$otherLocale];
            }
        }

        // Merge neutrals + locale-suffixed, then re-sort by sort_order → id to
        // restore original ordering (grouping above may scramble sequence).
        $combined = array_merge($neutralFields, $localeSuffixedFields);
        usort($combined, function ($a, $b) {
            if ($a->sort_order !== $b->sort_order) {
                return $a->sort_order <=> $b->sort_order;
            }

            return $a->id <=> $b->id;
        });

        // ── Empty-column pruning ──────────────────────────────────────────────
        // Drop fields where EVERY service has an empty value for that field's key.
        // "Non-empty" = not null, not '', not []. For boolean: only `true` counts.
        $fields = array_values(array_filter($combined, function ($field) use ($services) {
            foreach ($services as $service) {
                $value = ($service->custom_fields ?? [])[$field->key] ?? null;
                if ($field->type === 'boolean') {
                    if ($value === true) {
                        return true;
                    }
                } elseif (is_array($value)) {
                    if (! empty($value)) {
                        return true;
                    }
                } elseif ($value !== null && $value !== '') {
                    return true;
                }
            }

            return false;
        }));

        return view('public.services.index', [
            'services' => $services,
            'fields' => $fields,
            'categories' => $categories,
            'selectedCategory' => $selectedCategory,
        ]);
    }
}
