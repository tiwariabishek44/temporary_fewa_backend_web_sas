# Business Directory — Categories Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Add a `business_categories` reference table with admin CRUD ("Categories" tab on the business-directory page), a nullable `category_id` FK on `business_listings`, a tenant-configurable "required on submit" toggle, and public-discovery API support (slug filter + categories list endpoint).

**Architecture:** Two tenant migrations (table + FK). New Eloquent model with `active()` scope. Two new permissions. One new Livewire admin page (`CategoriesIndex` with embedded modal-form). Existing shared blade partial gains a `$categories` prop and renders a `<select>`. Member self-service form + admin create form both gain `?int $category_id` and pass it through to `ListingService` via `$attributes`. Public discovery API gets `?category=<slug>` filter and a new `/api/v1/businesses/categories` endpoint.

**Tech Stack:** Laravel 12, Livewire 3, MySQL, PHPUnit. Bilingual (en/ne). Tenant-scoped (migrations + DB).

**Reference spec:** `docs/superpowers/specs/2026-05-15-business-directory-categories-design.md`

**Branch:** `feature/business-directory-admin-create` (chained on top of admin "Add business" work — same branch per user request)

**Working directory for all tasks:** `/home/nexus-roshan/Projects/fewa-technologies/fewaoms-saas/web/.worktrees/bd-admin-create/`

---

## File map

| Action | Path |
|---|---|
| Create | `database/migrations/tenant/2026_05_15_140000_create_business_categories_table.php` |
| Create | `database/migrations/tenant/2026_05_15_140100_add_category_id_to_business_listings.php` |
| Create | `app/Models/BusinessCategory.php` |
| Create | `database/factories/BusinessCategoryFactory.php` |
| Modify | `app/Models/BusinessListing.php` (+ `category_id` in `$fillable`, + `category()` relation) |
| Modify | `database/seeders/RolesAndPermissionsSeeder.php` (+ 2 permissions) |
| Modify | `lang/en/business_directory.php` (+ categories.* + member.field_category + category_required) |
| Modify | `lang/ne/business_directory.php` (same) |
| Create | `resources/views/components/business-directory/admin-tabs.blade.php` |
| Modify | `resources/views/livewire/admin/business-directory/index.blade.php` (+ tab partial) |
| Create | `app/Livewire/Admin/BusinessDirectory/CategoriesIndex.php` |
| Create | `resources/views/livewire/admin/business-directory/categories-index.blade.php` |
| Create | `tests/Feature/Admin/BusinessDirectory/CategoriesIndexTest.php` |
| Modify | `routes/tenant-web.php` (+ categories.index route) |
| Modify | `app/Livewire/Admin/BusinessDirectory/Settings.php` (+ categoryRequired) |
| Modify | `resources/views/livewire/admin/business-directory/settings.blade.php` (+ toggle row) |
| Modify | `tests/Feature/Admin/BusinessDirectory/SettingsTest.php` (+ persistence test) |
| Modify | `resources/views/components/business-directory/listing-form-fields.blade.php` (+ category select) |
| Modify | `app/Livewire/User/BusinessListing/Form.php` (+ category_id property + validation + categories in render) |
| Modify | `tests/Feature/User/BusinessListing/FormTest.php` (+ category tests) |
| Modify | `app/Livewire/Admin/BusinessDirectory/Create.php` (+ category_id property + validation + categories in render) |
| Modify | `tests/Feature/Admin/BusinessDirectory/CreateTest.php` (+ category tests) |
| Modify | `tests/Unit/Services/BusinessDirectory/ListingServiceTest.php` (+ category round-trip tests) |
| Modify | `app/Http/Resources/BusinessListingResource.php` (+ `category` field) |
| Modify | `app/Http/Controllers/Api/V1/BusinessDirectory/BusinessDirectoryController.php` (+ slug filter + `categories()` method) |
| Modify | `routes/tenant-api.php` (+ `/businesses/categories` route) |
| Modify | `tests/Feature/Api/V1/BusinessDirectory/BusinessDirectoryApiTest.php` (+ slug filter + categories endpoint tests) |
| Modify | `database/seeders/ApiEndpointDescriptionsSeeder.php` (+ categories endpoint description; update `/businesses` description with `category` param) |

---

## Task 1: Migration + model + factory for `business_categories`

**Files:**
- Create: `database/migrations/tenant/2026_05_15_140000_create_business_categories_table.php`
- Create: `app/Models/BusinessCategory.php`
- Create: `database/factories/BusinessCategoryFactory.php`

- [ ] **Step 1: Write the table migration**

Path: `database/migrations/tenant/2026_05_15_140000_create_business_categories_table.php`

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name_en', 120);
            $table->string('name_ne', 120);
            $table->string('slug', 140)->unique();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('business_categories');
    }
};
```

- [ ] **Step 2: Write the model**

Path: `app/Models/BusinessCategory.php`

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Reference category that listings can be tagged with for filtering.
 *
 * Flat list (no hierarchy). Slug is auto-generated from name_en via
 * App\Services\BusinessDirectory\SlugGenerator and is unique. is_active=false
 * hides the category from new submissions; existing listings keep their
 * category until edited.
 */
final class BusinessCategory extends Model
{
    /** @use HasFactory<\Database\Factories\BusinessCategoryFactory> */
    use HasFactory;

    protected $fillable = ['name_en', 'name_ne', 'slug', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** @return HasMany<BusinessListing> */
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

- [ ] **Step 3: Write the factory**

Path: `database/factories/BusinessCategoryFactory.php`

```php
<?php

namespace Database\Factories;

use App\Models\BusinessCategory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<BusinessCategory>
 */
class BusinessCategoryFactory extends Factory
{
    protected $model = BusinessCategory::class;

    public function definition(): array
    {
        $name = $this->faker->unique()->words(2, true);

        return [
            'name_en' => ucwords($name),
            'name_ne' => ucwords($name).' (NE)',
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(4)),
            'is_active' => true,
        ];
    }

    public function inactive(): self
    {
        return $this->state(['is_active' => false]);
    }
}
```

- [ ] **Step 4: Smoke-test the migration + model**

Run the migrations (tenancy migrations re-run on every test via
`RefreshTwoDatabases`; manual run is for sanity):

```bash
php artisan tinker --execute='echo \App\Models\BusinessCategory::query()->getModel()->getTable();'
```

Expected output: `business_categories`. If you see "no such table", the
migration filename or location is wrong — verify the path is under
`database/migrations/tenant/`.

- [ ] **Step 5: Commit**

```bash
git add database/migrations/tenant/2026_05_15_140000_create_business_categories_table.php \
        app/Models/BusinessCategory.php \
        database/factories/BusinessCategoryFactory.php
git commit -m "$(cat <<'EOF'
feat(business-directory): add business_categories table + model

Tenant migration creates the flat-list categories table (name_en, name_ne,
slug unique, is_active). Model exposes an active() scope and a listings()
HasMany for ON DELETE SET NULL bookkeeping in the next task.

Branch: feature/business-directory-admin-create

Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>
EOF
)"
```

---

## Task 2: `category_id` FK on `business_listings` + Eloquent wiring

**Files:**
- Create: `database/migrations/tenant/2026_05_15_140100_add_category_id_to_business_listings.php`
- Modify: `app/Models/BusinessListing.php`

- [ ] **Step 1: Write the migration**

Path: `database/migrations/tenant/2026_05_15_140100_add_category_id_to_business_listings.php`

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('business_listings', function (Blueprint $table) {
            $table->foreignId('category_id')
                ->nullable()
                ->after('local_level_id')
                ->constrained('business_categories')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('business_listings', function (Blueprint $table) {
            $table->dropForeign(['category_id']);
            $table->dropColumn('category_id');
        });
    }
};
```

- [ ] **Step 2: Add `category_id` to `BusinessListing::$fillable`**

Open `app/Models/BusinessListing.php`. Locate the `$fillable` array (around
line 39–60). Replace the `'local_level_id',` line with two lines so the new
column slots in directly after, keeping the array order aligned with the
table column order:

Find:
```php
        'local_level_id',
        'gps_lat',
```

Replace with:
```php
        'local_level_id',
        'category_id',
        'gps_lat',
```

- [ ] **Step 3: Add the `category()` BelongsTo relation**

Still in `app/Models/BusinessListing.php`. Locate the `localLevel()` method
(around line 89–92). Add the new method directly below it:

```php
    public function category(): BelongsTo
    {
        return $this->belongsTo(BusinessCategory::class);
    }
```

The `BelongsTo` use statement is already imported at the top of the file
(line 8). No new use statement needed (`BusinessCategory` is in the same
namespace `App\Models`).

- [ ] **Step 4: Smoke-test via tinker**

```bash
php artisan tinker --execute='echo \App\Models\BusinessListing::query()->whereNotNull("category_id")->toRawSql();'
```

Expected: a `SELECT … WHERE category_id IS NOT NULL` SQL string. If you
see "no such column category_id", the migration name (alphabetic order
matters) is wrong — it MUST sort after `2026_05_15_140000_create_business_categories_table.php`.

- [ ] **Step 5: Commit**

```bash
git add database/migrations/tenant/2026_05_15_140100_add_category_id_to_business_listings.php \
        app/Models/BusinessListing.php
git commit -m "$(cat <<'EOF'
feat(business-directory): add nullable category_id FK on business_listings

ON DELETE SET NULL so removing a category leaves listings uncategorised
rather than orphaned. Adds the inverse BelongsTo relation and fillable
column so ListingService::submit / createByAdmin can pass it through
their $attributes payload without code changes.

Branch: feature/business-directory-admin-create

Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>
EOF
)"
```

---

## Task 3: New permissions in the seeder

**Files:**
- Modify: `database/seeders/RolesAndPermissionsSeeder.php`

- [ ] **Step 1: Add the two permissions**

Open `database/seeders/RolesAndPermissionsSeeder.php`. Locate the
existing `business_directory.settings.manage` permission (around line 110)
and append two new entries immediately after it:

Find:
```php
            ['name' => 'business_directory.settings.manage', 'display_name' => 'Manage business directory settings', 'group' => 'business_directory'],
```

Replace with:
```php
            ['name' => 'business_directory.settings.manage', 'display_name' => 'Manage business directory settings', 'group' => 'business_directory'],
            ['name' => 'business_directory.categories.view', 'display_name' => 'View business categories', 'group' => 'business_directory'],
            ['name' => 'business_directory.categories.manage', 'display_name' => 'Manage business categories', 'group' => 'business_directory'],
```

- [ ] **Step 2: Verify seeder still parses**

```bash
php -l database/seeders/RolesAndPermissionsSeeder.php
```

Expected: `No syntax errors detected`.

- [ ] **Step 3: Commit**

```bash
git add database/seeders/RolesAndPermissionsSeeder.php
git commit -m "$(cat <<'EOF'
feat(business-directory): seed categories.view + categories.manage perms

Branch: feature/business-directory-admin-create

Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>
EOF
)"
```

---

## Task 4: i18n keys for categories admin + member picker + setting toggle

**Files:**
- Modify: `lang/en/business_directory.php`
- Modify: `lang/ne/business_directory.php`

- [ ] **Step 1: Add English keys**

In `lang/en/business_directory.php`, inside the existing `'admin' => [...]`
array, locate the existing admin create-on-behalf block (the keys
`add_business_button`, `create_title`, `created_ok`, etc.). **Below that
block, before the closing `],`** of the admin array, add:

```php
        // ── Categories tab ───────────────────────────────────────
        'categories_tab_label' => 'Categories',
        'categories_title' => 'Business categories',
        'categories_subtitle' => 'Classify listings so members can filter the directory.',
        'categories_add_button' => 'Add category',
        'categories_edit_title' => 'Edit category',
        'categories_field_name_en' => 'Name (English)',
        'categories_field_name_ne' => 'Name (Nepali)',
        'categories_table_name_en' => 'Name (EN)',
        'categories_table_name_ne' => 'Name (NE)',
        'categories_table_slug' => 'Slug',
        'categories_table_status' => 'Status',
        'categories_status_active' => 'Active',
        'categories_status_inactive' => 'Inactive',
        'categories_saved_ok' => 'Category saved.',
        'categories_deleted_ok' => 'Category deleted.',
        'categories_delete_blocked' => ':count listings use this category. Deactivate it instead, or move those listings first.',
        'categories_empty' => 'No categories yet — add the first one.',
        'categories_search_placeholder' => 'Search by name…',
        'category_required_label' => 'Require category on submit',
        'category_required_help' => 'Members and admins must pick a category when creating or editing a listing.',
```

Then locate the closing `]` of the `admin` array and the start of the
`'flash' => [` array. Before `'flash' => [`, add a new top-level group
to host the member picker keys (the file follows a top-level `admin / flash
/ unlist_notification` pattern; member keys live separately as a `member`
group — match that convention):

```php
    'member' => [
        'field_category' => 'Category',
        'category_none' => 'Select a category…',
    ],

```

Place this `member` block immediately before `'flash' => [` so the order
stays `admin → member → flash → unlist_notification`.

- [ ] **Step 2: Add Nepali keys (same structure)**

In `lang/ne/business_directory.php`, do the same additions:

Inside `'admin' => [...]`, after the existing create-on-behalf block,
before the closing `],`:

```php
        // ── Categories tab ───────────────────────────────────────
        'categories_tab_label' => 'श्रेणीहरू',
        'categories_title' => 'व्यवसाय श्रेणीहरू',
        'categories_subtitle' => 'सदस्यहरूले फिल्टर गर्न सकून् भन्ने हेतुले लिस्टिङहरूलाई वर्गीकृत गर्नुहोस्।',
        'categories_add_button' => 'श्रेणी थप्नुहोस्',
        'categories_edit_title' => 'श्रेणी सम्पादन गर्नुहोस्',
        'categories_field_name_en' => 'नाम (अंग्रेजी)',
        'categories_field_name_ne' => 'नाम (नेपाली)',
        'categories_table_name_en' => 'नाम (EN)',
        'categories_table_name_ne' => 'नाम (NE)',
        'categories_table_slug' => 'स्लग',
        'categories_table_status' => 'स्थिति',
        'categories_status_active' => 'सक्रिय',
        'categories_status_inactive' => 'निष्क्रिय',
        'categories_saved_ok' => 'श्रेणी सुरक्षित भयो।',
        'categories_deleted_ok' => 'श्रेणी हटाइयो।',
        'categories_delete_blocked' => ':count लिस्टिङहरूले यो श्रेणी प्रयोग गर्छन्। निष्क्रिय बनाउनुहोस् वा ती लिस्टिङहरू पहिले सार्नुहोस्।',
        'categories_empty' => 'अहिलेसम्म कुनै श्रेणी छैन — पहिलो थप्नुहोस्।',
        'categories_search_placeholder' => 'नामले खोज्नुहोस्…',
        'category_required_label' => 'पेस गर्दा श्रेणी अनिवार्य',
        'category_required_help' => 'सदस्य र व्यवस्थापकले लिस्टिङ बनाउँदा वा सम्पादन गर्दा श्रेणी छान्नैपर्छ।',
```

And add the new top-level `member` block just before `'flash' => [`:

```php
    'member' => [
        'field_category' => 'श्रेणी',
        'category_none' => 'श्रेणी छान्नुहोस्…',
    ],

```

- [ ] **Step 3: Verify both files parse**

```bash
php -l lang/en/business_directory.php && php -l lang/ne/business_directory.php
```

Expected: both report `No syntax errors detected`.

- [ ] **Step 4: Commit**

```bash
git add lang/en/business_directory.php lang/ne/business_directory.php
git commit -m "$(cat <<'EOF'
i18n(business-directory): translations for categories admin + picker

Branch: feature/business-directory-admin-create

Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>
EOF
)"
```

---

## Task 5: `CategoriesIndex` Livewire component + view + tests (TDD)

**Files:**
- Create: `app/Livewire/Admin/BusinessDirectory/CategoriesIndex.php`
- Create: `resources/views/livewire/admin/business-directory/categories-index.blade.php`
- Create: `tests/Feature/Admin/BusinessDirectory/CategoriesIndexTest.php`

- [ ] **Step 1: Create a stub component so Livewire can resolve it**

Path: `app/Livewire/Admin/BusinessDirectory/CategoriesIndex.php`

```php
<?php

namespace App\Livewire\Admin\BusinessDirectory;

use App\Models\BusinessCategory;
use App\Services\BusinessDirectory\SlugGenerator;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Tenant admin page for the Categories tab on /admin/business-directory.
 *
 * One Livewire page hosts both the table and the create/edit modal so
 * admins never leave the URL — mirrors the existing FieldsConfig pattern
 * for reference data on a single screen. Slugs are auto-generated from
 * name_en via the existing SlugGenerator (shared with listing slugs).
 *
 * Authorization is split:
 *   - `business_directory.categories.view`   → page-level read
 *   - `business_directory.categories.manage` → openCreate/openEdit/save/delete/toggleActive
 */
class CategoriesIndex extends Component
{
    use WithPagination;

    public string $search = '';

    public bool $showForm = false;

    public ?int $editingId = null;

    public string $name_en = '';

    public string $name_ne = '';

    public bool $is_active = true;

    /** @var array<int, string> */
    protected $queryString = ['search'];

    public function mount(): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'business_directory.categories.view')) {
            abort(403);
        }
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function openCreate(): void
    {
        $this->authorizeManage();
        $this->resetForm();
        $this->showForm = true;
    }

    public function openEdit(int $id): void
    {
        $this->authorizeManage();
        $category = BusinessCategory::query()->findOrFail($id);
        $this->editingId = $category->id;
        $this->name_en = $category->name_en;
        $this->name_ne = $category->name_ne;
        $this->is_active = $category->is_active;
        $this->showForm = true;
    }

    public function closeForm(): void
    {
        $this->resetForm();
    }

    public function save(): void
    {
        $this->authorizeManage();

        $this->validate([
            'name_en' => ['required', 'string', 'max:120'],
            'name_ne' => ['required', 'string', 'max:120'],
            'is_active' => ['boolean'],
        ]);

        $slug = SlugGenerator::generate($this->name_en, $this->editingId);

        BusinessCategory::query()->updateOrCreate(
            ['id' => $this->editingId],
            [
                'name_en' => $this->name_en,
                'name_ne' => $this->name_ne,
                'slug' => $slug,
                'is_active' => $this->is_active,
            ],
        );

        session()->flash('ok', __('business_directory.admin.categories_saved_ok'));
        $this->resetForm();
    }

    public function toggleActive(int $id): void
    {
        $this->authorizeManage();
        $category = BusinessCategory::query()->findOrFail($id);
        $category->update(['is_active' => ! $category->is_active]);
    }

    public function delete(int $id): void
    {
        $this->authorizeManage();
        $category = BusinessCategory::query()->findOrFail($id);

        $count = $category->listings()->count();
        if ($count > 0) {
            session()->flash('error', __('business_directory.admin.categories_delete_blocked', ['count' => $count]));
            return;
        }

        $category->delete();
        session()->flash('ok', __('business_directory.admin.categories_deleted_ok'));
    }

    public function render(): View
    {
        $query = BusinessCategory::query()->orderBy('name_en');

        if ($this->search !== '') {
            $like = '%'.$this->search.'%';
            $query->where(function ($q) use ($like) {
                $q->where('name_en', 'like', $like)
                    ->orWhere('name_ne', 'like', $like)
                    ->orWhere('slug', 'like', $like);
            });
        }

        return view('livewire.admin.business-directory.categories-index', [
            'categories' => $query->paginate(20),
        ])->layout('layouts.dashboard');
    }

    private function authorizeManage(): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'business_directory.categories.manage')) {
            abort(403);
        }
    }

    private function resetForm(): void
    {
        $this->showForm = false;
        $this->editingId = null;
        $this->name_en = '';
        $this->name_ne = '';
        $this->is_active = true;
        $this->resetErrorBag();
    }
}
```

- [ ] **Step 2: Create the view**

Path: `resources/views/livewire/admin/business-directory/categories-index.blade.php`

```blade
@section('title', __('business_directory.admin.categories_title'))

<div class="space-y-6">
    @if (session('ok'))
        <div class="border-l-4 border-emerald-500 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
            {{ session('ok') }}
        </div>
    @endif
    @if (session('error'))
        <div class="border-l-4 border-rose-500 bg-rose-50 px-4 py-3 text-sm text-rose-800">
            {{ session('error') }}
        </div>
    @endif

    <div class="border border-border bg-white shadow-sm">
        <x-business-directory.admin-tabs active="categories" />

        <div class="flex flex-wrap items-center justify-between gap-3 px-3 py-2">
            <div>
                <h2 class="text-sm font-semibold text-text">{{ __('business_directory.admin.categories_title') }}</h2>
                <p class="text-xs text-text-muted">{{ __('business_directory.admin.categories_subtitle') }}</p>
            </div>
            @if (\App\Support\Permissions\PermissionHelper::adminCan(auth('admin')->user(), 'business_directory.categories.manage'))
                <button type="button" wire:click="openCreate"
                        class="inline-flex items-center gap-1 bg-brand-primary px-3 py-1.5 text-sm font-semibold text-white hover:opacity-90"
                        data-testid="add-category-button">
                    <i class="ph ph-plus"></i>
                    {{ __('business_directory.admin.categories_add_button') }}
                </button>
            @endif
        </div>

        <div class="border-t border-border"></div>

        <div class="flex flex-wrap items-end justify-end gap-3 px-3 py-2">
            <input type="search" wire:model.live.debounce.300ms="search"
                   placeholder="{{ __('business_directory.admin.categories_search_placeholder') }}"
                   class="w-full border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40 md:w-72">
        </div>

        <div class="border-t border-border"></div>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-border text-sm">
                <thead class="bg-surface-alt text-xs uppercase tracking-wide text-text-muted">
                    <tr>
                        <th class="px-4 py-3 text-left">{{ __('business_directory.admin.categories_table_name_en') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('business_directory.admin.categories_table_name_ne') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('business_directory.admin.categories_table_slug') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('business_directory.admin.categories_table_status') }}</th>
                        <th class="px-4 py-3 text-right">{{ __('Actions') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    @forelse ($categories as $c)
                        <tr class="hover:bg-surface-alt/50" data-testid="category-row-{{ $c->id }}">
                            <td class="px-4 py-3 text-text">{{ $c->name_en }}</td>
                            <td class="px-4 py-3 text-text-muted">{{ $c->name_ne }}</td>
                            <td class="px-4 py-3 text-text-muted">{{ $c->slug }}</td>
                            <td class="px-4 py-3">
                                @if ($c->is_active)
                                    <span class="inline-flex items-center bg-emerald-100 px-2 py-0.5 text-xs font-semibold text-emerald-700">
                                        {{ __('business_directory.admin.categories_status_active') }}
                                    </span>
                                @else
                                    <span class="inline-flex items-center bg-slate-100 px-2 py-0.5 text-xs font-semibold text-slate-700">
                                        {{ __('business_directory.admin.categories_status_inactive') }}
                                    </span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right space-x-2">
                                @if (\App\Support\Permissions\PermissionHelper::adminCan(auth('admin')->user(), 'business_directory.categories.manage'))
                                    <button type="button" wire:click="openEdit({{ $c->id }})"
                                            class="text-brand-primary hover:underline">{{ __('business_directory.admin.edit') }}</button>
                                    <button type="button" wire:click="toggleActive({{ $c->id }})"
                                            class="text-text-muted hover:underline">
                                        {{ $c->is_active ? __('business_directory.admin.categories_status_inactive') : __('business_directory.admin.categories_status_active') }}
                                    </button>
                                    <button type="button" wire:click="delete({{ $c->id }})"
                                            class="text-rose-600 hover:underline"
                                            wire:confirm="{{ __('business_directory.admin.delete') }}?">
                                        {{ __('business_directory.admin.delete') }}
                                    </button>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-4 py-8 text-center text-sm text-text-muted">
                                {{ __('business_directory.admin.categories_empty') }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($categories->hasPages())
            <div class="border-t border-border px-4 py-3">
                {{ $categories->links() }}
            </div>
        @endif
    </div>

    @if ($showForm)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/40">
            <div class="w-full max-w-md border border-border bg-white shadow-lg">
                <div class="border-b border-border px-4 py-3">
                    <h3 class="text-sm font-semibold text-text">
                        {{ $editingId ? __('business_directory.admin.categories_edit_title') : __('business_directory.admin.categories_add_button') }}
                    </h3>
                </div>
                <form wire:submit.prevent="save" class="space-y-3 px-4 py-3">
                    <div>
                        <label class="block text-sm font-medium" for="name_en">{{ __('business_directory.admin.categories_field_name_en') }}</label>
                        <input id="name_en" type="text" wire:model.defer="name_en" maxlength="120"
                               class="w-full border border-border bg-surface px-3 py-1.5 text-sm">
                        @error('name_en') <p class="text-error text-sm mt-1">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="block text-sm font-medium" for="name_ne">{{ __('business_directory.admin.categories_field_name_ne') }}</label>
                        <input id="name_ne" type="text" wire:model.defer="name_ne" maxlength="120"
                               class="w-full border border-border bg-surface px-3 py-1.5 text-sm">
                        @error('name_ne') <p class="text-error text-sm mt-1">{{ $message }}</p> @enderror
                    </div>
                    <label class="flex items-center gap-2">
                        <input type="checkbox" wire:model="is_active" class="size-4 border-border">
                        <span class="text-sm">{{ __('business_directory.admin.categories_status_active') }}</span>
                    </label>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" wire:click="closeForm"
                                class="border border-border bg-surface px-3 py-1.5 text-sm">
                            {{ __('business_directory.admin.cancel') }}
                        </button>
                        <button type="submit"
                                class="bg-brand-primary px-3 py-1.5 text-sm font-semibold text-white">
                            {{ __('business_directory.admin.save') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
```

- [ ] **Step 3: Create the test file with the 7 cases**

Path: `tests/Feature/Admin/BusinessDirectory/CategoriesIndexTest.php`

```php
<?php

namespace Tests\Feature\Admin\BusinessDirectory;

use App\Livewire\Admin\BusinessDirectory\CategoriesIndex;
use App\Models\AdminUser;
use App\Models\BusinessCategory;
use App\Models\BusinessListing;
use App\Models\District;
use App\Models\LocalLevel;
use App\Models\Permission;
use App\Models\Province;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

class CategoriesIndexTest extends TestCase
{
    use CreatesTenant;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);

        $province = Province::create(['name_en' => 'Bagmati', 'is_active' => true]);
        $district = District::create([
            'province_id' => $province->id,
            'name_en' => 'Kathmandu',
            'is_active' => true,
        ]);
        LocalLevel::create([
            'district_id' => $district->id,
            'name_en' => 'KMC',
            'type' => 'metropolitan',
            'is_active' => true,
        ]);
    }

    public function test_view_permission_required_to_mount(): void
    {
        $admin = AdminUser::factory()->create();
        session()->start();
        $this->actingAs($admin, 'admin');

        $component = new CategoriesIndex;

        try {
            $component->mount();
            $this->fail('Expected mount() to abort with 403.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    public function test_index_lists_existing_categories(): void
    {
        BusinessCategory::factory()->create(['name_en' => 'Food']);
        BusinessCategory::factory()->create(['name_en' => 'Tech']);

        $this->actingAsAdminWithPermissions(['business_directory.categories.view']);

        Livewire::test(CategoriesIndex::class)
            ->assertSee('Food')
            ->assertSee('Tech');
    }

    public function test_search_narrows_by_name(): void
    {
        BusinessCategory::factory()->create(['name_en' => 'Food']);
        BusinessCategory::factory()->create(['name_en' => 'Tech']);

        $this->actingAsAdminWithPermissions(['business_directory.categories.view']);

        Livewire::test(CategoriesIndex::class)
            ->set('search', 'Foo')
            ->assertSee('Food')
            ->assertDontSee('Tech');
    }

    public function test_save_creates_a_category_with_slug(): void
    {
        $this->actingAsAdminWithPermissions(['business_directory.categories.view', 'business_directory.categories.manage']);

        Livewire::test(CategoriesIndex::class)
            ->call('openCreate')
            ->set('name_en', 'Restaurants')
            ->set('name_ne', 'रेस्टुरेन्ट')
            ->call('save')
            ->assertHasNoErrors();

        $cat = BusinessCategory::query()->where('name_en', 'Restaurants')->first();
        $this->assertNotNull($cat);
        $this->assertSame('restaurants', $cat->slug);
        $this->assertTrue($cat->is_active);
    }

    public function test_save_blocks_when_admin_lacks_manage_permission(): void
    {
        $this->actingAsAdminWithPermissions(['business_directory.categories.view']);

        try {
            Livewire::test(CategoriesIndex::class)
                ->call('openCreate');
            $this->fail('Expected openCreate to abort with 403.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    public function test_edit_prefills_form(): void
    {
        $cat = BusinessCategory::factory()->create(['name_en' => 'Health', 'name_ne' => 'स्वास्थ्य']);

        $this->actingAsAdminWithPermissions(['business_directory.categories.view', 'business_directory.categories.manage']);

        Livewire::test(CategoriesIndex::class)
            ->call('openEdit', $cat->id)
            ->assertSet('name_en', 'Health')
            ->assertSet('name_ne', 'स्वास्थ्य')
            ->assertSet('editingId', $cat->id);
    }

    public function test_delete_is_blocked_when_category_has_listings(): void
    {
        $cat = BusinessCategory::factory()->create(['name_en' => 'Retail']);
        BusinessListing::factory()->create(['category_id' => $cat->id]);

        $this->actingAsAdminWithPermissions(['business_directory.categories.view', 'business_directory.categories.manage']);

        Livewire::test(CategoriesIndex::class)
            ->call('delete', $cat->id);

        $this->assertNotNull($cat->fresh(), 'category should still exist when listings reference it');
    }

    public function test_delete_succeeds_when_no_listings_reference_the_category(): void
    {
        $cat = BusinessCategory::factory()->create(['name_en' => 'Empty']);

        $this->actingAsAdminWithPermissions(['business_directory.categories.view', 'business_directory.categories.manage']);

        Livewire::test(CategoriesIndex::class)
            ->call('delete', $cat->id);

        $this->assertNull($cat->fresh());
    }

    /**
     * @param  list<string>  $permissions
     */
    private function actingAsAdminWithPermissions(array $permissions): AdminUser
    {
        $admin = AdminUser::factory()->create();

        foreach ($permissions as $permissionName) {
            $permission = Permission::query()->firstOrCreate(
                ['name' => $permissionName],
                [
                    'display_name' => ucfirst(str_replace('.', ' ', $permissionName)),
                    'group' => 'business_directory',
                ],
            );

            $admin->permissions()->syncWithoutDetaching([$permission->id]);
        }

        session()->start();
        $this->actingAs($admin, 'admin');

        return $admin;
    }
}
```

- [ ] **Step 4: Run autoload dump (new model + new component) + tests**

```bash
composer dump-autoload
php artisan test tests/Feature/Admin/BusinessDirectory/CategoriesIndexTest.php
```

Expected: 8 passed. Note: the `cancel` and `save` keys referenced by the
blade modal exist already in `lang/en/business_directory.php` under
`admin.cancel` / `admin.save` (lines 18–19); no extra i18n needed.

If a test about `edit` / `delete` labels fails because the blade uses
`__('business_directory.admin.delete')` but you haven't checked that key —
those labels are already in the lang file (lines 15–17 reference
`'view' / 'edit' / 'delete'`).

- [ ] **Step 5: Commit**

```bash
git add app/Livewire/Admin/BusinessDirectory/CategoriesIndex.php \
        resources/views/livewire/admin/business-directory/categories-index.blade.php \
        tests/Feature/Admin/BusinessDirectory/CategoriesIndexTest.php
git commit -m "$(cat <<'EOF'
feat(business-directory): admin Categories tab Livewire page + tests

Table + inline modal-form for category CRUD. Manage actions gated by
business_directory.categories.manage; page-level read gated by
.categories.view. Slugs auto-generated. Delete is blocked when the
category is in use; admins are nudged to deactivate instead.

8 tests / 21 assertions.

Branch: feature/business-directory-admin-create

Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>
EOF
)"
```

---

## Task 6: Route registration + admin-tabs partial + listings tab insertion

**Files:**
- Create: `resources/views/components/business-directory/admin-tabs.blade.php`
- Modify: `routes/tenant-web.php`
- Modify: `resources/views/livewire/admin/business-directory/index.blade.php`

- [ ] **Step 1: Create the tab partial**

Path: `resources/views/components/business-directory/admin-tabs.blade.php`

```blade
@props(['active' => 'listings'])

<div class="flex items-center gap-4 border-b border-border px-3">
    <a href="{{ route('admin.business-directory.index') }}"
       class="inline-flex items-center px-1 py-2 text-sm font-semibold {{ $active === 'listings' ? 'border-b-2 border-brand-primary text-brand-primary' : 'text-text-muted hover:text-text' }}"
       data-testid="tab-listings">
        {{ __('business_directory.module_name') }}
    </a>
    @if (\App\Support\Permissions\PermissionHelper::adminCan(auth('admin')->user(), 'business_directory.categories.view'))
        <a href="{{ route('admin.business-directory.categories.index') }}"
           class="inline-flex items-center px-1 py-2 text-sm font-semibold {{ $active === 'categories' ? 'border-b-2 border-brand-primary text-brand-primary' : 'text-text-muted hover:text-text' }}"
           data-testid="tab-categories">
            {{ __('business_directory.admin.categories_tab_label') }}
        </a>
    @endif
</div>
```

- [ ] **Step 2: Register the route**

Open `routes/tenant-web.php`. Locate the `module:business_directory` group
(around line 734). Inside the group, add the new route **before** the
`…/{listing}` route (mirrors how the create route is placed):

```php
        Route::get('/admin/business-directory/categories', \App\Livewire\Admin\BusinessDirectory\CategoriesIndex::class)
            ->middleware('admin.permission:business_directory.categories.view')
            ->name('admin.business-directory.categories.index');
```

The final order inside the group is now:
1. `/admin/business-directory` (Index)
2. `/admin/business-directory/fields` (redirect)
3. `/admin/business-directory/settings` (redirect)
4. `/admin/business-directory/categories` (CategoriesIndex) ← **new**
5. `/admin/business-directory/create` (Create)
6. `/admin/business-directory/{listing}` (Detail, whereNumber)

- [ ] **Step 3: Insert the tab partial at the top of the listings page**

Open `resources/views/livewire/admin/business-directory/index.blade.php`.
Locate the inner panel div (currently starts with `<div class="border
border-border bg-white shadow-sm">` around line 8). Insert the tab partial
as the first child of that div, immediately after the opening tag:

Find:
```blade
    <div class="border border-border bg-white shadow-sm">
        {{-- Header: title + pending badge --}}
        <div class="flex flex-wrap items-center justify-between gap-3 px-3 py-2">
```

Replace with:
```blade
    <div class="border border-border bg-white shadow-sm">
        <x-business-directory.admin-tabs active="listings" />

        {{-- Header: title + pending badge --}}
        <div class="flex flex-wrap items-center justify-between gap-3 px-3 py-2">
```

- [ ] **Step 4: Verify the route resolves**

```bash
php artisan route:clear
php artisan route:list 2>&1 | grep "business-directory/categories"
```

Expected: a single matching line ending in `admin.business-directory.categories.index`.

- [ ] **Step 5: Run the existing IndexTest to make sure the tab insertion doesn't break the "Add business" visibility tests from the previous PR**

```bash
php artisan view:clear
php artisan test tests/Feature/Admin/BusinessDirectory/IndexTest.php
```

Expected: 7 passed (the existing 5 + the 2 button-visibility tests from
the prior feature). If `add_business_button_visible_with_moderate_permission`
fails because the tab partial swallowed the heading row — recheck that the
button block still lives inside the second `flex flex-wrap items-center
justify-between` row (not the new tab row).

- [ ] **Step 6: Commit**

```bash
git add resources/views/components/business-directory/admin-tabs.blade.php \
        routes/tenant-web.php \
        resources/views/livewire/admin/business-directory/index.blade.php
git commit -m "$(cat <<'EOF'
feat(business-directory): wire categories tab on admin business-directory page

Registers GET /admin/business-directory/categories under the
business_directory module gate and adds a shared tab partial used by
both the listings index and the new categories index page. Tab to
categories is itself gated by business_directory.categories.view.

Branch: feature/business-directory-admin-create

Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>
EOF
)"
```

---

## Task 7: `categoryRequired` setting on the Settings tab

**Files:**
- Modify: `app/Livewire/Admin/BusinessDirectory/Settings.php`
- Modify: `resources/views/livewire/admin/business-directory/settings.blade.php`
- Modify: `tests/Feature/Admin/BusinessDirectory/SettingsTest.php`

- [ ] **Step 1: Add the failing persistence test**

Open `tests/Feature/Admin/BusinessDirectory/SettingsTest.php`. Append a
new test (above the private helper at the bottom):

```php
public function test_category_required_toggle_persists(): void
{
    $this->actingAsAdminWithPermissions(['business_directory.settings.manage']);

    Livewire::test(\App\Livewire\Admin\BusinessDirectory\Settings::class)
        ->set('categoryRequired', true)
        ->call('save')
        ->assertHasNoErrors();

    $value = (array) (\App\Models\AppSetting::query()
        ->where('key', 'business_directory')->first()?->value_json ?? []);
    $this->assertTrue($value['category_required'] ?? false);
}
```

- [ ] **Step 2: Run the test, expect failure**

```bash
php artisan test --filter test_category_required_toggle_persists
```

Expected: 1 failed (no `categoryRequired` property on Settings).

- [ ] **Step 3: Add the property + read + write**

Open `app/Livewire/Admin/BusinessDirectory/Settings.php`. Make three small
changes:

3a. Add the public property next to the others (around line 35):

```php
    public bool $categoryRequired = false;
```

So the property list becomes:
```php
    public bool $gpsEnabled = false;

    public bool $autoApprove = false;

    public bool $publicEnabled = true;

    public string $locationDepth = 'district';

    public bool $categoryRequired = false;
```

3b. In `mount()`, hydrate it from the settings blob. Locate the last
hydration line (`$this->locationDepth = ...`) and add a new line below it:

```php
        $this->categoryRequired = (bool)   ($settings['category_required']        ?? false);
```

3c. In `save()`, add the key to the `value_json` array passed to
`AppSetting::updateValue`. Find the existing array (4 keys) and add a
fifth:

Find:
```php
        AppSetting::updateValue('business_directory', [
            'value_json' => [
                'gps_enabled'             => $this->gpsEnabled,
                'auto_approve'            => $this->autoApprove,
                'public_enabled'          => $this->publicEnabled,
                'location_required_depth' => $this->locationDepth,
            ],
        ], $admin?->id);
```

Replace with:
```php
        AppSetting::updateValue('business_directory', [
            'value_json' => [
                'gps_enabled'             => $this->gpsEnabled,
                'auto_approve'            => $this->autoApprove,
                'public_enabled'          => $this->publicEnabled,
                'location_required_depth' => $this->locationDepth,
                'category_required'       => $this->categoryRequired,
            ],
        ], $admin?->id);
```

- [ ] **Step 4: Add the blade row**

Open `resources/views/livewire/admin/business-directory/settings.blade.php`.
Locate the existing `publicEnabled` checkbox block (find the line
containing `wire:model="publicEnabled"`). Copy the surrounding `<label>`
block and add a parallel one immediately below it for `categoryRequired`.

For example, if the existing block is:
```blade
            <label class="flex items-start gap-3">
                <input type="checkbox" wire:model="publicEnabled" ... />
                <div>
                    <span class="...">{{ __('business_directory.admin.public_enabled_label') }}</span>
                    <span class="...">{{ __('business_directory.admin.public_enabled_help') }}</span>
                </div>
            </label>
```

Add below it (copy verbatim, just switch the keys):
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

(Match the surrounding markup if it differs — the project uses plain
checkboxes in this view, no `<x-admin.toggle>` component.)

- [ ] **Step 5: Run the test, expect green**

```bash
php artisan test --filter test_category_required_toggle_persists
```

Expected: 1 passed.

- [ ] **Step 6: Run the full SettingsTest class to ensure no regression**

```bash
php artisan test tests/Feature/Admin/BusinessDirectory/SettingsTest.php
```

Expected: all previously-green tests still pass + the new one.

- [ ] **Step 7: Commit**

```bash
git add app/Livewire/Admin/BusinessDirectory/Settings.php \
        resources/views/livewire/admin/business-directory/settings.blade.php \
        tests/Feature/Admin/BusinessDirectory/SettingsTest.php
git commit -m "$(cat <<'EOF'
feat(business-directory): tenant-configurable category_required setting

Adds a fifth toggle to the business-directory settings tab. When on, both
the admin Create form and the member self-service Form must include a
category_id on submit. Default off; existing tenants keep all listings
valid until the admin opts in.

Branch: feature/business-directory-admin-create

Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>
EOF
)"
```

---

## Task 8: Shared blade partial gains `$categories` prop + category select

**Files:**
- Modify: `resources/views/components/business-directory/listing-form-fields.blade.php`

- [ ] **Step 1: Add the prop and select markup**

Open `resources/views/components/business-directory/listing-form-fields.blade.php`.

8a. Update the `@props` declaration at the top of the file. Find:

```blade
@props([
    'locationDepth' => 'district',
    'gpsEnabled' => false,
    'definitions' => null,
])
```

Replace with:
```blade
@props([
    'locationDepth' => 'district',
    'gpsEnabled' => false,
    'definitions' => null,
    'categories' => null,
])
```

8b. Insert the category select between the `phone_primary` block and the
location grid. Find:

```blade
<div>
    <label class="block text-sm font-medium" for="phone_primary">
        {{ __('business_directory.member.field_phone_primary') }}
    </label>
    <input id="phone_primary" type="tel" class="input input-bordered w-full"
        wire:model.defer="phone_primary" maxlength="32" />
    @error('phone_primary')
        <p class="text-error text-sm mt-1">{{ $message }}</p>
    @enderror
</div>

<div class="grid grid-cols-1 md:grid-cols-3 gap-4">
```

Replace with:
```blade
<div>
    <label class="block text-sm font-medium" for="phone_primary">
        {{ __('business_directory.member.field_phone_primary') }}
    </label>
    <input id="phone_primary" type="tel" class="input input-bordered w-full"
        wire:model.defer="phone_primary" maxlength="32" />
    @error('phone_primary')
        <p class="text-error text-sm mt-1">{{ $message }}</p>
    @enderror
</div>

@if ($categories && $categories->isNotEmpty())
    <div>
        <label class="block text-sm font-medium" for="category_id">
            {{ __('business_directory.member.field_category') }}
        </label>
        <select id="category_id" wire:model.defer="category_id"
                class="select select-bordered w-full"
                data-testid="category-picker">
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

<div class="grid grid-cols-1 md:grid-cols-3 gap-4">
```

- [ ] **Step 2: Smoke-check existing member form tests (the partial change is opt-in via the new prop, so they should still pass with no behaviour change)**

```bash
php artisan view:clear
php artisan test tests/Feature/User/BusinessListing/FormTest.php
```

Expected: 5 passed (existing tests). The member form does not yet pass
`$categories` to the partial — Task 9 will wire that up.

- [ ] **Step 3: Commit**

```bash
git add resources/views/components/business-directory/listing-form-fields.blade.php
git commit -m "$(cat <<'EOF'
feat(business-directory): add categories prop to shared listing form partial

The select renders only when the caller passes a non-empty Collection of
categories, so existing call sites (member form pre-Task-9) keep their
current behaviour. Member and admin Livewire forms will pass the active
categories list in the next two tasks.

Branch: feature/business-directory-admin-create

Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>
EOF
)"
```

---

## Task 9: Member self-service form picks up category

**Files:**
- Modify: `app/Livewire/User/BusinessListing/Form.php`
- Modify: `tests/Feature/User/BusinessListing/FormTest.php`

- [ ] **Step 1: Add the failing test**

Open `tests/Feature/User/BusinessListing/FormTest.php`. Add at the end of
the class (before the closing `}`), keeping the existing helper unchanged
if any:

```php
public function test_member_submit_persists_category_when_picked(): void
{
    $user = User::factory()->create();
    $this->actingAs($user, 'web');

    $cat = \App\Models\BusinessCategory::factory()->create(['name_en' => 'Food']);

    Livewire::test(Form::class)
        ->set('business_name', 'Acme Cafe')
        ->set('phone_primary', '+9779800000050')
        ->set('province_id', Province::query()->value('id'))
        ->set('district_id', District::query()->value('id'))
        ->set('local_level_id', LocalLevel::query()->value('id'))
        ->set('category_id', $cat->id)
        ->call('submit')
        ->assertHasNoErrors();

    $listing = BusinessListing::query()->where('user_id', $user->id)->first();
    $this->assertNotNull($listing);
    $this->assertSame($cat->id, $listing->category_id);
}

public function test_member_submit_rejects_when_category_required_and_blank(): void
{
    \App\Models\AppSetting::updateValue('business_directory', [
        'value_json' => ['category_required' => true, 'location_required_depth' => 'district'],
    ]);
    $user = User::factory()->create();
    $this->actingAs($user, 'web');

    \App\Models\BusinessCategory::factory()->create(['name_en' => 'Food']);

    Livewire::test(Form::class)
        ->set('business_name', 'Acme')
        ->set('phone_primary', '+9779800000051')
        ->set('province_id', Province::query()->value('id'))
        ->set('district_id', District::query()->value('id'))
        ->set('local_level_id', LocalLevel::query()->value('id'))
        // category_id intentionally null
        ->call('submit')
        ->assertHasErrors(['category_id']);
}
```

- [ ] **Step 2: Run the new tests, expect failures**

```bash
php artisan test --filter "test_member_submit_persists_category_when_picked|test_member_submit_rejects_when_category_required_and_blank"
```

Expected: 2 failed (Form has no `$category_id` property).

- [ ] **Step 3: Add the property + mount hydration + render data + validation**

Open `app/Livewire/User/BusinessListing/Form.php`.

3a. Add the new public property next to the other location fields (around
line 50). Find:

```php
    public ?string $gps_lat = null;

    public ?string $gps_lng = null;
```

Replace with:
```php
    public ?string $gps_lat = null;

    public ?string $gps_lng = null;

    public ?int $category_id = null;
```

3b. In `mount()`, hydrate from the existing listing when present. Locate
the block that hydrates the other fields from `$this->listing` (around
line 68–82). Inside the `if ($this->listing) { … }` block, add (anywhere
inside the block, e.g., right after `$this->gps_lng = …`):

```php
            $this->category_id = $this->listing->category_id;
```

3c. In `fixedAttributes()` (around line 149), add the key:

Find:
```php
        return [
            'business_name' => $this->business_name,
            'phone_primary' => $this->phone_primary,
            'province_id' => $this->province_id,
            'district_id' => $this->district_id,
            'local_level_id' => $this->local_level_id,
            'gps_lat' => $this->gps_lat,
            'gps_lng' => $this->gps_lng,
        ];
```

Replace with:
```php
        return [
            'business_name' => $this->business_name,
            'phone_primary' => $this->phone_primary,
            'province_id' => $this->province_id,
            'district_id' => $this->district_id,
            'local_level_id' => $this->local_level_id,
            'gps_lat' => $this->gps_lat,
            'gps_lng' => $this->gps_lng,
            'category_id' => $this->category_id,
        ];
```

3d. In `validateForm()`, add the category rule. Find the `gpsEnabled()`
block and add a category block right after it (still inside `validateForm`,
before the EAV `foreach` loop):

```php
        $categoryRequired = (bool) ($this->settings()['category_required'] ?? false);
        $rules['category_id'] = $categoryRequired
            ? ['required', 'integer', 'exists:business_categories,id,is_active,1']
            : ['nullable', 'integer', 'exists:business_categories,id,is_active,1'];
```

The final order inside `validateForm()` is: business_name, phone_primary,
location depth fields, GPS, **category**, EAV required fields.

3e. In `render()`, expose `$categories` to the view. Find:

```php
        return view('livewire.user.business-listing.form', [
            'definitions' => $definitions,
            'gpsEnabled' => $this->gpsEnabled(),
            'locationDepth' => (string) ($this->settings()['location_required_depth'] ?? 'district'),
            'readonly' => $this->readonly,
            'listing' => $this->listing,
        ])->layout('layouts.dashboard');
```

Replace with:
```php
        $categories = \App\Models\BusinessCategory::query()
            ->active()
            ->orderBy('name_en')
            ->get(['id', 'name_en', 'name_ne']);

        return view('livewire.user.business-listing.form', [
            'definitions' => $definitions,
            'categories' => $categories,
            'gpsEnabled' => $this->gpsEnabled(),
            'locationDepth' => (string) ($this->settings()['location_required_depth'] ?? 'district'),
            'readonly' => $this->readonly,
            'listing' => $this->listing,
        ])->layout('layouts.dashboard');
```

- [ ] **Step 4: Pass `:categories` through the member form blade**

Open `resources/views/livewire/user/business-listing/form.blade.php`.
Locate the `<x-business-directory.listing-form-fields ... />` invocation
and add `:categories="$categories"` as a new attribute:

Find:
```blade
            <x-business-directory.listing-form-fields
                :locationDepth="$locationDepth"
                :gpsEnabled="$gpsEnabled"
                :definitions="$definitions" />
```

Replace with:
```blade
            <x-business-directory.listing-form-fields
                :locationDepth="$locationDepth"
                :gpsEnabled="$gpsEnabled"
                :definitions="$definitions"
                :categories="$categories" />
```

- [ ] **Step 5: Run the new tests + the full member form suite, expect green**

```bash
php artisan view:clear
php artisan test tests/Feature/User/BusinessListing/FormTest.php
```

Expected: 7 passed (5 existing + 2 new).

- [ ] **Step 6: Commit**

```bash
git add app/Livewire/User/BusinessListing/Form.php \
        resources/views/livewire/user/business-listing/form.blade.php \
        tests/Feature/User/BusinessListing/FormTest.php
git commit -m "$(cat <<'EOF'
feat(business-directory): member form picks up category_id

Hydrates from the existing listing, persists through fixedAttributes(),
validates against active categories. Tenant setting category_required
flips the rule from nullable → required. Active-set check via
exists:…,is_active,1 means a previously-stored inactive category fails
on next edit.

7 tests / 26 assertions in FormTest.

Branch: feature/business-directory-admin-create

Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>
EOF
)"
```

---

## Task 10: Admin `Create` form picks up category

**Files:**
- Modify: `app/Livewire/Admin/BusinessDirectory/Create.php`
- Modify: `resources/views/livewire/admin/business-directory/create.blade.php`
- Modify: `tests/Feature/Admin/BusinessDirectory/CreateTest.php`

- [ ] **Step 1: Add the failing test**

Open `tests/Feature/Admin/BusinessDirectory/CreateTest.php`. Add at the
end of the class (before the private helper at the bottom):

```php
public function test_admin_create_persists_category_when_picked(): void
{
    AppSetting::updateValue('business_directory', [
        'value_json' => ['location_required_depth' => 'district', 'gps_enabled' => false, 'auto_approve' => false, 'public_enabled' => true, 'category_required' => false],
    ]);
    $owner = User::factory()->create(['is_member' => true]);
    $cat = \App\Models\BusinessCategory::factory()->create(['name_en' => 'Food']);

    $admin = $this->actingAsAdminWithPermissions(['business_directory.moderate']);

    Livewire::test(\App\Livewire\Admin\BusinessDirectory\Create::class)
        ->set('userId', $owner->id)
        ->set('business_name', 'Acme Co')
        ->set('phone_primary', '+9779800000060')
        ->set('province_id', Province::query()->value('id'))
        ->set('district_id', District::query()->value('id'))
        ->set('local_level_id', LocalLevel::query()->value('id'))
        ->set('category_id', $cat->id)
        ->call('submit')
        ->assertHasNoErrors();

    $listing = BusinessListing::query()->where('user_id', $owner->id)->first();
    $this->assertNotNull($listing);
    $this->assertSame($cat->id, $listing->category_id);
}

public function test_admin_create_rejects_when_category_required_and_blank(): void
{
    AppSetting::updateValue('business_directory', [
        'value_json' => ['location_required_depth' => 'district', 'gps_enabled' => false, 'auto_approve' => false, 'public_enabled' => true, 'category_required' => true],
    ]);
    $owner = User::factory()->create(['is_member' => true]);
    \App\Models\BusinessCategory::factory()->create(['name_en' => 'Food']);

    $this->actingAsAdminWithPermissions(['business_directory.moderate']);

    Livewire::test(\App\Livewire\Admin\BusinessDirectory\Create::class)
        ->set('userId', $owner->id)
        ->set('business_name', 'Acme Co')
        ->set('phone_primary', '+9779800000061')
        ->set('province_id', Province::query()->value('id'))
        ->set('district_id', District::query()->value('id'))
        ->set('local_level_id', LocalLevel::query()->value('id'))
        // category_id intentionally null
        ->call('submit')
        ->assertHasErrors(['category_id']);
}
```

- [ ] **Step 2: Run the new tests, expect failures**

```bash
php artisan test --filter "test_admin_create_persists_category_when_picked|test_admin_create_rejects_when_category_required_and_blank"
```

Expected: 2 failed (Create has no `$category_id` property).

- [ ] **Step 3: Add the property + validation + render data + fixedAttributes**

Open `app/Livewire/Admin/BusinessDirectory/Create.php`.

3a. Add the new public property near the other location fields. Find:

```php
    public ?string $gps_lat = null;

    public ?string $gps_lng = null;
```

Replace with:
```php
    public ?string $gps_lat = null;

    public ?string $gps_lng = null;

    public ?int $category_id = null;
```

3b. In `rules()`, add the category rule. Find the GPS block (around the
existing `if ($this->gpsEnabled())` clause) and add immediately after it,
before the EAV `foreach` loop:

```php
        $categoryRequired = (bool) ($this->settings()['category_required'] ?? false);
        $rules['category_id'] = $categoryRequired
            ? ['required', 'integer', 'exists:business_categories,id,is_active,1']
            : ['nullable', 'integer', 'exists:business_categories,id,is_active,1'];
```

3c. In `fixedAttributes()`, add the key:

Find:
```php
        return [
            'business_name' => $this->business_name,
            'phone_primary' => $this->phone_primary,
            'province_id' => $this->province_id,
            'district_id' => $this->district_id,
            'local_level_id' => $this->local_level_id,
            'gps_lat' => $this->gps_lat,
            'gps_lng' => $this->gps_lng,
        ];
```

Replace with:
```php
        return [
            'business_name' => $this->business_name,
            'phone_primary' => $this->phone_primary,
            'province_id' => $this->province_id,
            'district_id' => $this->district_id,
            'local_level_id' => $this->local_level_id,
            'gps_lat' => $this->gps_lat,
            'gps_lng' => $this->gps_lng,
            'category_id' => $this->category_id,
        ];
```

3d. In `render()`, load and expose `$categories`. Find:

```php
        return view('livewire.admin.business-directory.create', [
            'eligibleUsers' => $eligibleUsers,
            'definitions' => $definitions,
            'gpsEnabled' => $this->gpsEnabled(),
            'locationDepth' => (string) ($this->settings()['location_required_depth'] ?? 'district'),
        ])->layout('layouts.dashboard');
```

Replace with:
```php
        $categories = \App\Models\BusinessCategory::query()
            ->active()
            ->orderBy('name_en')
            ->get(['id', 'name_en', 'name_ne']);

        return view('livewire.admin.business-directory.create', [
            'eligibleUsers' => $eligibleUsers,
            'definitions' => $definitions,
            'categories' => $categories,
            'gpsEnabled' => $this->gpsEnabled(),
            'locationDepth' => (string) ($this->settings()['location_required_depth'] ?? 'district'),
        ])->layout('layouts.dashboard');
```

- [ ] **Step 4: Pass `:categories` through the admin Create blade**

Open `resources/views/livewire/admin/business-directory/create.blade.php`.
Locate the partial invocation and add `:categories="$categories"`:

Find:
```blade
        <x-business-directory.listing-form-fields
            :locationDepth="$locationDepth"
            :gpsEnabled="$gpsEnabled"
            :definitions="$definitions" />
```

Replace with:
```blade
        <x-business-directory.listing-form-fields
            :locationDepth="$locationDepth"
            :gpsEnabled="$gpsEnabled"
            :definitions="$definitions"
            :categories="$categories" />
```

- [ ] **Step 5: Run the full Admin CreateTest + Service tests**

```bash
php artisan view:clear
php artisan test tests/Feature/Admin/BusinessDirectory/CreateTest.php
```

Expected: 10 passed (8 existing + 2 new).

- [ ] **Step 6: Add and run unit tests asserting the service round-trips category_id**

Open `tests/Unit/Services/BusinessDirectory/ListingServiceTest.php`. Add
two tests above the `validAttrs()` helper:

```php
public function test_submit_persists_category_id(): void
{
    $cat = \App\Models\BusinessCategory::factory()->create(['name_en' => 'Food']);
    $member = User::factory()->create();

    $listing = app(ListingService::class)->submit(
        $member,
        $this->validAttrs(['business_name' => 'Cafe', 'category_id' => $cat->id]),
        [],
    );

    $this->assertSame($cat->id, $listing->category_id);
}

public function test_createByAdmin_persists_category_id(): void
{
    $cat = \App\Models\BusinessCategory::factory()->create(['name_en' => 'Tech']);
    $owner = User::factory()->create();
    $admin = AdminUser::factory()->create();

    $listing = app(ListingService::class)->createByAdmin(
        $owner,
        $admin,
        $this->validAttrs(['business_name' => 'Tech Co', 'category_id' => $cat->id]),
        [],
    );

    $this->assertSame($cat->id, $listing->category_id);
}
```

Then run:
```bash
php artisan test --filter "test_submit_persists_category_id|test_createByAdmin_persists_category_id"
```

Expected: 2 passed. The service methods already accept arbitrary keys in
`$attributes` and pass them to `BusinessListing::create([...])` /
`update(...)`. The new `category_id` in `$fillable` (Task 2) is what
makes the assertion green.

- [ ] **Step 7: Commit**

```bash
git add app/Livewire/Admin/BusinessDirectory/Create.php \
        resources/views/livewire/admin/business-directory/create.blade.php \
        tests/Feature/Admin/BusinessDirectory/CreateTest.php \
        tests/Unit/Services/BusinessDirectory/ListingServiceTest.php
git commit -m "$(cat <<'EOF'
feat(business-directory): admin Create form + service round-trip for category

Admin Create gains category_id with the same validation contract as the
member form (nullable vs required driven by app_settings.category_required).
Two unit tests confirm category_id round-trips through submit() and
createByAdmin() without service-method changes (the model fillable from
Task 2 is what carries it through).

Tests: 10 Admin Create, 2 Service unit.

Branch: feature/business-directory-admin-create

Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>
EOF
)"
```

---

## Task 11: Public API — `?category=<slug>` filter + `category` field on listing resource

**Files:**
- Modify: `app/Http/Resources/BusinessListingResource.php`
- Modify: `app/Http/Controllers/Api/V1/BusinessDirectory/BusinessDirectoryController.php`
- Modify: `tests/Feature/Api/V1/BusinessDirectory/BusinessDirectoryApiTest.php`

- [ ] **Step 1: Add the failing test (slug filter)**

Open `tests/Feature/Api/V1/BusinessDirectory/BusinessDirectoryApiTest.php`.
Append a new test (above the closing class brace, after the existing
tests):

```php
public function test_index_filters_by_category_slug(): void
{
    $food = \App\Models\BusinessCategory::factory()->create(['name_en' => 'Food', 'slug' => 'food']);
    $tech = \App\Models\BusinessCategory::factory()->create(['name_en' => 'Tech', 'slug' => 'tech']);

    \App\Models\BusinessListing::factory()->create(['category_id' => $food->id, 'business_name' => 'Cafe Tea']);
    \App\Models\BusinessListing::factory()->create(['category_id' => $tech->id, 'business_name' => 'CodeShop']);

    $this->getJson('/api/v1/businesses?category=food')
        ->assertOk()
        ->assertJsonPath('data.items.0.business_name', 'Cafe Tea')
        ->assertJsonMissing(['business_name' => 'CodeShop']);
}

public function test_index_exposes_category_object_on_each_item(): void
{
    $food = \App\Models\BusinessCategory::factory()->create(['name_en' => 'Food', 'slug' => 'food']);
    \App\Models\BusinessListing::factory()->create(['category_id' => $food->id]);

    $this->getJson('/api/v1/businesses')
        ->assertOk()
        ->assertJsonPath('data.items.0.category.slug', 'food')
        ->assertJsonPath('data.items.0.category.name_en', 'Food');
}
```

- [ ] **Step 2: Run the new tests, expect failures**

```bash
php artisan test --filter "test_index_filters_by_category_slug|test_index_exposes_category_object_on_each_item"
```

Expected: 2 failed (controller doesn't filter; resource doesn't surface
`category`).

- [ ] **Step 3: Extend the controller to filter by slug**

Open `app/Http/Controllers/Api/V1/BusinessDirectory/BusinessDirectoryController.php`.

3a. In `index()`, after the existing `$localLevelId` line and before the
query build, capture the slug:

Find:
```php
        $localLevelId = $request->integer('local_level_id') ?: null;

        $query = BusinessListing::active()
            ->with(['province', 'district', 'localLevel', 'fieldValues.definition']);
```

Replace with:
```php
        $localLevelId = $request->integer('local_level_id') ?: null;
        $categorySlug = trim((string) $request->query('category', ''));

        $query = BusinessListing::active()
            ->with(['province', 'district', 'localLevel', 'category', 'fieldValues.definition']);
```

3b. After the existing `if ($localLevelId)` block, add:

```php
        if ($categorySlug !== '') {
            $query->whereHas('category', function ($q) use ($categorySlug) {
                $q->where('slug', $categorySlug);
            });
        }
```

3c. Also extend `show()` to load the relation. Find:

```php
        $businessListing->load(['province', 'district', 'localLevel', 'fieldValues.definition']);
```

Replace with:
```php
        $businessListing->load(['province', 'district', 'localLevel', 'category', 'fieldValues.definition']);
```

- [ ] **Step 4: Extend the resource to emit the `category` object**

Open `app/Http/Resources/BusinessListingResource.php`. In `toArray()`,
add a `category` key after `location`. Find:

```php
            'gps' => $this->gps_lat !== null && $this->gps_lng !== null
                ? ['lat' => (float) $this->gps_lat, 'lng' => (float) $this->gps_lng]
                : null,
```

Insert directly after:
```php
            'category' => $this->whenLoaded('category', function () {
                if ($this->category === null) {
                    return null;
                }
                return [
                    'id' => $this->category->id,
                    'slug' => $this->category->slug,
                    'name_en' => $this->category->name_en,
                    'name_ne' => $this->category->name_ne,
                ];
            }, null),
```

- [ ] **Step 5: Run the two new tests, expect green**

```bash
php artisan test --filter "test_index_filters_by_category_slug|test_index_exposes_category_object_on_each_item"
```

Expected: 2 passed.

- [ ] **Step 6: Run the full BusinessDirectoryApiTest suite to confirm no regression**

```bash
php artisan test tests/Feature/Api/V1/BusinessDirectory/BusinessDirectoryApiTest.php
```

Expected: existing tests pass + the 2 new ones. (Note: the spec/finishing
summary documented 6 pre-existing API failures at the parent commit;
those remain unrelated and are NOT introduced by this task.)

- [ ] **Step 7: Commit**

```bash
git add app/Http/Controllers/Api/V1/BusinessDirectory/BusinessDirectoryController.php \
        app/Http/Resources/BusinessListingResource.php \
        tests/Feature/Api/V1/BusinessDirectory/BusinessDirectoryApiTest.php
git commit -m "$(cat <<'EOF'
feat(business-directory): public API filters by category slug + emits category

GET /api/v1/businesses?category=<slug> joins business_categories and
narrows the result set. Each item gains a 'category' object (or null
for uncategorised listings).

Branch: feature/business-directory-admin-create

Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>
EOF
)"
```

---

## Task 12: Public API — `GET /api/v1/businesses/categories` endpoint + tester sync

**Files:**
- Modify: `app/Http/Controllers/Api/V1/BusinessDirectory/BusinessDirectoryController.php` (add `categories()` action)
- Modify: `routes/tenant-api.php` (register the new route)
- Modify: `tests/Feature/Api/V1/BusinessDirectory/BusinessDirectoryApiTest.php` (3 new tests)
- Modify: `database/seeders/ApiEndpointDescriptionsSeeder.php` (new entry; mandatory per CLAUDE.md)

- [ ] **Step 1: Add the failing tests**

Append to `tests/Feature/Api/V1/BusinessDirectory/BusinessDirectoryApiTest.php`:

```php
public function test_categories_endpoint_returns_active_categories_sorted_by_name_en(): void
{
    \App\Models\BusinessCategory::factory()->create(['name_en' => 'Zoo', 'slug' => 'zoo']);
    \App\Models\BusinessCategory::factory()->create(['name_en' => 'Aardvark', 'slug' => 'aardvark']);
    \App\Models\BusinessCategory::factory()->inactive()->create(['name_en' => 'Hidden', 'slug' => 'hidden']);

    $resp = $this->getJson('/api/v1/businesses/categories')
        ->assertOk()
        ->assertJsonPath('data.items.0.slug', 'aardvark')
        ->assertJsonPath('data.items.1.slug', 'zoo');

    $resp->assertJsonMissing(['slug' => 'hidden']);
}

public function test_categories_endpoint_404s_when_public_disabled(): void
{
    \App\Models\AppSetting::updateValue('business_directory', [
        'value_json' => ['public_enabled' => false],
    ]);

    $this->getJson('/api/v1/businesses/categories')->assertNotFound();
}
```

- [ ] **Step 2: Run the new tests, expect failures**

```bash
php artisan test --filter "test_categories_endpoint_returns_active_categories_sorted_by_name_en|test_categories_endpoint_404s_when_public_disabled"
```

Expected: 2 failed (route + controller action don't exist).

- [ ] **Step 3: Add the controller action**

Open `app/Http/Controllers/Api/V1/BusinessDirectory/BusinessDirectoryController.php`.
Add a new method below `fields()`:

```php
    /**
     * Active categories list used by the public discovery UI to render a
     * filter chip strip. Honours the public kill switch.
     */
    public function categories(Request $request): JsonResponse
    {
        $this->ensurePublicEnabled();

        $items = \App\Models\BusinessCategory::query()
            ->active()
            ->orderBy('name_en')
            ->get(['id', 'slug', 'name_en', 'name_ne']);

        return ApiResponse::success(
            ['items' => $items->map(fn ($c) => [
                'id' => $c->id,
                'slug' => $c->slug,
                'name_en' => $c->name_en,
                'name_ne' => $c->name_ne,
            ])->all()],
            ['count' => $items->count()],
        );
    }
```

- [ ] **Step 4: Register the route**

Open `routes/tenant-api.php`. Locate the businesses group (around line 226).
Add the new route after `fields` and before `{businessListing}` so it isn't
shadowed by the numeric model binding:

Find:
```php
            Route::get('fields', [\App\Http\Controllers\Api\V1\BusinessDirectory\BusinessDirectoryController::class, 'fields'])
                ->name('api.v1.businesses.fields');
            Route::get('{businessListing}', [\App\Http\Controllers\Api\V1\BusinessDirectory\BusinessDirectoryController::class, 'show'])
```

Replace with:
```php
            Route::get('fields', [\App\Http\Controllers\Api\V1\BusinessDirectory\BusinessDirectoryController::class, 'fields'])
                ->name('api.v1.businesses.fields');
            Route::get('categories', [\App\Http\Controllers\Api\V1\BusinessDirectory\BusinessDirectoryController::class, 'categories'])
                ->name('api.v1.businesses.categories');
            Route::get('{businessListing}', [\App\Http\Controllers\Api\V1\BusinessDirectory\BusinessDirectoryController::class, 'show'])
```

- [ ] **Step 5: Run the two new tests, expect green**

```bash
php artisan route:clear
php artisan test --filter "test_categories_endpoint_returns_active_categories_sorted_by_name_en|test_categories_endpoint_404s_when_public_disabled"
```

Expected: 2 passed.

- [ ] **Step 6: Update the API tester seeder (MANDATORY per CLAUDE.md)**

Open `database/seeders/ApiEndpointDescriptionsSeeder.php`. Find the
existing Business Directory section (around line 901). Add a new entry
after the `/businesses/{businessListing}` entry (or wherever the existing
`/businesses` entries end). Mirror the surrounding entry's shape exactly
— the seeder uses `['method', 'path', 'description']` tuples:

```php
            // List active business categories (public discovery)
            ['method' => 'GET', 'path' => '/api/v1/businesses/categories', 'description' => "## List active business categories\n\nReturns the active business categories used by the public directory filter chip strip. Honours the `business_directory.public_enabled` kill-switch — when disabled, returns 404 to match the listings endpoints.\n\n**Response item:** `{ id, slug, name_en, name_ne }`.\n\n**Errors:** `404` (module not enabled or public discovery disabled)."],
```

(Match the seeder's actual array shape by looking at the previous entry —
if the seeder uses a different key name like `endpoint` instead of
`path`, adapt accordingly.)

Also update the existing `/api/v1/businesses` description to mention the
new `?category=<slug>` filter. Find the entry's `description` string and
append a bullet line:

```
- `category` — filter by category slug (e.g., `restaurants`)
```

If the description is already a multi-line heredoc, append the bullet in
the existing list of query params.

- [ ] **Step 7: Run the seeder sync command (idempotent)**

```bash
php artisan apis:sync
php artisan db:seed --class=ApiEndpointDescriptionsSeeder
```

Expected: both commands complete without errors. The seeder is idempotent
(per CLAUDE.md "preserves human-edited descriptions via the `<!--
auto-seeded -->` marker"); re-running it is safe.

- [ ] **Step 8: Commit**

```bash
git add app/Http/Controllers/Api/V1/BusinessDirectory/BusinessDirectoryController.php \
        routes/tenant-api.php \
        tests/Feature/Api/V1/BusinessDirectory/BusinessDirectoryApiTest.php \
        database/seeders/ApiEndpointDescriptionsSeeder.php
git commit -m "$(cat <<'EOF'
feat(business-directory): public API endpoint for active categories list

New GET /api/v1/businesses/categories returns active categories sorted
by name_en. Honours the public_enabled kill switch. Tester seeder gets
the new entry plus an updated description on /api/v1/businesses to note
the ?category= filter (mandatory per CLAUDE.md API tester sync rule).

Branch: feature/business-directory-admin-create

Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>
EOF
)"
```

---

## Task 13: Final verification + lint

- [ ] **Step 1: Run the affected test scope**

```bash
php artisan test tests/Feature/Admin/BusinessDirectory/ \
                 tests/Feature/User/BusinessListing/ \
                 tests/Unit/Services/BusinessDirectory/ \
                 tests/Feature/Api/V1/BusinessDirectory/ \
                 tests/Unit/Models/BusinessListingTest.php
```

Expected: green except for the 6 pre-existing failures recorded in the
prior PR (DetailTest implicit-binding + 4 API tests). Those are NOT
introduced by this branch and are documented in PR #48's body.

If a previously-green test fails after this work, fix the cause before
committing.

- [ ] **Step 2: Lint affected files**

```bash
vendor/bin/pint app/Models/BusinessCategory.php \
                app/Livewire/Admin/BusinessDirectory/CategoriesIndex.php \
                app/Livewire/Admin/BusinessDirectory/Create.php \
                app/Livewire/Admin/BusinessDirectory/Settings.php \
                app/Livewire/User/BusinessListing/Form.php \
                app/Http/Controllers/Api/V1/BusinessDirectory/BusinessDirectoryController.php \
                app/Http/Resources/BusinessListingResource.php \
                database/factories/BusinessCategoryFactory.php \
                tests/Feature/Admin/BusinessDirectory/CategoriesIndexTest.php \
                tests/Feature/Admin/BusinessDirectory/CreateTest.php \
                tests/Feature/Admin/BusinessDirectory/SettingsTest.php \
                tests/Feature/User/BusinessListing/FormTest.php \
                tests/Unit/Services/BusinessDirectory/ListingServiceTest.php \
                tests/Feature/Api/V1/BusinessDirectory/BusinessDirectoryApiTest.php
```

Expected: ✓ on every file. If any are flagged, re-run without `--test`
to auto-fix, then commit the formatting pass as a separate commit:

```bash
git add -u
git commit -m "$(cat <<'EOF'
style: pint format pass on categories work

Branch: feature/business-directory-admin-create

Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>
EOF
)"
```

- [ ] **Step 3: Smoke-test the admin UI manually (optional but recommended)**

```bash
composer dev
```

Then in a browser:
1. Sign in as admin with `business_directory.categories.view` +
   `.categories.manage`.
2. Visit `/admin/business-directory` — verify the new "Categories" tab.
3. Click it; create a category called "Restaurants" via the modal.
4. Visit `/admin/business-directory/create`. Confirm the category select
   shows "Restaurants". Pick it, submit. Verify the resulting listing's
   detail page shows the category (if the Detail blade surfaces it —
   that's an optional follow-up).
5. Flip on `category_required` in the Settings tab.
6. Re-visit Create with no category selected → expect validation error.
7. `curl /api/v1/businesses?category=restaurants` → expect items list
   filtered to that category.
8. `curl /api/v1/businesses/categories` → expect items list including
   the new "Restaurants" entry.

- [ ] **Step 4: Push and reference in PR (optional)**

Since this branch already has an open PR (#48), no new PR is needed — the
push updates the existing one:

```bash
git push origin feature/business-directory-admin-create
```

Then add a comment to PR #48 noting the categories work is now included
and lists the new commits.

---

## Self-review

**1. Spec coverage check:**

| Spec section | Task |
|---|---|
| `business_categories` table | T1 |
| Model with `active()` scope + `listings()` relation | T1 |
| `category_id` FK on `business_listings`, ON DELETE SET NULL | T2 |
| `category()` BelongsTo on BusinessListing + fillable | T2 |
| New permissions `categories.view` + `categories.manage` | T3 |
| Tenant setting `category_required` default false | T7 |
| Admin tab on `/admin/business-directory` | T6 (partial + insertion) |
| Admin CategoriesIndex page (table + modal CRUD) | T5 |
| Slug auto-generation via SlugGenerator | T5 (in `save()`) |
| Delete blocked when listings reference the category | T5 (in `delete()`) |
| Toggle active | T5 (in `toggleActive()`) |
| Shared blade partial gains `$categories` prop | T8 |
| Member form passes `$categories` through, persists `category_id` | T9 |
| Admin Create form same | T10 |
| ListingService round-trips `category_id` (no method change) | T10 step 6 (unit tests) + T2 (fillable) |
| `BusinessListingResource` exposes `category` | T11 |
| Public API filter `?category=<slug>` | T11 |
| Public API `GET /businesses/categories` endpoint | T12 |
| ApiEndpointDescriptionsSeeder sync (mandatory) | T12 |
| i18n keys (en + ne) | T4 |
| Tests across admin / member / service / API | T5, T7, T9, T10, T11, T12 |

No gaps. Every spec section maps to at least one task.

**2. Placeholder scan:**
- No "TBD" / "TODO" anywhere.
- One conditional in T12 step 6: "If the seeder uses a different key
  name like `endpoint` instead of `path`, adapt accordingly" — this is
  defensive guidance, not a placeholder. The engineer will read the
  surrounding seeder and copy the shape verbatim. Acceptable.

**3. Type / name consistency:**
- `category_id` (snake_case, int) — same in model `$fillable`, both
  Livewire components, both validators, both fixedAttributes returns,
  resource toArray (via `$this->category`), controller filter, factory.
- `BusinessCategory` (PascalCase model) — same everywhere.
- Permission strings `business_directory.categories.view` and
  `.categories.manage` — same in seeder (T3), CategoriesIndex (T5), tab
  partial (T6), test fixtures (T5, T10).
- Route name `admin.business-directory.categories.index` — same in T6
  route definition and the tab partial's `route(...)` call.
- Setting key `category_required` — same in Settings (T7), Form (T9),
  Create (T10), and API tester description (T12).
- Slug column `slug` (lowercase) — same in migration (T1), factory
  (T1), service `SlugGenerator::generate` call (T5), tests (T5, T11,
  T12).

All consistent. No mismatches.
