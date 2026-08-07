# Business Directory — Categories

**Date:** 2026-05-15
**Module:** business_directory
**Branch:** `feature/business-directory-admin-create` (chained on top of admin "Add business" work)

## Motivation

Business listings today have no way to be grouped. The public directory shows a
flat list filterable only by location + free-text search. Admins want to
classify listings (Food, Retail, Health, etc.) so members can filter the
directory and the system can grow toward category-specific behaviour later
(featured chips, per-category fields, etc.).

This adds:
1. A new `business_categories` reference table managed by admins.
2. An optional `category_id` foreign key on `business_listings`.
3. A tenant setting that toggles whether the field is required on submit.
4. A "Categories" tab on the admin business-directory page.
5. Category exposure on the public discovery API (filter + list endpoint).

## Scope

In scope:
- `business_categories` table + Eloquent model.
- `business_listings.category_id` FK (nullable, indexed, ON DELETE SET NULL).
- New tenant setting `category_required` (default `false`).
- Two new permissions: `business_directory.categories.view` and
  `business_directory.categories.manage`.
- Admin pages: index (table) + add/edit modal-form.
- Category picker on admin Create form and member self-service form.
- Public discovery API: `?category=<slug>` filter on `GET /api/v1/businesses`
  and new endpoint `GET /api/v1/businesses/categories`.
- API tester seeder entries for the new endpoints (mandatory).
- Tenant migration (additive, reversible).

Out of scope:
- Mobile app integration (separate spec — mobile still uses an in-memory
  dummy store with a divergent schema).
- Category hierarchy (parent → child).
- Multiple categories per listing.
- Category-specific custom fields (would conflict with the existing EAV
  system on `business_listing_field_definitions`).
- Featured/promoted categories on homepage.
- Icons on categories (decision locked in: name_en/name_ne/slug/is_active
  only; icon postponed until a UI need exists).
- Sort order column on categories (alphabetical by `name_en` is sufficient
  for the flat list expected today).

## Decisions (locked)

| # | Decision | Rationale |
|---|---|---|
| 1 | One category per listing (FK, not pivot) | Simpler validation, single filter column, smaller data model. Most directories map a business to one category. |
| 2 | Tenant-configurable required-ness, default optional | Mirrors `gps_enabled` / `location_required_depth` pattern in the same settings blob; existing listings stay valid until admin opts in. |
| 3 | Flat list, no hierarchy | Can add nullable `parent_id` later without breaking anything. YAGNI for today's data volumes. |
| 4 | Category management lives as a tab on `/admin/business-directory` | User-chosen UX placement: same page surface, two tabs (Listings / Categories). |
| 5 | Fields: `name_en`, `name_ne`, `slug`, `is_active` | Slug enables pretty public URLs; `is_active` lets admins retire a category without losing data on existing listings. |
| 6 | `ON DELETE SET NULL` on `business_listings.category_id` | Hard-deleting a category leaves listings uncategorised rather than orphaning them. Admins are also routed toward "deactivate instead" when a category has any references. |
| 7 | New endpoints in the public discovery API only | Admin remains Livewire-only per project rule. |

## Data model

```sql
CREATE TABLE business_categories (
    id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name_en         VARCHAR(120) NOT NULL,
    name_ne         VARCHAR(120) NOT NULL,
    slug            VARCHAR(140) NOT NULL UNIQUE,
    is_active       TINYINT(1) NOT NULL DEFAULT 1,
    created_at      TIMESTAMP NULL,
    updated_at      TIMESTAMP NULL,
    INDEX           (is_active)
);

ALTER TABLE business_listings
    ADD COLUMN category_id BIGINT UNSIGNED NULL AFTER local_level_id,
    ADD CONSTRAINT business_listings_category_id_foreign
        FOREIGN KEY (category_id) REFERENCES business_categories(id) ON DELETE SET NULL,
    ADD INDEX business_listings_category_id_index (category_id);
```

Slug auto-generated from `name_en` via the existing
`App\Services\BusinessDirectory\SlugGenerator::generate($name, $existingId = null)`.
Same uniqueness collision strategy already used for listing slugs.

Tenant setting blob (`app_settings.business_directory.value_json`) gains:
```json
{
  "category_required": false
}
```

## Models

### `App\Models\BusinessCategory`

```php
final class BusinessCategory extends Model
{
    protected $fillable = ['name_en', 'name_ne', 'slug', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function listings(): HasMany
    {
        return $this->hasMany(BusinessListing::class, 'category_id');
    }

    public function scopeActive(Builder $q): Builder
    {
        return $q->where('is_active', true);
    }
}
```

### `App\Models\BusinessListing` additions

```php
protected $fillable = [..., 'category_id'];

public function category(): BelongsTo
{
    return $this->belongsTo(BusinessCategory::class);
}
```

## Permissions

`database/seeders/RolesAndPermissionsSeeder.php`:

```php
['name' => 'business_directory.categories.view',    'display_name' => 'View business categories',    'group' => 'business_directory'],
['name' => 'business_directory.categories.manage',  'display_name' => 'Manage business categories',  'group' => 'business_directory'],
```

| UI | Permission |
|---|---|
| See Categories tab + list categories | `business_directory.categories.view` |
| Create / edit / delete / toggle active | `business_directory.categories.manage` |
| Toggle `category_required` setting | `business_directory.settings.manage` (existing) |
| Listings tab + listings index | `business_directory.view` (existing) |

## Routing

Inside the existing `module:business_directory` group in `routes/tenant-web.php`:

```php
Route::get('/admin/business-directory/categories', \App\Livewire\Admin\BusinessDirectory\CategoriesIndex::class)
    ->middleware('admin.permission:business_directory.categories.view')
    ->name('admin.business-directory.categories.index');
```

Edit / create are handled inside the Index page via a Livewire modal (no
dedicated route) to mirror how `FieldsConfig` already manages reference
data on a single page.

Place these routes **before** `…/{listing}` to keep the `categories` literal
unambiguous (`whereNumber('listing')` already guards but ordering keeps
intent obvious).

## Admin UI

### Tab bar

Extract a small shared blade partial:
`resources/views/components/business-directory/admin-tabs.blade.php`

```blade
@props(['active' => 'listings'])

<div class="flex items-center gap-4 border-b border-border px-3">
    <a href="{{ route('admin.business-directory.index') }}"
       class="inline-flex items-center px-1 py-2 text-sm font-semibold {{ $active === 'listings' ? 'border-b-2 border-brand-primary text-brand-primary' : 'text-text-muted hover:text-text' }}">
        {{ __('business_directory.module_name') }}
    </a>
    @if (\App\Support\Permissions\PermissionHelper::adminCan(auth('admin')->user(), 'business_directory.categories.view'))
        <a href="{{ route('admin.business-directory.categories.index') }}"
           class="inline-flex items-center px-1 py-2 text-sm font-semibold {{ $active === 'categories' ? 'border-b-2 border-brand-primary text-brand-primary' : 'text-text-muted hover:text-text' }}">
            {{ __('business_directory.admin.categories_tab_label') }}
        </a>
    @endif
</div>
```

Both the existing `index.blade.php` and the new `categories-index.blade.php`
render this at the very top of their main panel.

### CategoriesIndex Livewire component

`app/Livewire/Admin/BusinessDirectory/CategoriesIndex.php`

- Public state: `$search`, `$showForm` (bool), `$editingId` (?int), and
  form props `$name_en`, `$name_ne`, `$is_active`.
- Lifecycle: `mount()` guards on `categories.view`.
- Methods:
  - `openCreate()` — opens the modal with empty form. Re-checks
    `categories.manage`.
  - `openEdit(int $id)` — loads the category and prefills the form. Re-checks
    `categories.manage`.
  - `save()` — validates, slugifies `name_en`, upserts. Flash `categories_saved_ok`.
  - `delete(int $id)` — refuses with a flash error if the category has any
    listings referencing it (count > 0). Suggests deactivating instead.
  - `toggleActive(int $id)` — flips `is_active`.
- `render()` returns paginated active+inactive categories (20/page),
  filtered by `$search` against `name_en` / `name_ne` / `slug`.

Validation:
```php
[
    'name_en'   => ['required', 'string', 'max:120'],
    'name_ne'   => ['required', 'string', 'max:120'],
    'is_active' => ['boolean'],
]
```

Slug uniqueness is enforced by `SlugGenerator::generate(name_en, existingId)`
which appends a numeric suffix on collision.

### Categories index blade

`resources/views/livewire/admin/business-directory/categories-index.blade.php`

Layout:
```
<x-business-directory.admin-tabs active="categories" />
<header row>: Title + "Add category" button (gated by categories.manage)
<table>: name_en | name_ne | slug | status badge | edit/toggle/delete
<modal>: form (only rendered when $showForm)
```

### Listings tab updates

The existing `livewire/admin/business-directory/index.blade.php` gets a
single insertion at the very top:

```blade
<x-business-directory.admin-tabs active="listings" />
```

No other structural changes to that file.

## Form integration (shared partial)

`resources/views/components/business-directory/listing-form-fields.blade.php`
gains a new prop `$categories` (Collection of `BusinessCategory`). New
markup inserted between `phone_primary` and the location grid:

```blade
@if ($categories && $categories->isNotEmpty())
    <div>
        <label class="block text-sm font-medium" for="category_id">
            {{ __('business_directory.member.field_category') }}
        </label>
        <select id="category_id" wire:model.defer="category_id" class="select select-bordered w-full">
            <option value="">{{ __('business_directory.member.category_none') }}</option>
            @foreach ($categories as $c)
                <option value="{{ $c->id }}">
                    {{ app()->getLocale() === 'ne' ? $c->name_ne : $c->name_en }}
                </option>
            @endforeach
        </select>
        @error('category_id')
            <p class="text-error text-sm mt-1">{{ $message }}</p>
        @enderror
    </div>
@endif
```

Both `App\Livewire\User\BusinessListing\Form` and
`App\Livewire\Admin\BusinessDirectory\Create` get:

```php
public ?int $category_id = null;
```

And both pass `$categories` to the view as the active, sorted-by-name list:

```php
$categories = BusinessCategory::query()->active()->orderBy('name_en')->get();
```

Validation builder addition (identical in both components):

```php
$categoryRequired = (bool) ($this->settings()['category_required'] ?? false);
$rules['category_id'] = $categoryRequired
    ? ['required', 'integer', 'exists:business_categories,id,is_active,1']
    : ['nullable', 'integer', 'exists:business_categories,id,is_active,1'];
```

Important: when `category_required = true`, the rule uses
`exists:…,is_active,1` so a previously-selected inactive category fails
validation on next edit. The member is forced to pick from the current set.

## Service layer

`App\Services\BusinessDirectory\ListingService` accepts `category_id` as a
key inside `$attributes` in all four entry points (`submit`, `update`,
`resubmit`, `createByAdmin`). The `BusinessListing::create(...)` /
`$listing->update(...)` calls already accept any fillable column, so the
only change is adding `'category_id'` to the `$fillable` whitelist on the
model. No new service method.

## Settings UI

`App\Livewire\Admin\BusinessDirectory\Settings` (renders the tenant
business-directory settings tab) gains:

```php
public bool $categoryRequired = false;
```

Mount loads it from `$settings['category_required'] ?? false`. `save()`
persists it alongside the other four toggles via the existing
`AppSetting::updateValue` call.

Blade adds a single new row in `settings.blade.php` matching the existing
plain-checkbox pattern used by `gpsEnabled` / `autoApprove` / `publicEnabled`:

```blade
<label class="flex items-start gap-3">
    <input type="checkbox" wire:model="categoryRequired"
           class="mt-1 size-4 border-border" />
    <div>
        <span class="block text-sm font-medium text-text">
            {{ __('business_directory.admin.category_required_label') }}
        </span>
        <span class="block text-xs text-text-muted">
            {{ __('business_directory.admin.category_required_help') }}
        </span>
    </div>
</label>
```

(Exact spacing/classes will be copied verbatim from the matching block
already in the file at implementation time so the row is visually
indistinguishable from the others.)

## Public discovery API

### `GET /api/v1/businesses` — new query param

Adds `?category=<slug>`. Behaviour: when a slug is supplied, JOIN
`business_categories` on `business_listings.category_id` and filter by the
slug. Invalid / inactive slug → empty result (200 with `data.items = []`),
not 404, so the client doesn't have to special-case.

Response items gain a `category` field:
```json
"category": { "id": 12, "slug": "restaurants", "name_en": "Restaurants", "name_ne": "रेस्टुरेन्ट" }
```
or `null` for uncategorised listings.

### `GET /api/v1/businesses/categories` — new endpoint

Public, module-gated, honors `public_enabled`. Returns active categories
sorted by `name_en`:

```json
{
  "success": true,
  "data": {
    "items": [
      { "id": 1, "slug": "restaurants", "name_en": "Restaurants", "name_ne": "रेस्टुरेन्ट" }
    ]
  },
  "meta": {},
  "errors": []
}
```

Both endpoints land in `routes/tenant-api.php` next to the existing
`/api/v1/businesses` group.

### API tester seeder entries (mandatory)

`database/seeders/ApiEndpointDescriptionsSeeder.php` gets a new entry for
the categories list endpoint, plus an updated description on
`/api/v1/businesses` documenting the new `category` query param. The
project rule (`CLAUDE.md`) makes this non-negotiable for any `/api/v1/*`
change.

## Migrations

Two tenant migrations under `database/migrations/tenant/`:

1. `2026_05_15_140000_create_business_categories_table.php`

```php
Schema::create('business_categories', function (Blueprint $table) {
    $table->id();
    $table->string('name_en', 120);
    $table->string('name_ne', 120);
    $table->string('slug', 140)->unique();
    $table->boolean('is_active')->default(true)->index();
    $table->timestamps();
});
```

2. `2026_05_15_140100_add_category_id_to_business_listings.php`

```php
Schema::table('business_listings', function (Blueprint $table) {
    $table->foreignId('category_id')
        ->nullable()
        ->after('local_level_id')
        ->constrained('business_categories')
        ->nullOnDelete();
    $table->index('category_id'); // foreignId already adds an index but we keep it explicit
});
```

Both have proper `down()` methods. Existing listings: `category_id = NULL`
after migration. No backfill required.

## i18n

`lang/en/business_directory.php` and `lang/ne/business_directory.php`
under the existing `admin.*` and `member.*` groups:

| Key | English (illustrative) |
|---|---|
| `admin.categories_tab_label` | "Categories" |
| `admin.categories_title` | "Business categories" |
| `admin.categories_subtitle` | "Classify listings so members can filter the directory." |
| `admin.categories_add_button` | "Add category" |
| `admin.categories_edit_title` | "Edit category" |
| `admin.categories_field_name_en` | "Name (English)" |
| `admin.categories_field_name_ne` | "Name (Nepali)" |
| `admin.categories_table_name_en` | "Name (EN)" |
| `admin.categories_table_name_ne` | "Name (NE)" |
| `admin.categories_table_slug` | "Slug" |
| `admin.categories_table_status` | "Status" |
| `admin.categories_status_active` | "Active" |
| `admin.categories_status_inactive` | "Inactive" |
| `admin.categories_saved_ok` | "Category saved." |
| `admin.categories_deleted_ok` | "Category deleted." |
| `admin.categories_delete_blocked` | ":count listings use this category. Deactivate it instead, or move those listings first." |
| `admin.categories_empty` | "No categories yet — add the first one." |
| `admin.categories_search_placeholder` | "Search by name…" |
| `admin.category_required_label` | "Require category on submit" |
| `admin.category_required_help` | "Members and admins must pick a category when creating or editing a listing." |
| `member.field_category` | "Category" |
| `member.category_none` | "Select a category…" |

## Authorization summary

| Action | Check |
|---|---|
| GET `/admin/business-directory/categories` | route mw `admin.permission:business_directory.categories.view` + `mount()` defense |
| Open create / edit modal | `business_directory.categories.manage` (re-checked on each call) |
| `save()`, `delete()`, `toggleActive()` | `business_directory.categories.manage` |
| See Categories tab on the listing page | `business_directory.categories.view` (the tab partial gates itself) |
| Public list / filter | none (public endpoint, module-gated only) |

## Data flow (admin creates a category, then a listing uses it)

```
1. Admin → /admin/business-directory/categories
   → opens "Add category" modal, fills name_en/name_ne, hits Save
   → CategoriesIndex::save() validates, SlugGenerator::generate(name_en) → "restaurants"
   → INSERT business_categories
   → flash + close modal + refresh list

2. Admin → /admin/business-directory/create
   → form loads active categories via BusinessCategory::active()->orderBy('name_en')->get()
   → picks "Restaurants" in the new category select
   → submit() validates (nullable since category_required=false)
   → ListingService::createByAdmin(..., ['category_id' => 12, ...])
   → INSERT business_listings (category_id = 12)

3. Public app → GET /api/v1/businesses?category=restaurants
   → JOIN business_categories ON business_listings.category_id
   → WHERE business_categories.slug = 'restaurants' AND business_listings.status = 'active'
   → response includes category object on each item
```

## Testing

Listed as plan tasks; the spec doesn't enumerate the test bodies (the plan
will), but the test files are:

- `tests/Feature/Admin/BusinessDirectory/CategoriesIndexTest.php`
- `tests/Feature/Admin/BusinessDirectory/SettingsTest.php` (extend with
  category-required toggle persistence test)
- `tests/Feature/Admin/BusinessDirectory/CreateTest.php` (extend: category
  optional default, required-when-toggle-on, persists category_id)
- `tests/Feature/User/BusinessListing/FormTest.php` (extend: same three)
- `tests/Unit/Services/BusinessDirectory/ListingServiceTest.php` (extend:
  category_id round-trips through submit / createByAdmin)
- `tests/Feature/Api/V1/BusinessDirectory/BusinessDirectoryApiTest.php`
  (extend: slug filter, response envelope; add `GET /businesses/categories`
  case)

## Rollback

Pure additive. Roll back by dropping the two migrations (in reverse order),
deleting the new routes / Livewire components / views / i18n keys / seeder
entries / permissions. No data migration to reverse beyond the table drop.

## Open question (none remaining)

All design decisions are locked in via the brainstorming Q&A. Move to plan.
