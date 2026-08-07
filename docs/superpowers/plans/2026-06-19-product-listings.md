# Product Listings Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Let a verified business publish products as social-post-style cards that are admin-verified before going public, reachable via Call/WhatsApp on web and an additive in-chat "enquiry" via the API.

**Architecture:** A standalone tenant module `product_listings` that depends on `business_directory`. Products are children of `BusinessListing`. The moderation lifecycle, service layer, audit log, seeding, nav, and gating clone the proven Business Directory / Services patterns. The only change to existing tables is one additive nullable column on `chat_messages`; chat behavior is extended, never altered.

**Tech Stack:** Laravel 11/12 (multi-tenant via stancl/tenancy), Livewire 3, Pest/PHPUnit, Tailwind (design tokens), public disk for images, FCM for push.

## Global Constraints

- **Module key:** `product_listings`. Config entry in `config/modules.php`: `requires: ['business_directory']`, `default_sectors: ['*']`, `default_install: false`, `plan_capability: null` (verbatim reason: keeps unbilled tenants from being 403'd — see `project_plan_gate_unbilled`).
- **Tables:** `product_categories`, `product_listings`, `product_images`, `product_listing_audit_logs`; additive column `chat_messages.product_listing_id`.
- **Models:** `ProductCategory`, `ProductListing`, `ProductImage`, `ProductListingAuditLog`. All tenant models live in `app/Models/`.
- **Status constants** (on `ProductListing`): `STATUS_PENDING='pending'`, `STATUS_ACTIVE='active'`, `STATUS_REJECTED='rejected'`, `STATUS_UNLISTED='unlisted'`.
- **Audit actions** (on `ProductListingAuditLog`): `ACTION_SUBMITTED`, `ACTION_APPROVED`, `ACTION_REJECTED`, `ACTION_UNLISTED`, `ACTION_RELISTED`, `ACTION_MEMBER_EDITED`. Model uses `public $timestamps = false;` and writes `created_at` manually (mirrors `BusinessDirectoryAuditLog`).
- **Permissions:** `product_listings.view`, `product_listings.moderate`, `product_listings.categories.manage`, `product_listings.settings.manage`. Group string `product_listings`.
- **Settings keys:** `product_listings.auto_approve` (bool, default `false`), `product_listings.public_enabled` (bool, default `true`). Read via `Settings::get()`; write via `AppSetting::query()->updateOrCreate([...],['value_bool'=>...])` + `Settings::flushCache()` (see `reference_settings_api` — there is no `Settings::set()`).
- **Image storage:** public disk, layout `product-listings/{product_id}/<name>.<ext>` via `ProductImageStore` (mirrors `ListingImageStore`). Gallery cap **6**; exactly one `is_primary`.
- **Events:** `ProductListingSubmitted`, `ProductListingApproved`, `ProductListingRejected` (plain `Dispatchable, SerializesModels`). No `EventServiceProvider` exists — listeners in `app/Listeners/` are auto-discovered by a single `handle(EventType $event)` method.
- **Service:** `App\Services\ProductListings\ProductListingService` — `final`, **no constructor**, uses `app()`/static helpers (mirrors `ListingService`).
- **Money:** single tenant currency; `price` is `decimal(12,2)` nullable, no per-product currency column.
- **WhatsApp/Call:** both derived from `BusinessListing.phone_primary`; WhatsApp via `wa.me/`, hidden if the number can't be normalized.
- **Tenant admin design tokens:** `text-text`/`text-text-muted`/`border-border`/`bg-brand-primary`, sharp edges, no `dark:` (see `feedback_tenant_admin_design_tokens`).
- **Public pages have NO Alpine.js** — any interactivity uses vanilla JS via `@push('scripts')`; verify in a real browser (see `reference_public_pages_no_alpine`).
- **Do NOT touch** the two pre-existing untracked files in the parent checkout (`app/Console/Commands/ImportWholesalePharmaciesCommand.php`, `docs/ncda-docs/`). They are not part of this feature.
- **Worktree test caveat:** running `php artisan test` from `.worktrees/` can autoload via the shared `vendor` and test `main`'s code. Before running tests, ensure this worktree has its own working autoloader (own `vendor` + `composer dump-autoload`, or run on a checkout of this branch) — see `reference_worktree_tests_run_against_main` and `feedback_parallel_worktree_testing`. Every test command below assumes a correct autoloader.
- **Branch discipline:** every commit chains `[ "$(git branch --show-current)" = "feature/product-listings" ] || { echo ABORT; exit 1; }` and stages **explicit paths only** (never `git add -A`/`.`).
- **API tester sync:** any `/api/v1/*` route added must also update `ApiEndpointDescriptionsSeeder` in the same commit (see `feedback_api_tester_sync`).

---

## File Structure

**New — migrations** (`database/migrations/tenant/`, timestamps ordered so FKs resolve):
- `2026_06_19_100100_create_product_categories_table.php`
- `2026_06_19_100200_create_product_listings_table.php`
- `2026_06_19_100300_create_product_images_table.php`
- `2026_06_19_100400_create_product_listing_audit_logs_table.php`
- `2026_06_19_100500_add_product_listing_id_to_chat_messages_table.php` (additive)

**New — models:** `app/Models/ProductCategory.php`, `ProductListing.php`, `ProductImage.php`, `ProductListingAuditLog.php`
**New — factories:** `database/factories/ProductCategoryFactory.php`, `ProductListingFactory.php`, `ProductImageFactory.php`
**New — services/support:** `app/Services/ProductListings/ProductListingService.php`, `ProductImageStore.php`, `ProductListingSettings.php`; `app/Support/Phone/WhatsAppLink.php`
**New — events:** `app/Events/ProductListingSubmitted.php`, `ProductListingApproved.php`, `ProductListingRejected.php`
**New — policy:** `app/Policies/ProductListingPolicy.php` (registered in `AppServiceProvider::boot()`)
**New — listeners:** `app/Listeners/SeedProductListingsPermissionsOnInstall.php`, `SeedProductListingsDefaultsOnInstall.php`
**New — seeder:** `database/seeders/ProductListingsPermissionsSeeder.php`; default-data seeder `app/Services/ProductListings/ProductListingSeeder.php`
**New — Livewire admin:** `app/Livewire/Admin/ProductListings/Index.php`, `Detail.php`, `CategoriesPage.php`, `Settings.php` (+ blades under `resources/views/livewire/admin/product-listings/`)
**New — Livewire owner:** `app/Livewire/User/ProductListings/Index.php` (+ blade `resources/views/livewire/user/product-listings/index.blade.php`)
**New — Livewire public:** `app/Livewire/Public/ProductListings/Index.php` (+ blade); `app/Http/Controllers/Web/PublicProductShowController.php` (+ blade `resources/views/public/product-listings/show.blade.php`)
**New — API:** `app/Http/Controllers/Api/V1/ProductListings/ProductController.php`, `MyProductController.php`, `ProductEnquiryController.php`; resources `app/Http/Resources/ProductListingResource.php`, `ProductCategoryResource.php`; requests `app/Http/Requests/Api/V1/ProductListings/StoreProductRequest.php`, `UpdateProductRequest.php`
**Modify:** `config/modules.php` (add entry); `app/Support/Navigation/AdminNavBuilder.php` (nav group); `routes/tenant-web.php` + `routes/tenant-api.php` (route blocks); `app/Models/ChatMessage.php` (fillable + relation); `app/Services/Chat/ChatService.php` (`sendMessage` additive key); `app/Services/Chat/ChatPushNotifier.php` (`buildDataPayload` enrichment); `app/Http/Controllers/Api/V1/Chat/ChatMessageController.php` (message serialization additive field); `database/seeders/ModuleSectorSeeder.php` (availability); `scripts/deploy.sh` (per-tenant permissions re-seed); `app/Providers/AppServiceProvider.php` (policy registration); `database/seeders/ApiEndpointDescriptionsSeeder.php` (new endpoints).

---

## Task 1: `product_categories` table + model + factory

**Files:**
- Create: `database/migrations/tenant/2026_06_19_100100_create_product_categories_table.php`
- Create: `app/Models/ProductCategory.php`
- Create: `database/factories/ProductCategoryFactory.php`
- Test: `tests/Unit/Models/ProductCategoryTest.php`

**Interfaces:**
- Produces: `ProductCategory` model with `$fillable = ['name_en','name_ne','sort_order','is_active']`, `casts(): ['is_active'=>'boolean','sort_order'=>'integer']`, `products(): HasMany`, `scopeActive(Builder): Builder`.

- [ ] **Step 1: Write the failing test**

```php
<?php
// tests/Unit/Models/ProductCategoryTest.php
namespace Tests\Unit\Models;

use App\Models\ProductCategory;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

class ProductCategoryTest extends TestCase
{
    use RefreshDatabase;
    use CreatesTenant;

    public function test_active_scope_filters_inactive(): void
    {
        ProductCategory::create(['name_en' => 'Active', 'sort_order' => 10, 'is_active' => true]);
        ProductCategory::create(['name_en' => 'Hidden', 'sort_order' => 20, 'is_active' => false]);

        $this->assertSame(1, ProductCategory::query()->active()->count());
        $this->assertTrue((bool) ProductCategory::query()->active()->first()->is_active);
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --filter=ProductCategoryTest`
Expected: FAIL — `Class "App\Models\ProductCategory" not found` (and missing table).

- [ ] **Step 3: Write the migration**

```php
<?php
// database/migrations/tenant/2026_06_19_100100_create_product_categories_table.php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('product_categories', function (Blueprint $table): void {
            $table->id();
            $table->string('name_en', 160);
            $table->string('name_ne', 160)->nullable();
            $table->integer('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['is_active', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_categories');
    }
};
```

- [ ] **Step 4: Write the model**

```php
<?php
// app/Models/ProductCategory.php
namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProductCategory extends Model
{
    /** @use HasFactory<\Database\Factories\ProductCategoryFactory> */
    use HasFactory;

    protected $fillable = ['name_en', 'name_ne', 'sort_order', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'sort_order' => 'integer'];
    }

    public function products(): HasMany
    {
        return $this->hasMany(ProductListing::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
```

- [ ] **Step 5: Write the factory**

```php
<?php
// database/factories/ProductCategoryFactory.php
namespace Database\Factories;

use App\Models\ProductCategory;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ProductCategory> */
class ProductCategoryFactory extends Factory
{
    protected $model = ProductCategory::class;

    public function definition(): array
    {
        return [
            'name_en' => $this->faker->unique()->words(2, true),
            'name_ne' => null,
            'sort_order' => 10,
            'is_active' => true,
        ];
    }
}
```

- [ ] **Step 6: Run test to verify it passes**

Run: `php artisan test --filter=ProductCategoryTest`
Expected: PASS.

- [ ] **Step 7: Commit**

```bash
[ "$(git branch --show-current)" = "feature/product-listings" ] || { echo ABORT; exit 1; }
git add database/migrations/tenant/2026_06_19_100100_create_product_categories_table.php app/Models/ProductCategory.php database/factories/ProductCategoryFactory.php tests/Unit/Models/ProductCategoryTest.php
git commit -m "feat(product-listings): product_categories table + model"
```

---

## Task 2: `product_listings` table + model + factory

**Files:**
- Create: `database/migrations/tenant/2026_06_19_100200_create_product_listings_table.php`
- Create: `app/Models/ProductListing.php`
- Create: `database/factories/ProductListingFactory.php`
- Test: `tests/Unit/Models/ProductListingTest.php`

**Interfaces:**
- Consumes: `ProductCategory` (Task 1), existing `BusinessListing`, `AdminUser`.
- Produces: `ProductListing` with status constants, relations `businessListing()`, `category()`, `images(): HasMany`, `primaryImage()`, `approvedBy()/rejectedBy()/unlistedBy()`, `auditLogs()`; helpers `isPending()/isActive()/isRejected()/isUnlisted()`; scopes `scopePending/scopeActive/scopeForBusiness/scopeSearch`. Factory states `pending()`, `active()`.

- [ ] **Step 1: Write the failing test**

```php
<?php
// tests/Unit/Models/ProductListingTest.php
namespace Tests\Unit\Models;

use App\Models\BusinessListing;
use App\Models\ProductListing;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

class ProductListingTest extends TestCase
{
    use RefreshDatabase;
    use CreatesTenant;

    public function test_status_helpers_and_active_scope(): void
    {
        $business = BusinessListing::factory()->create();

        $pending = ProductListing::factory()->for($business)->pending()->create();
        $active = ProductListing::factory()->for($business)->active()->create();

        $this->assertTrue($pending->isPending());
        $this->assertTrue($active->isActive());
        $this->assertSame(1, ProductListing::query()->active()->count());
        $this->assertSame($business->id, $active->businessListing->id);
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --filter=ProductListingTest`
Expected: FAIL — model/table missing.

- [ ] **Step 3: Write the migration**

```php
<?php
// database/migrations/tenant/2026_06_19_100200_create_product_listings_table.php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('product_listings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_listing_id')->constrained('business_listings')->cascadeOnDelete();
            $table->foreignId('product_category_id')->nullable()->constrained('product_categories')->nullOnDelete();
            $table->string('name', 160);
            $table->text('description')->nullable();
            $table->decimal('price', 12, 2)->nullable();
            $table->boolean('is_negotiable')->default(false);
            $table->boolean('is_available')->default(true);
            $table->enum('status', ['pending', 'active', 'rejected', 'unlisted'])->default('pending');
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->timestamp('rejected_at')->nullable();
            $table->foreignId('rejected_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->text('reject_reason')->nullable();
            $table->timestamp('unlisted_at')->nullable();
            $table->foreignId('unlisted_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->text('unlist_reason')->nullable();
            $table->integer('sort_order')->default(0);
            $table->softDeletes();
            $table->timestamps();
            $table->index(['business_listing_id', 'status']);
            $table->index(['status', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_listings');
    }
};
```

- [ ] **Step 4: Write the model**

```php
<?php
// app/Models/ProductListing.php
namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class ProductListing extends Model
{
    /** @use HasFactory<\Database\Factories\ProductListingFactory> */
    use HasFactory;
    use SoftDeletes;

    public const STATUS_PENDING = 'pending';
    public const STATUS_ACTIVE = 'active';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_UNLISTED = 'unlisted';

    /** @var list<string> */
    public const ALL_STATUSES = [self::STATUS_PENDING, self::STATUS_ACTIVE, self::STATUS_REJECTED, self::STATUS_UNLISTED];

    protected $fillable = [
        'business_listing_id', 'product_category_id', 'name', 'description', 'price',
        'is_negotiable', 'is_available', 'status', 'submitted_at', 'approved_at', 'approved_by',
        'rejected_at', 'rejected_by', 'reject_reason', 'unlisted_at', 'unlisted_by', 'unlist_reason', 'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'is_negotiable' => 'boolean',
            'is_available' => 'boolean',
            'sort_order' => 'integer',
            'submitted_at' => 'datetime',
            'approved_at' => 'datetime',
            'rejected_at' => 'datetime',
            'unlisted_at' => 'datetime',
        ];
    }

    public function businessListing(): BelongsTo
    {
        return $this->belongsTo(BusinessListing::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class, 'product_category_id');
    }

    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class)->orderBy('sort_order')->orderBy('id');
    }

    public function primaryImage(): HasOne
    {
        return $this->hasOne(ProductImage::class)->where('is_primary', true);
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'approved_by');
    }

    public function rejectedBy(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'rejected_by');
    }

    public function unlistedBy(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'unlisted_by');
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(ProductListingAuditLog::class);
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function isRejected(): bool
    {
        return $this->status === self::STATUS_REJECTED;
    }

    public function isUnlisted(): bool
    {
        return $this->status === self::STATUS_UNLISTED;
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PENDING);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    public function scopeForBusiness(Builder $query, int $businessListingId): Builder
    {
        return $query->where('business_listing_id', $businessListingId);
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);
        if ($term === '') {
            return $query;
        }

        return $query->where('name', 'like', "%{$term}%");
    }
}
```

- [ ] **Step 5: Write the factory**

```php
<?php
// database/factories/ProductListingFactory.php
namespace Database\Factories;

use App\Models\BusinessListing;
use App\Models\ProductListing;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ProductListing> */
class ProductListingFactory extends Factory
{
    protected $model = ProductListing::class;

    public function definition(): array
    {
        return [
            'business_listing_id' => BusinessListing::factory(),
            'product_category_id' => null,
            'name' => $this->faker->words(3, true),
            'description' => $this->faker->sentence(),
            'price' => $this->faker->randomFloat(2, 50, 5000),
            'is_negotiable' => false,
            'is_available' => true,
            'status' => ProductListing::STATUS_PENDING,
            'submitted_at' => now(),
            'sort_order' => 0,
        ];
    }

    public function pending(): static
    {
        return $this->state(fn () => ['status' => ProductListing::STATUS_PENDING]);
    }

    public function active(): static
    {
        return $this->state(fn () => ['status' => ProductListing::STATUS_ACTIVE, 'approved_at' => now()]);
    }
}
```

- [ ] **Step 6: Run test to verify it passes**

Run: `php artisan test --filter=ProductListingTest`
Expected: PASS.

- [ ] **Step 7: Commit**

```bash
[ "$(git branch --show-current)" = "feature/product-listings" ] || { echo ABORT; exit 1; }
git add database/migrations/tenant/2026_06_19_100200_create_product_listings_table.php app/Models/ProductListing.php database/factories/ProductListingFactory.php tests/Unit/Models/ProductListingTest.php
git commit -m "feat(product-listings): product_listings table + model"
```

---

## Task 3: `product_images` table + model + factory

**Files:**
- Create: `database/migrations/tenant/2026_06_19_100300_create_product_images_table.php`
- Create: `app/Models/ProductImage.php`
- Create: `database/factories/ProductImageFactory.php`
- Test: `tests/Unit/Models/ProductImageTest.php`

**Interfaces:**
- Produces: `ProductImage` with `$fillable = ['product_listing_id','image_path','is_primary','sort_order']`, `casts: ['is_primary'=>'boolean','sort_order'=>'integer']`, `product(): BelongsTo`, accessor `urlAttribute` → `Storage::disk('public')->url($image_path)`.

- [ ] **Step 1: Write the failing test**

```php
<?php
// tests/Unit/Models/ProductImageTest.php
namespace Tests\Unit\Models;

use App\Models\ProductImage;
use App\Models\ProductListing;
use App\Models\BusinessListing;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

class ProductImageTest extends TestCase
{
    use RefreshDatabase;
    use CreatesTenant;

    public function test_primary_image_relation_returns_only_primary(): void
    {
        $product = ProductListing::factory()->for(BusinessListing::factory())->create();
        ProductImage::create(['product_listing_id' => $product->id, 'image_path' => 'product-listings/1/a.jpg', 'is_primary' => false, 'sort_order' => 1]);
        ProductImage::create(['product_listing_id' => $product->id, 'image_path' => 'product-listings/1/b.jpg', 'is_primary' => true, 'sort_order' => 0]);

        $this->assertSame('product-listings/1/b.jpg', $product->primaryImage->image_path);
        $this->assertStringContainsString('product-listings/1/b.jpg', $product->primaryImage->url);
    }
}
```

- [ ] **Step 2: Run** `php artisan test --filter=ProductImageTest` — Expected: FAIL.

- [ ] **Step 3: Write the migration**

```php
<?php
// database/migrations/tenant/2026_06_19_100300_create_product_images_table.php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('product_images', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_listing_id')->constrained('product_listings')->cascadeOnDelete();
            $table->string('image_path', 255);
            $table->boolean('is_primary')->default(false);
            $table->integer('sort_order')->default(0);
            $table->timestamps();
            $table->index(['product_listing_id', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_images');
    }
};
```

- [ ] **Step 4: Write the model**

```php
<?php
// app/Models/ProductImage.php
namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class ProductImage extends Model
{
    /** @use HasFactory<\Database\Factories\ProductImageFactory> */
    use HasFactory;

    protected $fillable = ['product_listing_id', 'image_path', 'is_primary', 'sort_order'];

    protected function casts(): array
    {
        return ['is_primary' => 'boolean', 'sort_order' => 'integer'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(ProductListing::class, 'product_listing_id');
    }

    protected function url(): Attribute
    {
        return Attribute::get(fn (): ?string => $this->image_path ? Storage::disk('public')->url($this->image_path) : null);
    }
}
```

- [ ] **Step 5: Write the factory**

```php
<?php
// database/factories/ProductImageFactory.php
namespace Database\Factories;

use App\Models\ProductImage;
use App\Models\ProductListing;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ProductImage> */
class ProductImageFactory extends Factory
{
    protected $model = ProductImage::class;

    public function definition(): array
    {
        return [
            'product_listing_id' => ProductListing::factory(),
            'image_path' => 'product-listings/0/'.$this->faker->uuid().'.jpg',
            'is_primary' => false,
            'sort_order' => 0,
        ];
    }
}
```

- [ ] **Step 6: Run** `php artisan test --filter=ProductImageTest` — Expected: PASS.

- [ ] **Step 7: Commit**

```bash
[ "$(git branch --show-current)" = "feature/product-listings" ] || { echo ABORT; exit 1; }
git add database/migrations/tenant/2026_06_19_100300_create_product_images_table.php app/Models/ProductImage.php database/factories/ProductImageFactory.php tests/Unit/Models/ProductImageTest.php
git commit -m "feat(product-listings): product_images table + model"
```

---

## Task 4: `product_listing_audit_logs` table + model

**Files:**
- Create: `database/migrations/tenant/2026_06_19_100400_create_product_listing_audit_logs_table.php`
- Create: `app/Models/ProductListingAuditLog.php`
- Test: `tests/Unit/Models/ProductListingAuditLogTest.php`

**Interfaces:**
- Produces: `ProductListingAuditLog` with `ACTION_*` constants, `public $timestamps=false`, `$fillable=['product_listing_id','actor_admin_id','actor_user_id','action','meta_json','created_at']`, `casts: ['meta_json'=>'array','created_at'=>'datetime']`, relations `product()/actor()/actorUser()`.

- [ ] **Step 1: Write the failing test**

```php
<?php
// tests/Unit/Models/ProductListingAuditLogTest.php
namespace Tests\Unit\Models;

use App\Models\BusinessListing;
use App\Models\ProductListing;
use App\Models\ProductListingAuditLog;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

class ProductListingAuditLogTest extends TestCase
{
    use RefreshDatabase;
    use CreatesTenant;

    public function test_audit_row_persists_with_manual_created_at_and_json_meta(): void
    {
        $product = ProductListing::factory()->for(BusinessListing::factory())->create();
        $log = ProductListingAuditLog::create([
            'product_listing_id' => $product->id,
            'action' => ProductListingAuditLog::ACTION_REJECTED,
            'meta_json' => ['reason' => 'blurry photo'],
            'created_at' => now(),
        ]);

        $this->assertSame('blurry photo', $log->fresh()->meta_json['reason']);
        $this->assertFalse($log->timestamps);
    }
}
```

- [ ] **Step 2: Run** `php artisan test --filter=ProductListingAuditLogTest` — Expected: FAIL.

- [ ] **Step 3: Write the migration**

```php
<?php
// database/migrations/tenant/2026_06_19_100400_create_product_listing_audit_logs_table.php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('product_listing_audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_listing_id')->constrained('product_listings')->cascadeOnDelete();
            $table->foreignId('actor_admin_id')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 40);
            $table->json('meta_json')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['product_listing_id', 'action']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_listing_audit_logs');
    }
};
```

- [ ] **Step 4: Write the model**

```php
<?php
// app/Models/ProductListingAuditLog.php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductListingAuditLog extends Model
{
    public const ACTION_SUBMITTED = 'submitted';
    public const ACTION_APPROVED = 'approved';
    public const ACTION_REJECTED = 'rejected';
    public const ACTION_UNLISTED = 'unlisted';
    public const ACTION_RELISTED = 'relisted';
    public const ACTION_MEMBER_EDITED = 'member_edited';

    public $timestamps = false;

    protected $fillable = ['product_listing_id', 'actor_admin_id', 'actor_user_id', 'action', 'meta_json', 'created_at'];

    protected function casts(): array
    {
        return ['meta_json' => 'array', 'created_at' => 'datetime'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(ProductListing::class, 'product_listing_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'actor_admin_id');
    }

    public function actorUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }
}
```

- [ ] **Step 5: Run** `php artisan test --filter=ProductListingAuditLogTest` — Expected: PASS.

- [ ] **Step 6: Commit**

```bash
[ "$(git branch --show-current)" = "feature/product-listings" ] || { echo ABORT; exit 1; }
git add database/migrations/tenant/2026_06_19_100400_create_product_listing_audit_logs_table.php app/Models/ProductListingAuditLog.php tests/Unit/Models/ProductListingAuditLogTest.php
git commit -m "feat(product-listings): audit log table + model"
```

---

## Task 5: `ProductImageStore` + `ProductListingSettings`

**Files:**
- Create: `app/Services/ProductListings/ProductImageStore.php`
- Create: `app/Services/ProductListings/ProductListingSettings.php`
- Test: `tests/Unit/Services/ProductListings/ProductImageStoreTest.php`

**Interfaces:**
- Produces: `ProductImageStore::store(ProductListing, UploadedFile, int $index): string` (returns stored path), `ProductImageStore::deleteAll(ProductListing): void`.
- Produces: `ProductListingSettings::isAutoApprove(): bool`, `ProductListingSettings::isPublicEnabled(): bool`, `ProductListingSettings::setAutoApprove(bool): void`, `ProductListingSettings::setPublicEnabled(bool): void`.

- [ ] **Step 1: Write the failing test**

```php
<?php
// tests/Unit/Services/ProductListings/ProductImageStoreTest.php
namespace Tests\Unit\Services\ProductListings;

use App\Models\BusinessListing;
use App\Models\ProductListing;
use App\Services\ProductListings\ProductImageStore;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

class ProductImageStoreTest extends TestCase
{
    use RefreshDatabase;
    use CreatesTenant;

    public function test_store_places_file_under_product_directory(): void
    {
        Storage::fake('public');
        $product = ProductListing::factory()->for(BusinessListing::factory())->create();

        $path = ProductImageStore::store($product, UploadedFile::fake()->image('p.jpg'), 0);

        $this->assertSame("product-listings/{$product->id}/image-0.jpg", $path);
        Storage::disk('public')->assertExists($path);
    }
}
```

- [ ] **Step 2: Run** `php artisan test --filter=ProductImageStoreTest` — Expected: FAIL.

- [ ] **Step 3: Write `ProductImageStore` (mirrors `ListingImageStore`)**

```php
<?php
// app/Services/ProductListings/ProductImageStore.php
namespace App\Services\ProductListings;

use App\Models\ProductListing;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

final class ProductImageStore
{
    private const DISK = 'public';

    public static function store(ProductListing $product, UploadedFile $file, int $index): string
    {
        $extension = strtolower($file->getClientOriginalExtension() ?: 'jpg');

        return $file->storeAs(self::dirFor($product), "image-{$index}.{$extension}", self::DISK);
    }

    public static function deleteAll(ProductListing $product): void
    {
        Storage::disk(self::DISK)->deleteDirectory(self::dirFor($product));
    }

    private static function dirFor(ProductListing $product): string
    {
        return "product-listings/{$product->id}";
    }
}
```

- [ ] **Step 4: Write `ProductListingSettings`** (per `reference_settings_api` — no `Settings::set()`)

```php
<?php
// app/Services/ProductListings/ProductListingSettings.php
namespace App\Services\ProductListings;

use App\Models\AppSetting;
use App\Support\Settings\Settings;

final class ProductListingSettings
{
    public const KEY_AUTO_APPROVE = 'product_listings.auto_approve';
    public const KEY_PUBLIC_ENABLED = 'product_listings.public_enabled';

    public static function isAutoApprove(): bool
    {
        return (bool) Settings::get(self::KEY_AUTO_APPROVE, false);
    }

    public static function isPublicEnabled(): bool
    {
        return (bool) Settings::get(self::KEY_PUBLIC_ENABLED, true);
    }

    public static function setAutoApprove(bool $value): void
    {
        self::writeBool(self::KEY_AUTO_APPROVE, $value);
    }

    public static function setPublicEnabled(bool $value): void
    {
        self::writeBool(self::KEY_PUBLIC_ENABLED, $value);
    }

    private static function writeBool(string $key, bool $value): void
    {
        AppSetting::query()->updateOrCreate(['key' => $key], ['value_bool' => $value]);
        Settings::flushCache();
    }
}
```

> **Verify before relying on it:** confirm the real `Settings` facade FQCN and the `app_settings` boolean column name (`value_bool` vs `value_string`) by reading `app/Support/Settings/Settings.php` and `app/Models/AppSetting.php`. Adjust the `use` import and the write column to match (the rest of the design is unaffected).

- [ ] **Step 5: Run** `php artisan test --filter=ProductImageStoreTest` — Expected: PASS.

- [ ] **Step 6: Commit**

```bash
[ "$(git branch --show-current)" = "feature/product-listings" ] || { echo ABORT; exit 1; }
git add app/Services/ProductListings/ProductImageStore.php app/Services/ProductListings/ProductListingSettings.php tests/Unit/Services/ProductListings/ProductImageStoreTest.php
git commit -m "feat(product-listings): image store + settings helper"
```

---

## Task 6: Events + `ProductListingService` (submit/approve/reject/unlist/relist)

**Files:**
- Create: `app/Events/ProductListingSubmitted.php`, `app/Events/ProductListingApproved.php`, `app/Events/ProductListingRejected.php`
- Create: `app/Services/ProductListings/ProductListingService.php`
- Test: `tests/Unit/Services/ProductListings/ProductListingServiceTest.php`

**Interfaces:**
- Produces (all return fresh `ProductListing`):
  - `submit(BusinessListing $business, array $attributes, array $images = []): ProductListing` — creates `pending` (or `active` if `ProductListingSettings::isAutoApprove()`), stores images, writes `ACTION_SUBMITTED` (+`ACTION_APPROVED` meta `['auto'=>true]` if auto), dispatches `ProductListingSubmitted` (or `ProductListingApproved` if auto).
  - `updateByOwner(ProductListing $product, array $attributes, array $images = []): ProductListing` — updates fields; if currently `active`, stays active + `ACTION_MEMBER_EDITED`; otherwise re-enters `pending` (clears rejection fields) + `ACTION_SUBMITTED`, honoring auto-approve.
  - `approve(ProductListing, AdminUser): ProductListing`, `reject(ProductListing, AdminUser, string $reason): ProductListing`, `unlist(ProductListing, AdminUser, ?string $reason = null): ProductListing`, `relist(ProductListing, AdminUser): ProductListing`.
- `$attributes` keys: `product_category_id` (nullable int), `name` (string), `description` (nullable string), `price` (nullable float), `is_negotiable` (bool), `is_available` (bool). `$images` is `UploadedFile[]` (max 6); first becomes `is_primary`.

- [ ] **Step 1: Write the events**

```php
<?php
// app/Events/ProductListingSubmitted.php
namespace App\Events;

use App\Models\ProductListing;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class ProductListingSubmitted
{
    use Dispatchable, SerializesModels;

    public function __construct(public ProductListing $product) {}
}
```

```php
<?php
// app/Events/ProductListingApproved.php
namespace App\Events;

use App\Models\ProductListing;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class ProductListingApproved
{
    use Dispatchable, SerializesModels;

    public function __construct(public ProductListing $product) {}
}
```

```php
<?php
// app/Events/ProductListingRejected.php
namespace App\Events;

use App\Models\ProductListing;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class ProductListingRejected
{
    use Dispatchable, SerializesModels;

    public function __construct(public ProductListing $product, public string $reason) {}
}
```

- [ ] **Step 2: Write the failing service test**

```php
<?php
// tests/Unit/Services/ProductListings/ProductListingServiceTest.php
namespace Tests\Unit\Services\ProductListings;

use App\Events\ProductListingApproved;
use App\Events\ProductListingRejected;
use App\Models\AdminUser;
use App\Models\BusinessListing;
use App\Models\ProductListing;
use App\Models\ProductListingAuditLog;
use App\Services\ProductListings\ProductListingService;
use App\Services\ProductListings\ProductListingSettings;
use Illuminate\Support\Facades\Event;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

class ProductListingServiceTest extends TestCase
{
    use RefreshDatabase;
    use CreatesTenant;

    public function test_submit_creates_pending_and_logs_and_dispatches(): void
    {
        Event::fake([ProductListingApproved::class]);
        $business = BusinessListing::factory()->create();

        $product = app(ProductListingService::class)->submit($business, [
            'name' => 'Test Widget', 'price' => 199.0, 'is_negotiable' => false, 'is_available' => true,
        ]);

        $this->assertSame(ProductListing::STATUS_PENDING, $product->status);
        $this->assertDatabaseHas('product_listing_audit_logs', [
            'product_listing_id' => $product->id, 'action' => ProductListingAuditLog::ACTION_SUBMITTED,
        ]);
        Event::assertNotDispatched(ProductListingApproved::class);
    }

    public function test_submit_auto_approves_when_setting_on(): void
    {
        ProductListingSettings::setAutoApprove(true);
        $business = BusinessListing::factory()->create();

        $product = app(ProductListingService::class)->submit($business, [
            'name' => 'Auto Widget', 'is_negotiable' => false, 'is_available' => true,
        ]);

        $this->assertSame(ProductListing::STATUS_ACTIVE, $product->status);
        $this->assertDatabaseHas('product_listing_audit_logs', [
            'product_listing_id' => $product->id, 'action' => ProductListingAuditLog::ACTION_APPROVED,
        ]);
    }

    public function test_approve_then_reject_transitions_and_logs(): void
    {
        Event::fake([ProductListingRejected::class]);
        $admin = AdminUser::factory()->create();
        $product = ProductListing::factory()->for(BusinessListing::factory())->pending()->create();

        $svc = app(ProductListingService::class);
        $approved = $svc->approve($product, $admin);
        $this->assertSame(ProductListing::STATUS_ACTIVE, $approved->status);
        $this->assertSame($admin->id, $approved->approved_by);

        $rejected = $svc->reject($product->fresh(), $admin, 'blurry photo');
        $this->assertSame(ProductListing::STATUS_REJECTED, $rejected->status);
        $this->assertSame('blurry photo', $rejected->reject_reason);
        Event::assertDispatched(ProductListingRejected::class);
    }
}
```

- [ ] **Step 3: Run** `php artisan test --filter=ProductListingServiceTest` — Expected: FAIL (service missing).

- [ ] **Step 4: Write the service** (mirrors `ListingService`; `final`, no constructor)

```php
<?php
// app/Services/ProductListings/ProductListingService.php
namespace App\Services\ProductListings;

use App\Events\ProductListingApproved;
use App\Events\ProductListingRejected;
use App\Events\ProductListingSubmitted;
use App\Models\AdminUser;
use App\Models\BusinessListing;
use App\Models\ProductImage;
use App\Models\ProductListing;
use App\Models\ProductListingAuditLog;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

final class ProductListingService
{
    /** @param array<int,UploadedFile> $images */
    public function submit(BusinessListing $business, array $attributes, array $images = []): ProductListing
    {
        return DB::transaction(function () use ($business, $attributes, $images): ProductListing {
            $autoApprove = ProductListingSettings::isAutoApprove();

            $product = ProductListing::create([
                'business_listing_id' => $business->id,
                'product_category_id' => $attributes['product_category_id'] ?? null,
                'name' => $attributes['name'],
                'description' => $attributes['description'] ?? null,
                'price' => $attributes['price'] ?? null,
                'is_negotiable' => (bool) ($attributes['is_negotiable'] ?? false),
                'is_available' => (bool) ($attributes['is_available'] ?? true),
                'status' => $autoApprove ? ProductListing::STATUS_ACTIVE : ProductListing::STATUS_PENDING,
                'submitted_at' => now(),
                'approved_at' => $autoApprove ? now() : null,
            ]);

            $this->syncImages($product, $images);

            ProductListingAuditLog::create([
                'product_listing_id' => $product->id,
                'actor_user_id' => $business->user_id,
                'action' => ProductListingAuditLog::ACTION_SUBMITTED,
                'created_at' => now(),
            ]);

            if ($autoApprove) {
                ProductListingAuditLog::create([
                    'product_listing_id' => $product->id,
                    'action' => ProductListingAuditLog::ACTION_APPROVED,
                    'meta_json' => ['auto' => true],
                    'created_at' => now(),
                ]);
            }

            $fresh = $product->fresh(['images']);
            $autoApprove ? ProductListingApproved::dispatch($fresh) : ProductListingSubmitted::dispatch($fresh);

            return $fresh;
        });
    }

    /** @param array<int,UploadedFile> $images */
    public function updateByOwner(ProductListing $product, array $attributes, array $images = []): ProductListing
    {
        return DB::transaction(function () use ($product, $attributes, $images): ProductListing {
            $wasActive = $product->isActive();
            $autoApprove = ProductListingSettings::isAutoApprove();

            $product->update([
                'product_category_id' => $attributes['product_category_id'] ?? null,
                'name' => $attributes['name'],
                'description' => $attributes['description'] ?? null,
                'price' => $attributes['price'] ?? null,
                'is_negotiable' => (bool) ($attributes['is_negotiable'] ?? false),
                'is_available' => (bool) ($attributes['is_available'] ?? true),
            ]);

            if ($images !== []) {
                $this->syncImages($product, $images);
            }

            if ($wasActive) {
                // Active products: edits stay live and are audit-logged.
                ProductListingAuditLog::create([
                    'product_listing_id' => $product->id,
                    'actor_user_id' => $product->businessListing->user_id,
                    'action' => ProductListingAuditLog::ACTION_MEMBER_EDITED,
                    'created_at' => now(),
                ]);
            } else {
                // Pending/rejected edits re-enter the queue (or auto-publish).
                $product->update([
                    'status' => $autoApprove ? ProductListing::STATUS_ACTIVE : ProductListing::STATUS_PENDING,
                    'submitted_at' => now(),
                    'approved_at' => $autoApprove ? now() : null,
                    'rejected_at' => null, 'rejected_by' => null, 'reject_reason' => null,
                ]);
                ProductListingAuditLog::create([
                    'product_listing_id' => $product->id,
                    'actor_user_id' => $product->businessListing->user_id,
                    'action' => ProductListingAuditLog::ACTION_SUBMITTED,
                    'created_at' => now(),
                ]);
            }

            return $product->fresh(['images']);
        });
    }

    public function approve(ProductListing $product, AdminUser $admin): ProductListing
    {
        return DB::transaction(function () use ($product, $admin): ProductListing {
            $product->update([
                'status' => ProductListing::STATUS_ACTIVE,
                'approved_at' => now(), 'approved_by' => $admin->id,
                'rejected_at' => null, 'rejected_by' => null, 'reject_reason' => null,
            ]);

            ProductListingAuditLog::create([
                'product_listing_id' => $product->id,
                'actor_admin_id' => $admin->id,
                'action' => ProductListingAuditLog::ACTION_APPROVED,
                'created_at' => now(),
            ]);

            $fresh = $product->fresh();
            ProductListingApproved::dispatch($fresh);

            return $fresh;
        });
    }

    public function reject(ProductListing $product, AdminUser $admin, string $reason): ProductListing
    {
        return DB::transaction(function () use ($product, $admin, $reason): ProductListing {
            $product->update([
                'status' => ProductListing::STATUS_REJECTED,
                'rejected_at' => now(), 'rejected_by' => $admin->id, 'reject_reason' => $reason,
                'approved_at' => null, 'approved_by' => null,
            ]);

            ProductListingAuditLog::create([
                'product_listing_id' => $product->id,
                'actor_admin_id' => $admin->id,
                'action' => ProductListingAuditLog::ACTION_REJECTED,
                'meta_json' => ['reason' => $reason],
                'created_at' => now(),
            ]);

            $fresh = $product->fresh();
            ProductListingRejected::dispatch($fresh, $reason);

            return $fresh;
        });
    }

    public function unlist(ProductListing $product, AdminUser $admin, ?string $reason = null): ProductListing
    {
        return DB::transaction(function () use ($product, $admin, $reason): ProductListing {
            $product->update([
                'status' => ProductListing::STATUS_UNLISTED,
                'unlisted_at' => now(), 'unlisted_by' => $admin->id, 'unlist_reason' => $reason,
            ]);

            ProductListingAuditLog::create([
                'product_listing_id' => $product->id,
                'actor_admin_id' => $admin->id,
                'action' => ProductListingAuditLog::ACTION_UNLISTED,
                'meta_json' => ['reason' => $reason],
                'created_at' => now(),
            ]);

            return $product->fresh();
        });
    }

    public function relist(ProductListing $product, AdminUser $admin): ProductListing
    {
        return DB::transaction(function () use ($product, $admin): ProductListing {
            $product->update([
                'status' => ProductListing::STATUS_ACTIVE,
                'unlisted_at' => null, 'unlisted_by' => null, 'unlist_reason' => null,
            ]);

            ProductListingAuditLog::create([
                'product_listing_id' => $product->id,
                'actor_admin_id' => $admin->id,
                'action' => ProductListingAuditLog::ACTION_RELISTED,
                'created_at' => now(),
            ]);

            return $product->fresh();
        });
    }

    /**
     * Replace the gallery with the given uploads (max 6). The first image is
     * primary. No-op when $images is empty (caller decides whether to call).
     *
     * @param array<int,UploadedFile> $images
     */
    private function syncImages(ProductListing $product, array $images): void
    {
        if ($images === []) {
            return;
        }

        $images = array_slice(array_values($images), 0, 6);

        ProductImageStore::deleteAll($product);
        $product->images()->delete();

        foreach ($images as $index => $file) {
            $path = ProductImageStore::store($product, $file, $index);
            ProductImage::create([
                'product_listing_id' => $product->id,
                'image_path' => $path,
                'is_primary' => $index === 0,
                'sort_order' => $index,
            ]);
        }
    }
}
```

- [ ] **Step 5: Run** `php artisan test --filter=ProductListingServiceTest` — Expected: PASS.

- [ ] **Step 6: Commit**

```bash
[ "$(git branch --show-current)" = "feature/product-listings" ] || { echo ABORT; exit 1; }
git add app/Events/ProductListingSubmitted.php app/Events/ProductListingApproved.php app/Events/ProductListingRejected.php app/Services/ProductListings/ProductListingService.php tests/Unit/Services/ProductListings/ProductListingServiceTest.php
git commit -m "feat(product-listings): moderation service + events"
```

---

## Task 7: `ProductListingPolicy` + registration

**Files:**
- Create: `app/Policies/ProductListingPolicy.php`
- Modify: `app/Providers/AppServiceProvider.php` (add `Gate::policy(ProductListing::class, ProductListingPolicy::class);` next to the existing `BusinessListing` policy line ~57-60)
- Test: `tests/Unit/Policies/ProductListingPolicyTest.php`

**Interfaces:**
- Produces: `update(User,ProductListing): bool` (owner of `businessListing` AND status in pending/active/rejected), `delete(User,ProductListing): bool` (owner of `businessListing`).

- [ ] **Step 1: Write the failing test**

```php
<?php
// tests/Unit/Policies/ProductListingPolicyTest.php
namespace Tests\Unit\Policies;

use App\Models\BusinessListing;
use App\Models\ProductListing;
use App\Models\User;
use App\Policies\ProductListingPolicy;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

class ProductListingPolicyTest extends TestCase
{
    use RefreshDatabase;
    use CreatesTenant;

    public function test_only_business_owner_can_update_and_delete(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $business = BusinessListing::factory()->create(['user_id' => $owner->id]);
        $product = ProductListing::factory()->for($business)->active()->create();

        $policy = new ProductListingPolicy();
        $this->assertTrue($policy->update($owner, $product));
        $this->assertTrue($policy->delete($owner, $product));
        $this->assertFalse($policy->update($other, $product));
        $this->assertFalse($policy->delete($other, $product));
    }
}
```

- [ ] **Step 2: Run** `php artisan test --filter=ProductListingPolicyTest` — Expected: FAIL.

- [ ] **Step 3: Write the policy** (note: loads `businessListing` to read `user_id`)

```php
<?php
// app/Policies/ProductListingPolicy.php
namespace App\Policies;

use App\Models\ProductListing;
use App\Models\User;

class ProductListingPolicy
{
    public function update(User $user, ProductListing $product): bool
    {
        if (! $this->owns($user, $product)) {
            return false;
        }

        return in_array($product->status, [
            ProductListing::STATUS_PENDING,
            ProductListing::STATUS_ACTIVE,
            ProductListing::STATUS_REJECTED,
        ], true);
    }

    public function delete(User $user, ProductListing $product): bool
    {
        return $this->owns($user, $product);
    }

    private function owns(User $user, ProductListing $product): bool
    {
        return $user->id === $product->businessListing?->user_id;
    }
}
```

- [ ] **Step 4: Register the policy** — in `app/Providers/AppServiceProvider.php::boot()`, immediately after the existing `Gate::policy(BusinessListing::class, BusinessListingPolicy::class);` line, add:

```php
        Gate::policy(\App\Models\ProductListing::class, \App\Policies\ProductListingPolicy::class);
```

- [ ] **Step 5: Run** `php artisan test --filter=ProductListingPolicyTest` — Expected: PASS.

- [ ] **Step 6: Commit**

```bash
[ "$(git branch --show-current)" = "feature/product-listings" ] || { echo ABORT; exit 1; }
git add app/Policies/ProductListingPolicy.php app/Providers/AppServiceProvider.php tests/Unit/Policies/ProductListingPolicyTest.php
git commit -m "feat(product-listings): owner policy"
```

---

## Task 8: Module wiring — config, permissions seeder, install listeners, default-data seeder, ModuleSectorSeeder, deploy.sh, nav

**Files:**
- Modify: `config/modules.php` (add `product_listings` entry before closing `];`)
- Create: `database/seeders/ProductListingsPermissionsSeeder.php`
- Create: `app/Listeners/SeedProductListingsPermissionsOnInstall.php`
- Create: `app/Services/ProductListings/ProductListingSeeder.php`
- Create: `app/Listeners/SeedProductListingsDefaultsOnInstall.php`
- Modify: `database/seeders/ModuleSectorSeeder.php` (add `product_listings` availability for all sectors)
- Modify: `scripts/deploy.sh` (per-tenant `ProductListingsPermissionsSeeder` run)
- Modify: `app/Support/Navigation/AdminNavBuilder.php` (nav group)
- Test: `tests/Feature/Modules/ProductListings/ModuleRegistrationTest.php`

**Interfaces:**
- Produces: enabling the module seeds permissions + a few default `product_categories`; nav group appears when `$modules['product_listings']` is truthy.

- [ ] **Step 1: Write the failing registration test**

```php
<?php
// tests/Feature/Modules/ProductListings/ModuleRegistrationTest.php
namespace Tests\Feature\Modules\ProductListings;

use Tests\TestCase;

class ModuleRegistrationTest extends TestCase
{
    public function test_module_is_registered_with_expected_shape(): void
    {
        $modules = config('modules');
        $this->assertArrayHasKey('product_listings', $modules);

        $entry = $modules['product_listings'];
        $this->assertSame(['business_directory'], $entry['requires']);
        $this->assertSame(['*'], $entry['default_sectors']);
        $this->assertFalse($entry['default_install']);
        $this->assertNull($entry['plan_capability']);
        $this->assertEqualsCanonicalizing([
            'product_listings.view', 'product_listings.moderate',
            'product_listings.categories.manage', 'product_listings.settings.manage',
        ], $entry['permissions']);
    }
}
```

- [ ] **Step 2: Run** `php artisan test --filter=ModuleRegistrationTest` — Expected: FAIL.

- [ ] **Step 3: Add the `config/modules.php` entry** (insert before the final `];`)

```php
    // ── Content (product listings) ───────────────────────────────────
    'product_listings' => [
        'name' => 'Product Listings',
        'description' => 'Businesses publish products as social-style posts; admin-verified, with Call/WhatsApp and in-chat enquiry.',
        'icon' => 'shopping-bag',
        'color' => 'amber',
        'category' => 'Content',
        'default_sectors' => ['*'],
        'default_install' => false,
        // INTENTIONAL: null so unbilled tenants are not 403'd by the plan gate
        // (see memory project_plan_gate_unbilled).
        'plan_capability' => null,
        'requires' => ['business_directory'],
        'permissions' => [
            'product_listings.view',
            'product_listings.moderate',
            'product_listings.categories.manage',
            'product_listings.settings.manage',
        ],
        'routes' => [
            'admin_prefix' => 'admin/product-listings',
            'api_prefix' => 'api/v1/products',
        ],
        'version' => '1.0',
    ],
```

- [ ] **Step 4: Write the permissions seeder** (mirrors `ServicesPermissionsSeeder`)

```php
<?php
// database/seeders/ProductListingsPermissionsSeeder.php
namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class ProductListingsPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        $permDefs = [
            ['name' => 'product_listings.view',              'display_name' => 'View product listings',          'group' => 'product_listings'],
            ['name' => 'product_listings.moderate',          'display_name' => 'Moderate product listings',      'group' => 'product_listings'],
            ['name' => 'product_listings.categories.manage', 'display_name' => 'Manage product categories',      'group' => 'product_listings'],
            ['name' => 'product_listings.settings.manage',   'display_name' => 'Manage product listing settings', 'group' => 'product_listings'],
        ];

        foreach ($permDefs as $def) {
            Permission::query()->updateOrCreate(
                ['name' => $def['name']],
                ['display_name' => $def['display_name'], 'group' => $def['group']]
            );
        }

        $ids = Permission::query()->whereIn('name', array_column($permDefs, 'name'))->pluck('id');
        $superadmin = Role::query()->where('name', 'superadmin')->first();
        if ($superadmin !== null) {
            $superadmin->permissions()->syncWithoutDetaching($ids);
        }
    }
}
```

- [ ] **Step 5: Write the two install listeners** (mirrors `SeedServices*OnInstall`; auto-discovered)

```php
<?php
// app/Listeners/SeedProductListingsPermissionsOnInstall.php
namespace App\Listeners;

use App\Events\ModuleStateChanged;
use Database\Seeders\ProductListingsPermissionsSeeder;

class SeedProductListingsPermissionsOnInstall
{
    public function handle(ModuleStateChanged $event): void
    {
        if ($event->moduleKey !== 'product_listings' || ! $event->isInstalled) {
            return;
        }

        $event->tenant->run(function () {
            app(ProductListingsPermissionsSeeder::class)->run();
        });
    }
}
```

```php
<?php
// app/Listeners/SeedProductListingsDefaultsOnInstall.php
namespace App\Listeners;

use App\Events\ModuleStateChanged;
use App\Services\ProductListings\ProductListingSeeder;

class SeedProductListingsDefaultsOnInstall
{
    public function handle(ModuleStateChanged $event): void
    {
        if ($event->moduleKey !== 'product_listings' || ! $event->isInstalled) {
            return;
        }

        $event->tenant->run(fn () => (new ProductListingSeeder)->seed());
    }
}
```

- [ ] **Step 6: Write the default-data seeder** (first-install guarded)

```php
<?php
// app/Services/ProductListings/ProductListingSeeder.php
namespace App\Services\ProductListings;

use App\Models\ProductCategory;

class ProductListingSeeder
{
    public function seed(): void
    {
        if (ProductCategory::query()->exists()) {
            return; // first-install guard
        }

        foreach ($this->defaultCategories() as $cat) {
            ProductCategory::create($cat);
        }

        ProductListingSettings::setAutoApprove(false);
        ProductListingSettings::setPublicEnabled(true);
    }

    /** @return array<int, array<string, mixed>> */
    private function defaultCategories(): array
    {
        return [
            ['name_en' => 'General', 'name_ne' => 'सामान्य', 'sort_order' => 10, 'is_active' => true],
            ['name_en' => 'Food & Beverage', 'name_ne' => 'खाद्य तथा पेय', 'sort_order' => 20, 'is_active' => true],
            ['name_en' => 'Electronics', 'name_ne' => 'इलेक्ट्रोनिक्स', 'sort_order' => 30, 'is_active' => true],
            ['name_en' => 'Services & Other', 'name_ne' => 'सेवा तथा अन्य', 'sort_order' => 40, 'is_active' => true],
        ];
    }
}
```

- [ ] **Step 7: Add the nav group** — in `app/Support/Navigation/AdminNavBuilder.php`, immediately after the `if ($modules['services'] ?? false) { ... }` block (~line 342), add:

```php
            if ($modules['product_listings'] ?? false) {
                $rawGroups[] = [
                    'title' => __('Product Listings'),
                    'items' => [
                        ['label' => __('Products'), 'route' => 'admin.product-listings.index', 'permission' => 'product_listings.view', 'icon' => 'nav-admin-reports-financial'],
                        ['label' => __('Categories'), 'route' => 'admin.product-listings.categories', 'permission' => 'product_listings.categories.manage', 'icon' => 'nav-admin-reports-financial'],
                        ['label' => __('Settings'), 'route' => 'admin.product-listings.settings', 'permission' => 'product_listings.settings.manage', 'icon' => 'nav-admin-reports-financial'],
                    ],
                ];
            }
```

- [ ] **Step 8: ModuleSectorSeeder + deploy.sh** — Read `database/seeders/ModuleSectorSeeder.php` and add a `product_listings` availability row/entry for all sectors, copying the exact shape of an existing `['*']`/all-sectors module (this is REQUIRED so `setInstalled` doesn't throw `SectorDoesNotAllowException` — see `reference_new_module_rollout_steps`). Then in `scripts/deploy.sh`, find where existing per-tenant permission seeders run (e.g. `ServicesPermissionsSeeder`) and add a sibling line running `ProductListingsPermissionsSeeder` per tenant. If the exact insertion points are unclear, STOP and ask rather than guessing.

- [ ] **Step 9: Run** `php artisan test --filter=ModuleRegistrationTest` — Expected: PASS.

- [ ] **Step 10: Commit**

```bash
[ "$(git branch --show-current)" = "feature/product-listings" ] || { echo ABORT; exit 1; }
git add config/modules.php database/seeders/ProductListingsPermissionsSeeder.php app/Listeners/SeedProductListingsPermissionsOnInstall.php app/Listeners/SeedProductListingsDefaultsOnInstall.php app/Services/ProductListings/ProductListingSeeder.php database/seeders/ModuleSectorSeeder.php app/Support/Navigation/AdminNavBuilder.php scripts/deploy.sh tests/Feature/Modules/ProductListings/ModuleRegistrationTest.php
git commit -m "feat(product-listings): module config, permissions, install seeding, nav, deploy"
```

---

## Task 9: Admin moderation UI (Index queue + Detail action bar)

**Files:**
- Create: `app/Livewire/Admin/ProductListings/Index.php` (+ `resources/views/livewire/admin/product-listings/index.blade.php`)
- Create: `app/Livewire/Admin/ProductListings/Detail.php` (+ `resources/views/livewire/admin/product-listings/detail.blade.php`)
- Modify: `routes/tenant-web.php` (admin block)
- Test: `tests/Feature/Admin/ProductListings/DetailTest.php`

**Interfaces:**
- Consumes: `ProductListingService` (Task 6).
- `Index`: query param `status` (default `pending`), `search`; paginates `ProductListing` with `images`,`businessListing`,`category`.
- `Detail`: `mount(ProductListing $product)`; public `string $rejectReason=''`, `string $unlistReason=''`; methods `approve(ProductListingService)`, `reject(ProductListingService)`, `unlist(ProductListingService)`, `relist(ProductListingService)`; each calls `authorizeModerate()` → `abort(403)` unless `product_listings.moderate`.

- [ ] **Step 1: Write the failing test** (mirrors `BusinessDirectory/DetailTest`)

```php
<?php
// tests/Feature/Admin/ProductListings/DetailTest.php
namespace Tests\Feature\Admin\ProductListings;

use App\Livewire\Admin\ProductListings\Detail;
use App\Models\AdminUser;
use App\Models\BusinessListing;
use App\Models\Permission;
use App\Models\ProductListing;
use App\Models\ProductListingAuditLog;
use App\Services\ProductListings\ProductListingService;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

class DetailTest extends TestCase
{
    use RefreshDatabase;
    use CreatesTenant;

    public function test_approve_transitions_pending_to_active(): void
    {
        $product = ProductListing::factory()->for(BusinessListing::factory())->pending()->create();
        $admin = $this->actingAsAdminWithPermissions(['product_listings.view', 'product_listings.moderate']);

        Livewire::test(Detail::class, [$product->id])->call('approve');

        $fresh = $product->fresh();
        $this->assertSame(ProductListing::STATUS_ACTIVE, $fresh->status);
        $this->assertSame($admin->id, $fresh->approved_by);
        $this->assertDatabaseHas('product_listing_audit_logs', [
            'product_listing_id' => $product->id, 'action' => ProductListingAuditLog::ACTION_APPROVED, 'actor_admin_id' => $admin->id,
        ]);
    }

    public function test_reject_requires_reason(): void
    {
        $product = ProductListing::factory()->for(BusinessListing::factory())->pending()->create();
        $this->actingAsAdminWithPermissions(['product_listings.view', 'product_listings.moderate']);

        Livewire::test(Detail::class, [$product->id])->set('rejectReason', '')->call('reject')
            ->assertHasErrors(['rejectReason' => 'required']);
        $this->assertSame(ProductListing::STATUS_PENDING, $product->fresh()->status);

        Livewire::test(Detail::class, [$product->id])->set('rejectReason', 'Blurry photo.')->call('reject')
            ->assertHasNoErrors()->assertSet('rejectReason', '');
        $this->assertSame(ProductListing::STATUS_REJECTED, $product->fresh()->status);
    }

    public function test_admin_without_moderate_cannot_approve(): void
    {
        $product = ProductListing::factory()->for(BusinessListing::factory())->pending()->create();
        $this->actingAsAdminWithPermissions(['product_listings.view']);

        $component = new Detail();
        $component->mount($product);
        try {
            $component->approve(app(ProductListingService::class));
            $this->fail('Expected 403.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        $this->assertSame(ProductListing::STATUS_PENDING, $product->fresh()->status);
    }

    private function actingAsAdminWithPermissions(array $permissions): AdminUser
    {
        $admin = AdminUser::factory()->create();
        foreach ($permissions as $name) {
            $permission = Permission::query()->firstOrCreate(
                ['name' => $name],
                ['display_name' => ucfirst(str_replace('.', ' ', $name)), 'group' => 'product_listings'],
            );
            $admin->permissions()->syncWithoutDetaching([$permission->id]);
        }
        session()->start();
        $this->actingAs($admin, 'admin');

        return $admin;
    }
}
```

- [ ] **Step 2: Run** `php artisan test --filter=Admin\\\\ProductListings\\\\DetailTest` — Expected: FAIL.

- [ ] **Step 3: Write the `Detail` component**

```php
<?php
// app/Livewire/Admin/ProductListings/Detail.php
namespace App\Livewire\Admin\ProductListings;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\ProductListing;
use App\Services\ProductListings\ProductListingService;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class Detail extends Component
{
    use InteractsWithToasts;

    public ProductListing $product;

    public string $rejectReason = '';

    public string $unlistReason = '';

    public function mount(ProductListing $product): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'product_listings.view')) {
            abort(403);
        }
        $this->product = $product->load(['images', 'businessListing', 'category']);
    }

    public function approve(ProductListingService $service): void
    {
        $this->authorizeModerate();
        $this->product = $service->approve($this->product, auth('admin')->user())->load(['images', 'businessListing', 'category']);
        $this->toastSuccess(__('Product approved.'));
    }

    public function reject(ProductListingService $service): void
    {
        $this->authorizeModerate();
        $this->validate(['rejectReason' => ['required', 'string', 'max:500']]);
        $this->product = $service->reject($this->product, auth('admin')->user(), $this->rejectReason)->load(['images', 'businessListing', 'category']);
        $this->rejectReason = '';
        $this->toastSuccess(__('Product rejected.'));
    }

    public function unlist(ProductListingService $service): void
    {
        $this->authorizeModerate();
        $this->product = $service->unlist($this->product, auth('admin')->user(), $this->unlistReason ?: null)->load(['images', 'businessListing', 'category']);
        $this->unlistReason = '';
        $this->toastSuccess(__('Product unlisted.'));
    }

    public function relist(ProductListingService $service): void
    {
        $this->authorizeModerate();
        $this->product = $service->relist($this->product, auth('admin')->user())->load(['images', 'businessListing', 'category']);
        $this->toastSuccess(__('Product relisted.'));
    }

    public function render(): View
    {
        return view('livewire.admin.product-listings.detail')->layout('layouts.dashboard');
    }

    private function authorizeModerate(): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'product_listings.moderate')) {
            abort(403);
        }
    }
}
```

- [ ] **Step 4: Write the `Index` component**

```php
<?php
// app/Livewire/Admin/ProductListings/Index.php
namespace App\Livewire\Admin\ProductListings;

use App\Models\ProductListing;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    public string $status = 'pending';

    public string $search = '';

    public function mount(): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'product_listings.view')) {
            abort(403);
        }
    }

    public function updatingStatus(): void
    {
        $this->resetPage();
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function render(): View
    {
        $query = ProductListing::query()->with(['businessListing', 'category', 'primaryImage'])->search($this->search);

        if (in_array($this->status, ProductListing::ALL_STATUSES, true)) {
            $query->where('status', $this->status);
        }

        $products = $query->orderByDesc('submitted_at')->orderByDesc('id')->paginate(20);
        $pendingCount = ProductListing::query()->pending()->count();

        return view('livewire.admin.product-listings.index', [
            'products' => $products,
            'pendingCount' => $pendingCount,
        ])->layout('layouts.dashboard');
    }
}
```

- [ ] **Step 5: Write the blades.** Create `resources/views/livewire/admin/product-listings/index.blade.php` (a status-filter tab row + search box + a table/cards of products, each row linking to `route('admin.product-listings.show', $product)`) and `detail.blade.php` with a status-aware moderation action bar. **Mirror `resources/livewire/admin/business-directory/detail.blade.php` exactly** for the action bar, with these deltas: use `$product` instead of `$listing`; `wire:click="approve"`/`reject`/`unlist`/`relist`; `wire:model="rejectReason"`/`unlistReason`; show gallery from `$product->images`; show `$product->businessListing->business_name` + `$product->businessListing->phone_primary`. Use design tokens (`bg-status-success`, `bg-status-danger`, `border-border`, `text-text`). The pending branch shows Approve + reject textarea; active shows unlist textarea; unlisted shows relist; rejected shows the stored `reject_reason`.

```blade
{{-- detail.blade.php — moderation action bar (mirror business-directory/detail.blade.php) --}}
<div class="border border-border bg-surface p-5 space-y-4" data-testid="moderation-action-bar">
    @if ($product->isPending())
        <button wire:click="approve" data-testid="approve-button"
                class="inline-flex items-center gap-1.5 bg-status-success px-3 py-1.5 text-xs font-semibold text-white">
            {{ __('Approve') }}
        </button>
        <div class="space-y-1 pt-3 border-t border-border">
            <textarea wire:model="rejectReason" data-testid="reject-reason" rows="3"
                      class="w-full border border-border bg-surface px-3 py-2 text-sm"></textarea>
            @error('rejectReason') <span class="text-xs text-status-danger">{{ $message }}</span> @enderror
            <button wire:click="reject" data-testid="reject-button"
                    class="inline-flex items-center gap-1.5 bg-status-danger px-3 py-1.5 text-xs font-semibold text-white">
                {{ __('Reject') }}
            </button>
        </div>
    @elseif ($product->isActive())
        <textarea wire:model="unlistReason" rows="3" class="w-full border border-border bg-surface px-3 py-2 text-sm"></textarea>
        <button wire:click="unlist" class="bg-status-danger px-3 py-1.5 text-xs font-semibold text-white">{{ __('Unlist') }}</button>
    @elseif ($product->isUnlisted())
        <button wire:click="relist" class="bg-status-success px-3 py-1.5 text-xs font-semibold text-white">{{ __('Relist') }}</button>
    @elseif ($product->isRejected())
        <p class="text-sm text-text-muted">{{ __('Rejected') }}: {{ $product->reject_reason }}</p>
    @endif
</div>
```

- [ ] **Step 6: Register admin routes** — in `routes/tenant-web.php`, inside the `auth:admin`-gated admin section (near the `module:business_directory` admin block ~line 1029), add:

```php
    Route::middleware('module:product_listings')->group(function (): void {
        Route::get('/admin/product-listings', \App\Livewire\Admin\ProductListings\Index::class)
            ->middleware('admin.permission:product_listings.view')
            ->name('admin.product-listings.index');
        Route::get('/admin/product-listings/categories', \App\Livewire\Admin\ProductListings\CategoriesPage::class)
            ->middleware('admin.permission:product_listings.categories.manage')
            ->name('admin.product-listings.categories');
        Route::get('/admin/product-listings/settings', \App\Livewire\Admin\ProductListings\Settings::class)
            ->middleware('admin.permission:product_listings.settings.manage')
            ->name('admin.product-listings.settings');
        Route::get('/admin/product-listings/{product}', \App\Livewire\Admin\ProductListings\Detail::class)
            ->whereNumber('product')
            ->middleware('admin.permission:product_listings.view')
            ->name('admin.product-listings.show');
    });
```

> Order matters: the literal `/categories` and `/settings` routes are declared **before** the `/{product}` wildcard so they aren't captured by it.

- [ ] **Step 7: Run** `php artisan test --filter=Admin\\\\ProductListings\\\\DetailTest` — Expected: PASS.

- [ ] **Step 8: Commit**

```bash
[ "$(git branch --show-current)" = "feature/product-listings" ] || { echo ABORT; exit 1; }
git add app/Livewire/Admin/ProductListings/Index.php app/Livewire/Admin/ProductListings/Detail.php resources/views/livewire/admin/product-listings/index.blade.php resources/views/livewire/admin/product-listings/detail.blade.php routes/tenant-web.php tests/Feature/Admin/ProductListings/DetailTest.php
git commit -m "feat(product-listings): admin moderation queue + detail"
```

---

## Task 10: Admin categories UI (clone of Services CategoriesPage)

**Files:**
- Create: `app/Livewire/Admin/ProductListings/CategoriesPage.php` (+ `resources/views/livewire/admin/product-listings/categories-page.blade.php`)
- Test: `tests/Feature/Admin/ProductListings/CategoriesPageTest.php`

**Interfaces:** Consumes `ProductCategory` (Task 1). Same public API as `App\Livewire\Admin\Services\CategoriesPage` (openCreate/openEdit/cancel/save/confirmDelete/delete/moveUp/moveDown).

- [ ] **Step 1: Write the failing test**

```php
<?php
// tests/Feature/Admin/ProductListings/CategoriesPageTest.php
namespace Tests\Feature\Admin\ProductListings;

use App\Livewire\Admin\ProductListings\CategoriesPage;
use App\Models\AdminUser;
use App\Models\Permission;
use App\Models\ProductCategory;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

class CategoriesPageTest extends TestCase
{
    use RefreshDatabase;
    use CreatesTenant;

    public function test_admin_can_create_category(): void
    {
        $this->actingAsAdminWithPermission('product_listings.categories.manage');

        Livewire::test(CategoriesPage::class)
            ->call('openCreate')->set('name_en', 'Handmade')->set('sort_order', 15)->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('product_categories', ['name_en' => 'Handmade', 'sort_order' => 15]);
    }

    private function actingAsAdminWithPermission(string $name): AdminUser
    {
        $admin = AdminUser::factory()->create();
        $permission = Permission::query()->firstOrCreate(['name' => $name], ['display_name' => $name, 'group' => 'product_listings']);
        $admin->permissions()->syncWithoutDetaching([$permission->id]);
        session()->start();
        $this->actingAs($admin, 'admin');

        return $admin;
    }
}
```

- [ ] **Step 2: Run** `php artisan test --filter=Admin\\\\ProductListings\\\\CategoriesPageTest` — Expected: FAIL.

- [ ] **Step 3: Write the component** — Clone `app/Livewire/Admin/Services/CategoriesPage.php` verbatim into `App\Livewire\Admin\ProductListings\CategoriesPage`, applying exactly these substitutions: `ServiceCategory` → `ProductCategory`; permission string `'services.categories.manage'` → `'product_listings.categories.manage'`; the `render()` view path `'livewire.admin.services.categories-page'` → `'livewire.admin.product-listings.categories-page'`; toast keys `__('services.category_saved')`/`__('services.category_deleted')` → `__('Category saved.')`/`__('Category deleted.')`. Everything else (rules, openCreate/openEdit/save/confirmDelete/delete/moveUp/moveDown/swapOrder/resetFormFields) is identical.

- [ ] **Step 4: Write the blade** — Clone `resources/views/livewire/admin/services/categories-page.blade.php` into `resources/views/livewire/admin/product-listings/categories-page.blade.php`, keeping markup identical (it binds the same `name_en`/`name_ne`/`is_active`/`sort_order` properties and the same method names).

- [ ] **Step 5: Run** `php artisan test --filter=Admin\\\\ProductListings\\\\CategoriesPageTest` — Expected: PASS.

- [ ] **Step 6: Commit**

```bash
[ "$(git branch --show-current)" = "feature/product-listings" ] || { echo ABORT; exit 1; }
git add app/Livewire/Admin/ProductListings/CategoriesPage.php resources/views/livewire/admin/product-listings/categories-page.blade.php tests/Feature/Admin/ProductListings/CategoriesPageTest.php
git commit -m "feat(product-listings): admin categories CRUD"
```

---

## Task 11: Admin settings (auto-approve, public kill-switch)

**Files:**
- Create: `app/Livewire/Admin/ProductListings/Settings.php` (+ `resources/views/livewire/admin/product-listings/settings.blade.php`)
- Test: `tests/Feature/Admin/ProductListings/SettingsTest.php`

**Interfaces:** Consumes `ProductListingSettings` (Task 5). Public `bool $autoApprove`, `bool $publicEnabled`; `mount()` loads from settings + permission-gates `product_listings.settings.manage`; `save()` writes both.

- [ ] **Step 1: Write the failing test**

```php
<?php
// tests/Feature/Admin/ProductListings/SettingsTest.php
namespace Tests\Feature\Admin\ProductListings;

use App\Livewire\Admin\ProductListings\Settings;
use App\Models\AdminUser;
use App\Models\Permission;
use App\Services\ProductListings\ProductListingSettings;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

class SettingsTest extends TestCase
{
    use RefreshDatabase;
    use CreatesTenant;

    public function test_admin_can_toggle_auto_approve(): void
    {
        $admin = AdminUser::factory()->create();
        $permission = Permission::query()->firstOrCreate(['name' => 'product_listings.settings.manage'], ['display_name' => 'x', 'group' => 'product_listings']);
        $admin->permissions()->syncWithoutDetaching([$permission->id]);
        session()->start();
        $this->actingAs($admin, 'admin');

        Livewire::test(Settings::class)->set('autoApprove', true)->set('publicEnabled', false)->call('save')->assertHasNoErrors();

        $this->assertTrue(ProductListingSettings::isAutoApprove());
        $this->assertFalse(ProductListingSettings::isPublicEnabled());
    }
}
```

- [ ] **Step 2: Run** `php artisan test --filter=Admin\\\\ProductListings\\\\SettingsTest` — Expected: FAIL.

- [ ] **Step 3: Write the component**

```php
<?php
// app/Livewire/Admin/ProductListings/Settings.php
namespace App\Livewire\Admin\ProductListings;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Services\ProductListings\ProductListingSettings;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class Settings extends Component
{
    use InteractsWithToasts;

    public bool $autoApprove = false;

    public bool $publicEnabled = true;

    public function mount(): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'product_listings.settings.manage')) {
            abort(403);
        }
        $this->autoApprove = ProductListingSettings::isAutoApprove();
        $this->publicEnabled = ProductListingSettings::isPublicEnabled();
    }

    public function save(): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'product_listings.settings.manage')) {
            abort(403);
        }
        ProductListingSettings::setAutoApprove($this->autoApprove);
        ProductListingSettings::setPublicEnabled($this->publicEnabled);
        $this->toastSuccess(__('Settings saved.'));
    }

    public function render(): View
    {
        return view('livewire.admin.product-listings.settings')->layout('layouts.dashboard');
    }
}
```

- [ ] **Step 4: Write the blade** `resources/views/livewire/admin/product-listings/settings.blade.php` — two `wire:model` checkboxes (Auto-approve products, Public catalog enabled) + a Save button (`wire:click="save"`), using design tokens. Keep it simple; no Alpine.

- [ ] **Step 5: Run** `php artisan test --filter=Admin\\\\ProductListings\\\\SettingsTest` — Expected: PASS.

- [ ] **Step 6: Commit**

```bash
[ "$(git branch --show-current)" = "feature/product-listings" ] || { echo ABORT; exit 1; }
git add app/Livewire/Admin/ProductListings/Settings.php resources/views/livewire/admin/product-listings/settings.blade.php tests/Feature/Admin/ProductListings/SettingsTest.php
git commit -m "feat(product-listings): admin settings (auto-approve, public kill-switch)"
```

---

## Task 12: Owner self-service web (`/you/products`)

**Files:**
- Create: `app/Livewire/User/ProductListings/Index.php` (+ `resources/views/livewire/user/product-listings/index.blade.php`)
- Modify: `routes/tenant-web.php` (member self-service block)
- Test: `tests/Feature/User/ProductListings/OwnerManageTest.php`

**Interfaces:**
- Consumes `ProductListingService` (Task 6), `ProductListingPolicy` (Task 7).
- `Index`: `mount()` resolves the auth user's `active` `BusinessListing` (`abort(403)` if none); lists that business's products; `WithFileUploads`; create/edit form fields (`name`,`description`,`price`,`is_negotiable`,`is_available`,`product_category_id`, gallery `array $newImages`); `save()` calls `submit()` for new or `updateByOwner()` for existing (authorized via policy); `delete()` calls policy + soft-deletes + `ProductImageStore::deleteAll`.

- [ ] **Step 1: Write the failing test** (service-level path through the component)

```php
<?php
// tests/Feature/User/ProductListings/OwnerManageTest.php
namespace Tests\Feature\User\ProductListings;

use App\Livewire\User\ProductListings\Index;
use App\Models\BusinessListing;
use App\Models\ProductListing;
use App\Models\User;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

class OwnerManageTest extends TestCase
{
    use RefreshDatabase;
    use CreatesTenant;

    public function test_owner_creates_product_in_pending(): void
    {
        $owner = User::factory()->create();
        BusinessListing::factory()->create(['user_id' => $owner->id]);
        $this->actingAs($owner, 'web');

        Livewire::test(Index::class)
            ->call('openCreate')
            ->set('name', 'Handmade Mug')->set('price', 450)->set('is_available', true)
            ->call('save')->assertHasNoErrors();

        $this->assertDatabaseHas('product_listings', ['name' => 'Handmade Mug', 'status' => ProductListing::STATUS_PENDING]);
    }

    public function test_user_without_active_business_is_forbidden(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user, 'web');

        Livewire::test(Index::class)->assertForbidden();
    }
}
```

- [ ] **Step 2: Run** `php artisan test --filter=OwnerManageTest` — Expected: FAIL.

- [ ] **Step 3: Write the component**

```php
<?php
// app/Livewire/User/ProductListings/Index.php
namespace App\Livewire\User\ProductListings;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\BusinessListing;
use App\Models\ProductCategory;
use App\Models\ProductListing;
use App\Services\ProductListings\ProductImageStore;
use App\Services\ProductListings\ProductListingService;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\WithFileUploads;

class Index extends Component
{
    use InteractsWithToasts;
    use WithFileUploads;

    public BusinessListing $business;

    public bool $showForm = false;

    public ?int $editingId = null;

    public string $name = '';

    public ?string $description = null;

    public ?string $price = null;

    public bool $is_negotiable = false;

    public bool $is_available = true;

    public ?int $product_category_id = null;

    /** @var array<int, \Illuminate\Http\UploadedFile> */
    public array $newImages = [];

    public function mount(): void
    {
        $business = BusinessListing::query()->where('user_id', auth('web')->id())->active()->first();
        if ($business === null) {
            abort(403);
        }
        $this->business = $business;
    }

    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:5000'],
            'price' => ['nullable', 'numeric', 'min:0'],
            'is_negotiable' => ['boolean'],
            'is_available' => ['boolean'],
            'product_category_id' => ['nullable', 'integer', 'exists:product_categories,id'],
            'newImages' => ['array', 'max:6'],
            'newImages.*' => ['image', 'max:5120'],
        ];
    }

    public function openCreate(): void
    {
        $this->reset(['editingId', 'name', 'description', 'price', 'is_negotiable', 'is_available', 'product_category_id', 'newImages']);
        $this->is_available = true;
        $this->showForm = true;
    }

    public function openEdit(int $id): void
    {
        $product = ProductListing::query()->forBusiness($this->business->id)->findOrFail($id);
        $this->authorize('update', $product);
        $this->editingId = $product->id;
        $this->name = $product->name;
        $this->description = $product->description;
        $this->price = $product->price !== null ? (string) $product->price : null;
        $this->is_negotiable = (bool) $product->is_negotiable;
        $this->is_available = (bool) $product->is_available;
        $this->product_category_id = $product->product_category_id;
        $this->newImages = [];
        $this->showForm = true;
    }

    public function save(ProductListingService $service): void
    {
        $this->validate();
        $attributes = [
            'name' => $this->name,
            'description' => $this->description ?: null,
            'price' => $this->price !== null && $this->price !== '' ? (float) $this->price : null,
            'is_negotiable' => $this->is_negotiable,
            'is_available' => $this->is_available,
            'product_category_id' => $this->product_category_id,
        ];

        if ($this->editingId !== null) {
            $product = ProductListing::query()->forBusiness($this->business->id)->findOrFail($this->editingId);
            $this->authorize('update', $product);
            $service->updateByOwner($product, $attributes, $this->newImages);
        } else {
            $service->submit($this->business, $attributes, $this->newImages);
        }

        $this->showForm = false;
        $this->reset(['editingId', 'name', 'description', 'price', 'is_negotiable', 'is_available', 'product_category_id', 'newImages']);
        $this->toastSuccess(__('Product saved.'));
    }

    public function delete(int $id): void
    {
        $product = ProductListing::query()->forBusiness($this->business->id)->findOrFail($id);
        $this->authorize('delete', $product);
        ProductImageStore::deleteAll($product);
        $product->images()->delete();
        $product->delete();
        $this->toastSuccess(__('Product deleted.'));
    }

    public function render(): View
    {
        $products = ProductListing::query()->forBusiness($this->business->id)->with('primaryImage')->orderByDesc('id')->get();
        $categories = ProductCategory::query()->active()->orderBy('sort_order')->get();

        return view('livewire.user.product-listings.index', [
            'products' => $products,
            'categories' => $categories,
        ])->layout('layouts.app');
    }
}
```

> Confirm the public-facing user layout name (`layouts.app` vs the layout `App\Livewire\User\BusinessListing\Form` uses) by reading that Form's `render()`, and match it.

- [ ] **Step 4: Write the blade** `resources/views/livewire/user/product-listings/index.blade.php` — a list of the owner's products (primary image thumbnail, name, price, status badge, Edit/Delete) and an inline create/edit form (text `name`, textarea `description`, number `price`, checkboxes `is_negotiable`/`is_available`, `product_category_id` select, multi-file `newImages` input capped at 6) with a Save button (`wire:click="save"`). Status badge maps pending/active/rejected/unlisted to token colors. Show `reject_reason` when rejected.

- [ ] **Step 5: Register the route** — in `routes/tenant-web.php`, in a member self-service block (mirror the `/you/my-business-listing` block ~line 231):

```php
Route::middleware(['auth:web', 'module:product_listings'])->group(function (): void {
    Route::get('/you/products', \App\Livewire\User\ProductListings\Index::class)->name('user.products.index');
});
```

- [ ] **Step 6: Run** `php artisan test --filter=OwnerManageTest` — Expected: PASS. Then HTTP-smoke the page in a browser (per `reference_livewire_fullpage_testing_gap`).

- [ ] **Step 7: Commit**

```bash
[ "$(git branch --show-current)" = "feature/product-listings" ] || { echo ABORT; exit 1; }
git add app/Livewire/User/ProductListings/Index.php resources/views/livewire/user/product-listings/index.blade.php routes/tenant-web.php tests/Feature/User/ProductListings/OwnerManageTest.php
git commit -m "feat(product-listings): owner self-service /you/products"
```

---

## Task 13: Public web (catalog + detail + Call/WhatsApp)

**Files:**
- Create: `app/Support/Phone/WhatsAppLink.php`
- Create: `app/Livewire/Public/ProductListings/Index.php` (+ `resources/views/livewire/public/product-listings/index.blade.php`)
- Create: `app/Http/Controllers/Web/PublicProductShowController.php` (+ `resources/views/public/product-listings/show.blade.php`)
- Modify: `routes/tenant-web.php` (public block)
- Test: `tests/Unit/Support/WhatsAppLinkTest.php`, `tests/Feature/Public/ProductListings/PublicCatalogTest.php`

**Interfaces:**
- Produces: `WhatsAppLink::for(?string $phone): ?string` → `https://wa.me/<digits>` (assumes Nepal: a bare 10-digit local number is prefixed `977`; already-international kept), or `null` if not usable.
- `Public\ProductListings\Index`: lists `active()` products; honors `ProductListingSettings::isPublicEnabled()` (`abort(404)` if off); filters `search`, `product_category_id`.
- `PublicProductShowController::__invoke(ProductListing $product)`: 404 unless `active()` and public enabled; passes `$product` + `$callHref` (`tel:`) + `$whatsAppHref`.

- [ ] **Step 1: Write the failing WhatsApp test**

```php
<?php
// tests/Unit/Support/WhatsAppLinkTest.php
namespace Tests\Unit\Support;

use App\Support\Phone\WhatsAppLink;
use Tests\TestCase;

class WhatsAppLinkTest extends TestCase
{
    public function test_normalizes_local_and_rejects_garbage(): void
    {
        $this->assertSame('https://wa.me/9779812345678', WhatsAppLink::for('9812345678'));
        $this->assertSame('https://wa.me/9779812345678', WhatsAppLink::for('+977 98-1234-5678'));
        $this->assertNull(WhatsAppLink::for('123'));
        $this->assertNull(WhatsAppLink::for(null));
    }
}
```

- [ ] **Step 2: Run** `php artisan test --filter=WhatsAppLinkTest` — Expected: FAIL.

- [ ] **Step 3: Write the helper**

```php
<?php
// app/Support/Phone/WhatsAppLink.php
namespace App\Support\Phone;

final class WhatsAppLink
{
    public static function for(?string $phone): ?string
    {
        if ($phone === null) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $phone) ?? '';

        if (str_starts_with($digits, '977') && strlen($digits) >= 12) {
            $normalized = $digits;
        } elseif (strlen($digits) === 10) {
            $normalized = '977'.$digits;
        } else {
            return null;
        }

        return 'https://wa.me/'.$normalized;
    }
}
```

- [ ] **Step 4: Run** `php artisan test --filter=WhatsAppLinkTest` — Expected: PASS.

- [ ] **Step 5: Write the failing catalog test**

```php
<?php
// tests/Feature/Public/ProductListings/PublicCatalogTest.php
namespace Tests\Feature\Public\ProductListings;

use App\Livewire\Public\ProductListings\Index;
use App\Models\BusinessListing;
use App\Models\ProductListing;
use App\Services\ProductListings\ProductListingSettings;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

class PublicCatalogTest extends TestCase
{
    use RefreshDatabase;
    use CreatesTenant;

    public function test_catalog_shows_only_active_products(): void
    {
        $business = BusinessListing::factory()->create();
        ProductListing::factory()->for($business)->active()->create(['name' => 'Visible Widget']);
        ProductListing::factory()->for($business)->pending()->create(['name' => 'Hidden Widget']);

        Livewire::test(Index::class)->assertSee('Visible Widget')->assertDontSee('Hidden Widget');
    }

    public function test_catalog_404_when_public_disabled(): void
    {
        ProductListingSettings::setPublicEnabled(false);
        Livewire::test(Index::class)->assertStatus(404);
    }
}
```

- [ ] **Step 6: Run** `php artisan test --filter=PublicCatalogTest` — Expected: FAIL.

- [ ] **Step 7: Write the catalog component**

```php
<?php
// app/Livewire/Public/ProductListings/Index.php
namespace App\Livewire\Public\ProductListings;

use App\Models\ProductCategory;
use App\Models\ProductListing;
use App\Services\ProductListings\ProductListingSettings;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    public string $search = '';

    public ?int $product_category_id = null;

    public function mount(): void
    {
        if (! ProductListingSettings::isPublicEnabled()) {
            abort(404);
        }
    }

    public function render(): View
    {
        $query = ProductListing::query()->active()->with(['primaryImage', 'businessListing', 'category'])->search($this->search);
        if ($this->product_category_id !== null) {
            $query->where('product_category_id', $this->product_category_id);
        }

        return view('livewire.public.product-listings.index', [
            'products' => $query->orderByDesc('approved_at')->orderByDesc('id')->paginate(20),
            'categories' => ProductCategory::query()->active()->orderBy('sort_order')->get(),
        ])->layout('layouts.public');
    }
}
```

> Confirm the public layout name by reading `App\Livewire\Public\BusinessDirectory\Index::render()`; match it (likely `layouts.public`).

- [ ] **Step 8: Write the show controller**

```php
<?php
// app/Http/Controllers/Web/PublicProductShowController.php
namespace App\Http\Controllers\Web;

use App\Models\ProductListing;
use App\Services\ProductListings\ProductListingSettings;
use App\Support\Phone\WhatsAppLink;
use Illuminate\Contracts\View\View;

class PublicProductShowController
{
    public function __invoke(ProductListing $product): View
    {
        if (! ProductListingSettings::isPublicEnabled() || ! $product->isActive()) {
            abort(404);
        }

        $product->load(['images', 'businessListing', 'category']);
        $phone = $product->businessListing->phone_primary;

        return view('public.product-listings.show', [
            'product' => $product,
            'callHref' => $phone ? 'tel:'.$phone : null,
            'whatsAppHref' => WhatsAppLink::for($phone),
        ]);
    }
}
```

- [ ] **Step 9: Write the blades** — `index.blade.php`: a product card grid (primary image, name, price/negotiable, business name) linking to the show route, plus search + category filter. `show.blade.php`: gallery, name, price/availability, business name, and the two buttons — `@if($callHref)<a href="{{ $callHref }}">Call</a>@endif` and `@if($whatsAppHref)<a href="{{ $whatsAppHref }}" target="_blank" rel="noopener">WhatsApp</a>@endif`. No Alpine; any gallery interactivity is vanilla JS via `@push('scripts')`.

- [ ] **Step 10: Register public routes** — in `routes/tenant-web.php`, near the `module:business_directory` public block (~line 239):

```php
Route::middleware('module:product_listings')->group(function (): void {
    Route::get('/products', \App\Livewire\Public\ProductListings\Index::class)->name('public.products.index');
    Route::get('/products/{product}', \App\Http\Controllers\Web\PublicProductShowController::class)
        ->whereNumber('product')->name('public.products.show');
});
```

- [ ] **Step 11: Run** `php artisan test --filter=PublicCatalogTest` — Expected: PASS. Browser-verify the detail page Call/WhatsApp buttons.

- [ ] **Step 12: Commit**

```bash
[ "$(git branch --show-current)" = "feature/product-listings" ] || { echo ABORT; exit 1; }
git add app/Support/Phone/WhatsAppLink.php app/Livewire/Public/ProductListings/Index.php app/Http/Controllers/Web/PublicProductShowController.php resources/views/livewire/public/product-listings/index.blade.php resources/views/public/product-listings/show.blade.php routes/tenant-web.php tests/Unit/Support/WhatsAppLinkTest.php tests/Feature/Public/ProductListings/PublicCatalogTest.php
git commit -m "feat(product-listings): public catalog + detail with Call/WhatsApp"
```

---

## Task 14: Public API (browse + show) + resource

**Files:**
- Create: `app/Http/Resources/ProductListingResource.php`, `app/Http/Resources/ProductCategoryResource.php`
- Create: `app/Http/Controllers/Api/V1/ProductListings/ProductController.php`
- Modify: `routes/tenant-api.php` (public products block), `database/seeders/ApiEndpointDescriptionsSeeder.php`
- Test: `tests/Feature/Api/V1/ProductListings/ProductApiTest.php` (service/resource-level — tenant API HTTP tests 404 locally per `feedback_tenant_api_tests_404_locally`; assert via the controller methods or resource `->resolve()`)

**Interfaces:**
- Produces: `ProductListingResource` → `{ id, name, description, price, is_negotiable, is_available, status, category: {id,name}, business: {id, name, phone_primary, whatsapp_url}, images: [url...], primary_image_url, created_at }`. Envelope via existing `ApiResponse::success($data, $meta)` with `data.items` + `meta` for lists (see `reference_api_envelope`).
- `ProductController::index(Request)` — public, active only, honors `isPublicEnabled()` (404), filters `search`,`category_id`,`business_id`, `page_size` 5–50. `show(ProductListing)` — active only.

- [ ] **Step 1: Write the resource**

```php
<?php
// app/Http/Resources/ProductListingResource.php
namespace App\Http\Resources;

use App\Support\Phone\WhatsAppLink;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductListingResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $business = $this->businessListing;

        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'price' => $this->price !== null ? (float) $this->price : null,
            'is_negotiable' => (bool) $this->is_negotiable,
            'is_available' => (bool) $this->is_available,
            'status' => $this->status,
            'category' => $this->whenLoaded('category', fn () => $this->category ? [
                'id' => $this->category->id,
                'name' => $this->category->name_en,
            ] : null),
            'business' => $business ? [
                'id' => $business->id,
                'name' => $business->business_name,
                'phone_primary' => $business->phone_primary,
                'whatsapp_url' => WhatsAppLink::for($business->phone_primary),
            ] : null,
            'images' => $this->whenLoaded('images', fn () => $this->images->map(fn ($i) => $i->url)->all()),
            'primary_image_url' => $this->relationLoaded('primaryImage') && $this->primaryImage ? $this->primaryImage->url : null,
            'created_at' => optional($this->created_at)->toIso8601String(),
        ];
    }
}
```

- [ ] **Step 2: Write the failing test** (resource + controller, no HTTP)

```php
<?php
// tests/Feature/Api/V1/ProductListings/ProductApiTest.php
namespace Tests\Feature\Api\V1\ProductListings;

use App\Http\Controllers\Api\V1\ProductListings\ProductController;
use App\Models\BusinessListing;
use App\Models\ProductListing;
use Illuminate\Http\Request;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

class ProductApiTest extends TestCase
{
    use RefreshDatabase;
    use CreatesTenant;

    public function test_index_returns_only_active_items(): void
    {
        $business = BusinessListing::factory()->create();
        ProductListing::factory()->for($business)->active()->create(['name' => 'API Widget']);
        ProductListing::factory()->for($business)->pending()->create(['name' => 'Pending Widget']);

        $response = (new ProductController())->index(Request::create('/api/v1/products', 'GET'));
        $payload = $response->getData(true);

        $names = array_column($payload['data']['items'], 'name');
        $this->assertContains('API Widget', $names);
        $this->assertNotContains('Pending Widget', $names);
    }
}
```

- [ ] **Step 3: Run** `php artisan test --filter=ProductApiTest` — Expected: FAIL.

- [ ] **Step 4: Write the controller** (use the real `ApiResponse` helper — confirm its signature from `reference_api_envelope` / an existing controller like `BusinessDirectoryController`)

```php
<?php
// app/Http/Controllers/Api/V1/ProductListings/ProductController.php
namespace App\Http\Controllers\Api\V1\ProductListings;

use App\Http\Resources\ProductListingResource;
use App\Models\ProductListing;
use App\Services\ProductListings\ProductListingSettings;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProductController
{
    public function index(Request $request): JsonResponse
    {
        if (! ProductListingSettings::isPublicEnabled()) {
            abort(404);
        }

        $pageSize = (int) min(50, max(5, (int) $request->integer('page_size', 20)));

        $query = ProductListing::query()->active()
            ->with(['primaryImage', 'businessListing', 'category'])
            ->search($request->string('search'));

        if ($request->filled('category_id')) {
            $query->where('product_category_id', (int) $request->integer('category_id'));
        }
        if ($request->filled('business_id')) {
            $query->forBusiness((int) $request->integer('business_id'));
        }

        $page = $query->orderByDesc('approved_at')->orderByDesc('id')->paginate($pageSize);

        return ApiResponse::success(
            ['items' => ProductListingResource::collection($page->items())->resolve()],
            ['page' => $page->currentPage(), 'page_size' => $page->perPage(), 'total' => $page->total(), 'total_pages' => $page->lastPage()],
        );
    }

    public function show(ProductListing $product): JsonResponse
    {
        if (! ProductListingSettings::isPublicEnabled() || ! $product->isActive()) {
            abort(404);
        }

        $product->load(['images', 'businessListing', 'category']);

        return ApiResponse::success(['product' => (new ProductListingResource($product))->resolve()]);
    }
}
```

> Verify `App\Support\Api\ApiResponse::success($data, $meta = [])` FQCN/signature against an existing v1 controller; align the `use` import and call shape (per `reference_api_envelope`, lists use `data.items` + `meta`).

- [ ] **Step 5: Register routes** — in `routes/tenant-api.php`, in the public (no-auth) v1 area, mirroring the business_directory `prefix('businesses')` block:

```php
        // Product Listings — public discovery (module-gated; kill-switch in controller)
        Route::middleware('module:product_listings')->prefix('products')->group(function (): void {
            Route::get('/', [\App\Http\Controllers\Api\V1\ProductListings\ProductController::class, 'index'])->name('api.v1.products.index');
            Route::get('{product}', [\App\Http\Controllers\Api\V1\ProductListings\ProductController::class, 'show'])->whereNumber('product')->name('api.v1.products.show');
        });
```

- [ ] **Step 6: Update `ApiEndpointDescriptionsSeeder`** — add descriptions for `GET /api/v1/products` and `GET /api/v1/products/{id}` (copy the shape of the business-directory entries). REQUIRED in this commit (`feedback_api_tester_sync`).

- [ ] **Step 7: Run** `php artisan test --filter=ProductApiTest` — Expected: PASS. Live-curl `…/api/v1/products` on a real tenant host to confirm routing.

- [ ] **Step 8: Commit**

```bash
[ "$(git branch --show-current)" = "feature/product-listings" ] || { echo ABORT; exit 1; }
git add app/Http/Resources/ProductListingResource.php app/Http/Resources/ProductCategoryResource.php app/Http/Controllers/Api/V1/ProductListings/ProductController.php routes/tenant-api.php database/seeders/ApiEndpointDescriptionsSeeder.php tests/Feature/Api/V1/ProductListings/ProductApiTest.php
git commit -m "feat(product-listings): public browse API + resource"
```

---

## Task 15: Owner API (my products CRUD)

**Files:**
- Create: `app/Http/Controllers/Api/V1/ProductListings/MyProductController.php`
- Create: `app/Http/Requests/Api/V1/ProductListings/StoreProductRequest.php`, `UpdateProductRequest.php`
- Modify: `routes/tenant-api.php` (auth:sanctum block), `ApiEndpointDescriptionsSeeder`
- Test: `tests/Feature/Api/V1/ProductListings/MyProductControllerTest.php` (controller-level, resolving sanctum user manually)

**Interfaces:**
- Consumes `ProductListingService`, `ProductListingPolicy`.
- `index()` → caller's business products; `store(StoreProductRequest)` → `submit()`; `update(UpdateProductRequest, ProductListing)` → policy + `updateByOwner()`; `destroy(ProductListing)` → policy + delete. Resolves the caller's `active` `BusinessListing` from `$request->user('sanctum')`; 403 if none.

- [ ] **Step 1: Write the request classes** (use the base API request — confirm `App\Http\Requests\Api\BaseApiRequest`)

```php
<?php
// app/Http/Requests/Api/V1/ProductListings/StoreProductRequest.php
namespace App\Http\Requests\Api\V1\ProductListings;

use App\Http\Requests\Api\BaseApiRequest;

class StoreProductRequest extends BaseApiRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:5000'],
            'price' => ['nullable', 'numeric', 'min:0'],
            'is_negotiable' => ['boolean'],
            'is_available' => ['boolean'],
            'product_category_id' => ['nullable', 'integer', 'exists:product_categories,id'],
            'images' => ['array', 'max:6'],
            'images.*' => ['image', 'max:5120'],
        ];
    }
}
```

`UpdateProductRequest` is identical except `name` is `['sometimes','required','string','max:160']`.

- [ ] **Step 2: Write the failing controller test**

```php
<?php
// tests/Feature/Api/V1/ProductListings/MyProductControllerTest.php
namespace Tests\Feature\Api\V1\ProductListings;

use App\Http\Controllers\Api\V1\ProductListings\MyProductController;
use App\Http\Requests\Api\V1\ProductListings\StoreProductRequest;
use App\Models\BusinessListing;
use App\Models\ProductListing;
use App\Models\User;
use App\Services\ProductListings\ProductListingService;
use Illuminate\Http\Request;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

class MyProductControllerTest extends TestCase
{
    use RefreshDatabase;
    use CreatesTenant;

    public function test_store_creates_pending_product_for_callers_business(): void
    {
        $owner = User::factory()->create();
        BusinessListing::factory()->create(['user_id' => $owner->id]);

        $request = StoreProductRequest::create('/api/v1/me/products', 'POST', [
            'name' => 'API Created', 'price' => 99, 'is_available' => true,
        ]);
        $request->setUserResolver(fn () => $owner);
        $request->setContainer(app())->validateResolved();

        (new MyProductController())->store($request, app(ProductListingService::class));

        $this->assertDatabaseHas('product_listings', ['name' => 'API Created', 'status' => ProductListing::STATUS_PENDING]);
    }
}
```

- [ ] **Step 3: Run** `php artisan test --filter=MyProductControllerTest` — Expected: FAIL.

- [ ] **Step 4: Write the controller**

```php
<?php
// app/Http/Controllers/Api/V1/ProductListings/MyProductController.php
namespace App\Http\Controllers\Api\V1\ProductListings;

use App\Http\Requests\Api\V1\ProductListings\StoreProductRequest;
use App\Http\Requests\Api\V1\ProductListings\UpdateProductRequest;
use App\Http\Resources\ProductListingResource;
use App\Models\BusinessListing;
use App\Models\ProductListing;
use App\Services\ProductListings\ProductImageStore;
use App\Services\ProductListings\ProductListingService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MyProductController
{
    public function index(Request $request): JsonResponse
    {
        $business = $this->resolveBusiness($request);
        $items = ProductListing::query()->forBusiness($business->id)->with(['primaryImage', 'category'])->orderByDesc('id')->get();

        return ApiResponse::success(['items' => ProductListingResource::collection($items)->resolve()]);
    }

    public function store(StoreProductRequest $request, ProductListingService $service): JsonResponse
    {
        $business = $this->resolveBusiness($request);
        $product = $service->submit($business, $request->validated(), $request->file('images', []));

        return ApiResponse::success(['product' => (new ProductListingResource($product->load(['images', 'category'])))->resolve()]);
    }

    public function update(UpdateProductRequest $request, ProductListing $product, ProductListingService $service): JsonResponse
    {
        $this->authorizeOwner($request, $product);
        $product = $service->updateByOwner($product, $request->validated(), $request->file('images', []));

        return ApiResponse::success(['product' => (new ProductListingResource($product->load(['images', 'category'])))->resolve()]);
    }

    public function destroy(Request $request, ProductListing $product): JsonResponse
    {
        $this->authorizeOwner($request, $product);
        ProductImageStore::deleteAll($product);
        $product->images()->delete();
        $product->delete();

        return ApiResponse::success(['deleted' => true]);
    }

    private function resolveBusiness(Request $request): BusinessListing
    {
        $user = $request->user('sanctum') ?? $request->user();
        $business = $user ? BusinessListing::query()->where('user_id', $user->id)->active()->first() : null;
        abort_if($business === null, 403, 'No active business listing for this account.');

        return $business;
    }

    private function authorizeOwner(Request $request, ProductListing $product): void
    {
        $business = $this->resolveBusiness($request);
        abort_if($product->business_listing_id !== $business->id, 403);
    }
}
```

- [ ] **Step 5: Register routes** — in `routes/tenant-api.php`, inside the `auth:sanctum` section:

```php
        Route::middleware('module:product_listings')->prefix('me/products')->group(function (): void {
            Route::get('/', [\App\Http\Controllers\Api\V1\ProductListings\MyProductController::class, 'index'])->name('api.v1.me.products.index');
            Route::post('/', [\App\Http\Controllers\Api\V1\ProductListings\MyProductController::class, 'store'])->name('api.v1.me.products.store');
            Route::patch('{product}', [\App\Http\Controllers\Api\V1\ProductListings\MyProductController::class, 'update'])->whereNumber('product')->name('api.v1.me.products.update');
            Route::delete('{product}', [\App\Http\Controllers\Api\V1\ProductListings\MyProductController::class, 'destroy'])->whereNumber('product')->name('api.v1.me.products.destroy');
        });
```

- [ ] **Step 6: Update `ApiEndpointDescriptionsSeeder`** for the four `me/products` endpoints. Then run `php artisan test --filter=MyProductControllerTest` — Expected: PASS.

- [ ] **Step 7: Commit**

```bash
[ "$(git branch --show-current)" = "feature/product-listings" ] || { echo ABORT; exit 1; }
git add app/Http/Controllers/Api/V1/ProductListings/MyProductController.php app/Http/Requests/Api/V1/ProductListings/StoreProductRequest.php app/Http/Requests/Api/V1/ProductListings/UpdateProductRequest.php routes/tenant-api.php database/seeders/ApiEndpointDescriptionsSeeder.php tests/Feature/Api/V1/ProductListings/MyProductControllerTest.php
git commit -m "feat(product-listings): owner products API (CRUD)"
```

---

## Task 16: Chat additive — `product_listing_id` on messages

**Files:**
- Create: `database/migrations/tenant/2026_06_19_100500_add_product_listing_id_to_chat_messages_table.php`
- Modify: `app/Models/ChatMessage.php` (fillable + relation)
- Modify: `app/Services/Chat/ChatService.php` (`sendMessage` reads `product_listing_id`)
- Modify: `app/Http/Controllers/Api/V1/Chat/ChatMessageController.php` (additive serialization field)
- Test: `tests/Feature/Chat/ProductReferenceMessageTest.php`

**Interfaces:**
- Produces: a `ChatMessage` can carry a nullable `product_listing_id`; `ChatService::sendMessage(..., ['body'=>..., 'product_listing_id'=>$id])` persists it. Existing callers (no key) → `null`, unchanged.

- [ ] **Step 1: Write the failing test** (proves additive behavior + non-regression)

```php
<?php
// tests/Feature/Chat/ProductReferenceMessageTest.php
namespace Tests\Feature\Chat;

use App\Models\BusinessListing;
use App\Models\Chat;
use App\Models\ProductListing;
use App\Models\User;
use App\Services\Chat\ChatService;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

class ProductReferenceMessageTest extends TestCase
{
    use RefreshDatabase;
    use CreatesTenant;

    public function test_message_persists_product_reference(): void
    {
        $buyer = User::factory()->create();
        $seller = User::factory()->create();
        $product = ProductListing::factory()->for(BusinessListing::factory()->create(['user_id' => $seller->id]))->active()->create();

        $svc = app(ChatService::class);
        $chat = $svc->createDm('user', $buyer->id, 'user', $seller->id);
        $message = $svc->sendMessage($chat, 'user', $buyer->id, null, [
            'body' => "Interested in {$product->name}", 'product_listing_id' => $product->id,
        ]);

        $this->assertSame($product->id, $message->fresh()->product_listing_id);
    }

    public function test_ordinary_message_has_null_product_reference(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();
        $svc = app(ChatService::class);
        $chat = $svc->createDm('user', $a->id, 'user', $b->id);
        $message = $svc->sendMessage($chat, 'user', $a->id, null, ['body' => 'hello']);

        $this->assertNull($message->fresh()->product_listing_id);
    }
}
```

- [ ] **Step 2: Run** `php artisan test --filter=ProductReferenceMessageTest` — Expected: FAIL.

- [ ] **Step 3: Write the migration** (mirrors `attachment_file_id`)

```php
<?php
// database/migrations/tenant/2026_06_19_100500_add_product_listing_id_to_chat_messages_table.php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('chat_messages', function (Blueprint $table): void {
            $table->foreignId('product_listing_id')->nullable()->after('attachment_file_id')
                ->constrained('product_listings')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('chat_messages', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('product_listing_id');
        });
    }
};
```

- [ ] **Step 4: Modify `ChatMessage`** — add `'product_listing_id'` to `$fillable` (after `'reply_to_message_id'`) and add the relation:

```php
    public function productListing(): BelongsTo
    {
        return $this->belongsTo(ProductListing::class, 'product_listing_id');
    }
```

- [ ] **Step 5: Modify `ChatService::sendMessage`** — add one line to the `$chat->messages()->create([...])` array (after `reply_to_message_id`):

```php
                'product_listing_id' => $payload['product_listing_id'] ?? null,
```

- [ ] **Step 6: Modify the message API serialization** — in `app/Http/Controllers/Api/V1/Chat/ChatMessageController.php`, locate where a message is transformed to array (next to where `attachment` is exposed) and add, mirroring the attachment pattern, a `product` block when `product_listing_id` is set:

```php
            'product_listing_id' => $message->product_listing_id,
            'product' => $message->product_listing_id && $message->productListing ? [
                'id' => $message->productListing->id,
                'name' => $message->productListing->name,
                'price' => $message->productListing->price !== null ? (float) $message->productListing->price : null,
                'primary_image_url' => optional($message->productListing->primaryImage)->url,
            ] : null,
```

> Eager-load `productListing.primaryImage` wherever messages are loaded for this transform (mirror how `attachment` is eager-loaded), to avoid N+1.

- [ ] **Step 7: Run** `php artisan test --filter=ProductReferenceMessageTest` — Expected: PASS.

- [ ] **Step 8: Regression gate — run the full existing chat suite**

Run: `php artisan test --filter=Chat`
Expected: PASS (all pre-existing chat tests still green — the column is nullable and the payload key optional).

- [ ] **Step 9: Commit**

```bash
[ "$(git branch --show-current)" = "feature/product-listings" ] || { echo ABORT; exit 1; }
git add database/migrations/tenant/2026_06_19_100500_add_product_listing_id_to_chat_messages_table.php app/Models/ChatMessage.php app/Services/Chat/ChatService.php app/Http/Controllers/Api/V1/Chat/ChatMessageController.php tests/Feature/Chat/ProductReferenceMessageTest.php
git commit -m "feat(product-listings): additive product reference on chat messages"
```

---

## Task 17: Enquiry endpoint + push enrichment

**Files:**
- Create: `app/Http/Controllers/Api/V1/ProductListings/ProductEnquiryController.php`
- Modify: `routes/tenant-api.php` (auth:sanctum), `ApiEndpointDescriptionsSeeder`
- Modify: `app/Services/Chat/ChatPushNotifier.php` (`buildDataPayload` enrichment)
- Test: `tests/Feature/Api/V1/ProductListings/ProductEnquiryTest.php`, `tests/Unit/Services/Chat/ChatPushPayloadTest.php`

**Interfaces:**
- Consumes `ChatService`, `ProductListing`.
- `ProductEnquiryController::store(Request, ProductListing)` — buyer (sanctum user) opens/reuses the DM with the seller (`product.businessListing.user_id`), posts a message with `product_listing_id` + a default body; returns `{ chat_id, message_id }`. 422 if buyer is the seller; 404 if product not active.

- [ ] **Step 1: Write the failing enquiry test** (controller-level)

```php
<?php
// tests/Feature/Api/V1/ProductListings/ProductEnquiryTest.php
namespace Tests\Feature\Api\V1\ProductListings;

use App\Http\Controllers\Api\V1\ProductListings\ProductEnquiryController;
use App\Models\BusinessListing;
use App\Models\ProductListing;
use App\Models\User;
use App\Services\Chat\ChatService;
use Illuminate\Http\Request;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

class ProductEnquiryTest extends TestCase
{
    use RefreshDatabase;
    use CreatesTenant;

    public function test_enquiry_creates_dm_with_product_reference_message(): void
    {
        $buyer = User::factory()->create();
        $seller = User::factory()->create();
        $product = ProductListing::factory()->for(BusinessListing::factory()->create(['user_id' => $seller->id]))->active()->create(['name' => 'Mug']);

        $request = Request::create("/api/v1/products/{$product->id}/enquiry", 'POST');
        $request->setUserResolver(fn () => $buyer);

        $response = (new ProductEnquiryController())->store($request, $product, app(ChatService::class));
        $data = $response->getData(true);

        $this->assertArrayHasKey('chat_id', $data['data']);
        $this->assertDatabaseHas('chat_messages', [
            'id' => $data['data']['message_id'], 'product_listing_id' => $product->id,
        ]);
    }

    public function test_buyer_cannot_enquire_own_product(): void
    {
        $seller = User::factory()->create();
        $product = ProductListing::factory()->for(BusinessListing::factory()->create(['user_id' => $seller->id]))->active()->create();

        $request = Request::create("/api/v1/products/{$product->id}/enquiry", 'POST');
        $request->setUserResolver(fn () => $seller);

        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        (new ProductEnquiryController())->store($request, $product, app(ChatService::class));
    }
}
```

- [ ] **Step 2: Run** `php artisan test --filter=ProductEnquiryTest` — Expected: FAIL.

- [ ] **Step 3: Write the controller**

```php
<?php
// app/Http/Controllers/Api/V1/ProductListings/ProductEnquiryController.php
namespace App\Http\Controllers\Api\V1\ProductListings;

use App\Models\ProductListing;
use App\Services\Chat\ChatService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProductEnquiryController
{
    public function store(Request $request, ProductListing $product, ChatService $chatService): JsonResponse
    {
        abort_unless($product->isActive(), 404);

        $buyer = $request->user('sanctum') ?? $request->user();
        abort_if($buyer === null, 401);

        $sellerUserId = $product->businessListing->user_id;
        abort_if($buyer->id === $sellerUserId, 422, 'You cannot enquire about your own product.');

        $chat = $chatService->createDm('user', $buyer->id, 'user', $sellerUserId);
        $message = $chatService->sendMessage($chat, 'user', $buyer->id, null, [
            'body' => __('I am interested in :name.', ['name' => $product->name]),
            'product_listing_id' => $product->id,
        ]);

        return ApiResponse::success(['chat_id' => $chat->id, 'message_id' => $message->id]);
    }
}
```

- [ ] **Step 4: Register the route** — in `routes/tenant-api.php`, in the `auth:sanctum` section:

```php
        Route::middleware('module:product_listings')->group(function (): void {
            Route::post('products/{product}/enquiry', [\App\Http\Controllers\Api\V1\ProductListings\ProductEnquiryController::class, 'store'])
                ->whereNumber('product')->name('api.v1.products.enquiry');
        });
```

- [ ] **Step 5: Write the push-payload enrichment test**

```php
<?php
// tests/Unit/Services/Chat/ChatPushPayloadTest.php
namespace Tests\Unit\Services\Chat;

use App\Models\BusinessListing;
use App\Models\Chat;
use App\Models\ChatMessage;
use App\Models\ProductListing;
use App\Services\Chat\ChatPushNotifier;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

class ChatPushPayloadTest extends TestCase
{
    use RefreshDatabase;
    use CreatesTenant;

    public function test_payload_includes_product_fields_when_referenced(): void
    {
        $product = ProductListing::factory()->for(BusinessListing::factory())->active()->create(['name' => 'Mug']);
        $chat = Chat::factory()->create(['type' => 'dm']); // adjust to real Chat factory/creation
        $message = ChatMessage::create([
            'chat_id' => $chat->id, 'sender_type' => 'user', 'sender_user_id' => 1,
            'body' => 'hi', 'product_listing_id' => $product->id,
        ]);

        $payload = (new \ReflectionMethod(ChatPushNotifier::class, 'buildDataPayload'))
            ->invoke(app(ChatPushNotifier::class), $chat, $message->load('productListing'));

        $this->assertSame((string) $product->id, $payload['product_id']);
        $this->assertSame('Mug', $payload['product_name']);
    }
}
```

> If there's no `Chat` factory, construct the chat via `ChatService::createDm` as in Task 16's test and fetch a real message.

- [ ] **Step 6: Run** `php artisan test --filter=ChatPushPayloadTest` — Expected: FAIL.

- [ ] **Step 7: Enrich `ChatPushNotifier::buildDataPayload`** — at the end of the returned array (before the closing `];`), append additively (all values stringified, FCM requirement):

```php
            'product_id' => $message->product_listing_id ? (string) $message->product_listing_id : '',
            'product_name' => $message->product_listing_id && $message->productListing ? (string) $message->productListing->name : '',
            'product_image_url' => $message->product_listing_id && $message->productListing && $message->productListing->primaryImage
                ? (string) $message->productListing->primaryImage->url : '',
```

> Ensure `NotifyChatMessageJob` eager-loads `productListing.primaryImage` (it currently loads `chat`); add `->with(['chat', 'productListing.primaryImage'])` so the payload builder doesn't lazy-load in a queued job.

- [ ] **Step 8: Run** `php artisan test --filter=ChatPushPayloadTest` and `--filter=ProductEnquiryTest` — Expected: PASS. Then run `php artisan test --filter=Chat` again — Expected: still green.

- [ ] **Step 9: Commit**

```bash
[ "$(git branch --show-current)" = "feature/product-listings" ] || { echo ABORT; exit 1; }
git add app/Http/Controllers/Api/V1/ProductListings/ProductEnquiryController.php app/Services/Chat/ChatPushNotifier.php app/Jobs/Chat/NotifyChatMessageJob.php routes/tenant-api.php database/seeders/ApiEndpointDescriptionsSeeder.php tests/Feature/Api/V1/ProductListings/ProductEnquiryTest.php tests/Unit/Services/Chat/ChatPushPayloadTest.php
git commit -m "feat(product-listings): product enquiry endpoint + chat push enrichment"
```

---

## Final verification (before requesting review)

- [ ] **Full module suite green:** `php artisan test --filter=ProductListing` and `--filter=ProductListings` (models, service, policy, admin, owner, public, API, enquiry).
- [ ] **Chat regression green:** `php artisan test --filter=Chat`.
- [ ] **Migrations apply cleanly** on a fresh tenant DB (`php artisan tenants:migrate --tenants=<local>`); install the module locally and confirm permissions + default categories seed and the nav group appears.
- [ ] **Browser-verify** (per `reference_livewire_fullpage_testing_gap` + `reference_public_pages_no_alpine`): owner `/you/products` create/edit/upload; public `/products` + `/products/{id}` Call/WhatsApp; admin queue approve/reject/unlist/relist.
- [ ] **Adversarial review gate** (`superpowers:requesting-code-review`) on the full diff before any merge — green tests alone are not the gate.
- [ ] **Do NOT deploy.** Stop at the merge/deploy gate and ask (per `feedback_never_deploy_without_asking`). Remember `ModuleSectorSeeder` + `deploy.sh` per-tenant permission re-seed must run on deploy (`reference_new_module_rollout_steps`).
