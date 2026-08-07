# Activities Module — Final Fix Report

**Branch:** `feature/activities`
**Date:** 2026-06-19

## Commits

| SHA | Subject |
|-----|---------|
| `47f1a560` | fix(activities): wire public Our Works nav (MenuTree default + route) |
| `6370c129` | fix(activities): lightbox navigates full gallery + bilingual public chrome |
| `8da44846` | fix(activities): API active-category gate, tagger dedup, test hardening |

---

## FIX 1 — MenuTree Public Nav ("Our Works")

**Files:** `app/Support/Cms/MenuTree.php`, `tests/Feature/Cms/MenuTreeTest.php`

- Added `['id' => 'page.activities', 'page_key' => 'activities', 'label_en' => 'Our Works', 'label_ne' => __('activities.our_works'), 'module' => 'activities', 'placement' => 'navbar']` to `defaultTree()`.
- Added `'activities' => ['route' => 'public.activities.index', 'active_pattern' => 'public.activities.*']` to `pageKeyRoute()`.
- `knownPages()` derives from `defaultTree()` — no separate change needed.
- `reconcileModuleDefaults()` will auto-inject the node for established tenants with frozen menus once the `activities` module is enabled.
- **MenuTree verification:** 3 new tests all PASS — `default_tree_contains_activities_node`, `activities_page_key_route_returns_correct_info`, `activities_node_has_required_labels`.

---

## FIX 2 — Lightbox Navigates Full Gallery

**Files:** `resources/views/components/activities/post-card.blade.php`, `resources/views/public/activities/index.blade.php`, `resources/views/public/activities/show.blade.php`

- Added `<script type="application/json" data-activity-gallery="act-{id}">{!! json_encode(ALL images) !!}</script>` block after each activity's mosaic in both `post-card.blade.php` (feed) and `show.blade.php` (detail). `{!! !!}` used intentionally — `<script type="application/json">` content must not be HTML-encoded.
- Updated lightbox JS in `index.blade.php`: reads from `galleryMap` populated by JSON blocks; falls back to DOM tiles for activities without a block. Gallery is per-group (activity), enabling correct multi-card navigation.
- Updated lightbox JS in `show.blade.php`: loads from the single JSON block (`data-activity-gallery`), falls back to DOM tiles. Tile click handlers now use `lightboxIndex` (0-based) so clicking the +N overlay opens at index 3 and the user can swipe through 4+.
- **Test:** `test_index_renders_full_gallery_json_when_activity_has_more_than_4_photos` — creates 5 photos, requests `/our-works`, asserts JSON block is present and contains all 5 items. PASS.

---

## FIX 3 — API Active-Category Gate

**Files:** `app/Http/Controllers/Api/V1/Activities/ActivityController.php`

Added to both `index()` and `show()`:
```php
->where(fn ($q) => $q->whereNull('activity_category_id')
    ->orWhereHas('category', fn ($c) => $c->where('is_active', true)))
```

This mirrors the web controller (`PublicActivitiesController`) and spec §6: activities in deactivated categories are excluded from the API list and return `ModelNotFoundException` (→ 404) on the detail endpoint. Null-category activities still appear.

**Tests (3 new in `ActivityApiResourceTest`):**
- `test_index_excludes_activities_with_inactive_category` — PASS
- `test_show_returns_404_for_activity_with_inactive_category` — PASS
- `test_show_returns_activity_with_null_category` — PASS

---

## Minor Fixes

### Bilingual UI chrome
Added missing public-facing keys to `lang/en/activities.php` and `lang/ne/activities.php`:
`view_details`, `newer`, `older`, `back_to_our_works`, `no_activities_yet`, `no_activities_soon`, `and_n_others`, `and_one_other`, `with`, `more_in`.

Wrapped hardcoded English strings in `index.blade.php`, `show.blade.php`, and `post-card.blade.php` with `__('activities.<key>')` calls.

### selectMember dedup (`ActivityForm.php`)
Added guard at the top of `selectMember()`:
```php
if (collect($this->tags)->contains('member_id', $memberId)) {
    $this->memberSearch = '';
    return;
}
```
Prevents duplicate participant entries when the same member is clicked twice in the search dropdown.

### Dead code in `post-card.blade.php`
Removed the `$tagLine` string-building block (7 lines). The string was computed but only used as a truthy guard (`@if ($tagLine)`). Replaced guard with `@if ($tagCount > 0)`. The actual rendered output now uses translated `__('activities.with')` and `__('activities.and_n_others')` keys.

### ActivitiesSeeder guard
Changed:
```php
if (Activity::query()->exists()) { return; }
```
to:
```php
if (Activity::query()->exists() || ActivityCategory::query()->exists()) { return; }
```
Prevents orphan categories if a tenant's seeder state has categories but no activities.

### Test hardening
- `ActivitiesModuleRegistrationTest::test_activities_module_declares_permissions` — added `$this->assertCount(3, $perms)` before the `assertContains` calls.

---

## Test Results

### Full Activities suite
```
Tests: 58 passed (158 assertions)
Duration: ~45s
```

### CMS MenuTree suite (includes new activities tests)
```
Tests: 33 passed (347 assertions)
Duration: ~37s
```

### Combined (Activities + CMS)
```
Tests: 91 passed (505 assertions)
Duration: ~36s
```

**All tests GREEN. Zero regressions.**
