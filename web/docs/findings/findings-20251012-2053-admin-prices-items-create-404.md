# Findings — 2025-10-12 20:53 — admin-prices-items-create-404

Summary
- Requested change: Restore the admin “Create Price Item” form at `/admin/prices/items/create`, which currently responds with 404.

What exists now
- Routes:
  - Web: `routes/web.php:126-145` registers price category and item pages under `auth:admin` with `admin.permission:prices.manage`. Edit routes are defined as `/admin/prices/categories/{priceCategory}` and `/admin/prices/items/{priceItem}`, both sharing the same path segment as the “create” slug.
  - API: `routes/api.php:44-68` exposes public catalog endpoints for `/api/v1/prices/categories` and `/api/v1/prices/items`.
- Controllers/Livewire: `App\Livewire\Admin\Prices\ItemForm` and `ItemTable` (see `app/Livewire/Admin/Prices/ItemForm.php:18` and `ItemTable.php:16`) implement the admin CRUD screens; `App\Livewire\Admin\Prices\CategoryForm|CategoryTable` do the same for categories.
- Views: Livewire blades at `resources/views/livewire/admin/prices/item-form.blade.php` and `item-table.blade.php`; category counterparts live alongside them.
- DB tables: `price_categories`, `price_items`, and `price_item_tiers` created by migrations `2025_10_12_123133`, `2025_10_12_123137`, and `2025_10_12_123140`.
- Settings keys: none specific to pricing; permissions (`prices.view`, `prices.manage`) are seeded in `database/seeders/RolesAndPermissionsSeeder.php`.

Spec vs Current Gaps
- Module spec requires an accessible create/edit Livewire form, but the edit route pattern `/admin/prices/items/{priceItem}` (and the category equivalent) captures the `create` slug before Livewire receives the request, triggering a `ModelNotFoundException` and 404 instead of rendering the form.
- Automated coverage (`tests/Feature/Admin/Prices/ItemFormAuthorizationTest.php`) only exercises the Livewire component directly; it never performs a full HTTP GET, so the route collision slipped past tests.
- The spec expects a catalog manager with `prices.manage` to reach both create and edit screens; the current routing prevents onboarding of new items/categories entirely.

DB Changes (proposed)
- None required; schema already matches the pricing module spec.

API Changes (proposed)
- None; the bug sits inside the admin Livewire surface, not the public API.

UI Changes (proposed)
- Adjust admin edit routes to `/admin/prices/categories/{priceCategory}/edit` and `/admin/prices/items/{priceItem}/edit` so the create screen resolves; update any dependent navigation/tests accordingly. No component layout changes anticipated.

Risks/Unknowns
- Other admin modules (media albums, content pages, etc.) reuse the same `{resource}` vs `create` pattern and may suffer identical 404s; need to scope whether to fix them in this task or a follow-up.
- Route cache must be cleared after shipping to pick up the new URI patterns if `php artisan route:cache` is used.
- Existing browser bookmarks to `/{id}` without `/edit` will break once the URI changes; consider redirect or communication if legacy links exist.

Tokens needed (checklist)
- APP_URL (testing): not required for this routing fix.
- API_AUTH: Admin guard is session-based; no API token needed.
- If Sanctum → OK to self-generate dev token via tinker? n/a.
- MAIL_* (if testing forgot-password end-to-end): not needed.
- PUSH/SMS (if testing push/SMS): not needed.
