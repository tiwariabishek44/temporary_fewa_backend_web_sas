# Price List Module — Build Blueprint (web SaaS)

Module key: **`price_list`**. Wholesaler→retailer liquor rate sheet. Public/guest API, module-gated. Tenant-admin grid editor. Enable for tenant `lak`. Mirror the **Activities** module conventions; mirror **SavingSchemes** for cursor meta.

## Mobile API contract (MUST match — Flutter client already written)
- `GET /api/v1/prices/categories?only_active=1&lang=en` → `{"data":[{"id":1,"name":"Whisky","name_en":..,"name_ne":..}],"meta":{},"error":null}` — **bare list in `data`** (NOT data.items). Public, `module:price_list`.
- `GET /api/v1/prices/items?category_id=&q=&cursor=&page_size=12&lang=en` → `{"data":{"items":[ITEM]},"meta":{"next_cursor":..,"prev_cursor":..,"page_size":12},"error":null}` — **flat cursor meta** (SavingSchemes pattern, NOT Activities' `meta.cursors.*`). ITEM = `{id,name,brand,pack_size,category:{id,name},current_prices:{stockist,distributor,wholesale,retail,mrp},last_updated}`. All 5 prices nullable. Filters: category_id, q(name/brand), lang. Public, `module:price_list`.

## CRITICAL details
- **Float casts**: MySQL decimal→PDO string; model `decimal:2` → string "1200.00". Resource MUST `(float)` each price so JSON emits numbers, else Flutter `num` parse breaks. Null stays null (not "0.00").
- **Bare list**: `ApiResponse::success(PriceCategoryResource::collection($cats)->resolve($request), [])` — pass resolved array directly as `$data`.
- **Cursor meta**: flat `next_cursor`/`prev_cursor`/`page_size` (read SavingSchemes ApiSavingSchemeController, NOT ActivityController).
- **FK** `price_category_id` nullable `->constrained('price_categories')->nullOnDelete()` (Activities convention).
- **plan_capability => null** in config (unbilled tenants must not 403 — see memory project_plan_gate_unbilled).
- **last_updated** = `updated_at->toIso8601String()` (no extra column).
- ApiEndpointDescriptionsSeeder MUST get entries for both endpoints (run `php artisan apis:sync && db:seed --class=ApiEndpointDescriptionsSeeder`).
- Schema: after migrations, regenerate `database/schema/tenant-schema.sql` via `php artisan tenants:dump-schema` (never hand-edit). Commit with migrations.

## Tables (tenant)
- `price_categories`: id, name_en(160), name_ne(160 null), is_active(bool default true, idx), sort_order(usmallint default 0, idx), timestamps.
- `price_items`: id, price_category_id(FK null nullOnDelete), name_en(200), name_ne(200 null), brand(120 null), pack_size(60 null), price_stockist/distributor/wholesale/retail/mrp(decimal(12,2) null), is_active(bool default true idx), sort_order(uint default 0 idx), timestamps.

## Files (mirror Activities paths)
- Migrations: `database/migrations/tenant/2026_06_21_100100_create_price_categories_table.php`, `..._100200_create_price_items_table.php`
- Models: `app/Models/PriceCategory.php` (fillable, casts is_active/sort_order, scopes active/ordered, `localizedName($locale)` like ActivityCategory, `items()` HasMany), `app/Models/PriceItem.php` (fillable incl 5 price cols, casts incl decimal:2 ×5, scopes, `localizedName`, `category()` BelongsTo)
- Resources: `app/Http/Resources/PriceCategoryResource.php` (id,name(localized),name_en,name_ne), `app/Http/Resources/PriceItemResource.php` (current_prices nested w/ float casts, last_updated, category via whenLoaded)
- Controllers: `app/Http/Controllers/Api/V1/Prices/PriceCategoryController.php` (index → bare list), `PriceItemController.php` (index → active scope + category whereHas active + category_id + q filters + cursorPaginate(page_size 1..50 default 12) + flat meta)
- Routes: `routes/tenant-api.php` inside the `throttle:100,1,api` group after Activities — `Route::middleware('module:price_list')->prefix('prices')->group(...)` with the 2 GETs (names api.v1.prices.categories / .items)
- Config: add `price_list` block to `config/modules.php` after activities (name 'Price List', default_install false, plan_capability null, permissions [price_list.view, price_list.manage, price_list.categories.manage], routes admin_prefix admin/price-list + api_prefix api/v1/prices, default_sectors ['trade'])
- Seeder: `database/seeders/PriceListSeeder.php` (first-install guard `if(PriceItem::exists()||PriceCategory::exists()) return;`, 3 cats Whisky/Rum/Beer + 3 items w/ sample tier prices)
- ApiEndpointDescriptionsSeeder: add 2 entries.
- Admin: `app/Livewire/Admin/PriceList/CategoriesPage.php` (mirror Activities CategoriesPage, NO slug), `app/Livewire/Admin/PriceList/PriceGridPage.php` (grid: rows=items, cols=5 tiers inline-editable via `wire:model="editing.{id}.price_x"`, startEditing/saveRow/saveBulk/addItem/toggleActive/deleteItem/move, category filter + search + pagination), blades `resources/views/livewire/admin/price-list/{categories-page,price-grid-page}.blade.php` (tenant design tokens text-text/border-border/bg-brand-primary, no dark:), routes in `routes/tenant-web.php` after Activities (`module:price_list` + `admin.permission:price_list.*`, names admin.price-list.index/.categories), nav in `app/Support/Navigation/AdminNavBuilder.php` after activities (gated `$modules['price_list']`).
- Lang: `lang/en/price_list.php` + `lang/ne/price_list.php`.

## Tests (mirror Activities tests)
- `tests/Feature/PriceList/PriceListModuleRegistrationTest.php`
- `tests/Feature/PriceList/Api/PriceCategoryApiTest.php`: bare-list-in-data, only_active, lang=ne localizes, module-disabled→403. Instantiate controller directly (avoid tenant-route 404).
- `tests/Feature/PriceList/Api/PriceItemApiTest.php`: data.items + flat next_cursor/prev_cursor/page_size, item shape, **prices are floats** (assertIsFloat), null prices null, category_id filter, q filter, inactive excluded, cursor pagination.
- `tests/Feature/PriceList/Admin/PriceListAdminSmokeTest.php`: GET admin routes 200 (withoutMiddleware central-domain+tenancy+CheckModuleEnabled, seed RolesAndPermissionsSeeder).
- `tests/Feature/PriceList/Admin/CategoriesPageTest.php`, `PriceGridPageTest.php`: Livewire CRUD + inline save + permission gating.

## Enable for lak (Phase 7, after build green)
`app(\App\Services\Modules\ModuleStateService::class)->setInstalled(\App\Models\Tenant::find('lak'),'price_list',true);` → mirrors to app_settings.modules.price_list + flushes cache. Verify meta/config returns price_list:true and the 2 endpoints 200.
