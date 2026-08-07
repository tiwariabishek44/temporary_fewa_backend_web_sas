<?php

namespace Tests\Feature\Medicines\Market;

use App\Models\AdminUser;
use App\Models\BusinessCategory;
use App\Models\BusinessListing;
use App\Models\NcdaBusinessCategory;
use App\Models\NcdaBusinessListing;
use App\Models\User;
use App\Services\Medicines\CapabilityResolver;
use App\Services\Medicines\CommunicationResolver;
use App\Services\Medicines\MarketBusinessResolver;
use App\Services\Medicines\MedicineCatalogSettings;
use App\Services\Medicines\TradeCategoryService;
use App\Support\Availability\BusinessRef;
use App\Support\Settings\Settings;
use Illuminate\Support\Str;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Shared rig for the Medicine Catalog v2 market layer (§6/§7).
 *
 * The single most important thing these tests must prove is that every claim path
 * works on the **NCDA FORK** (`ncda_business_listings` / `ncda_business_categories`),
 * not merely on the generic tables — because NCDA is the ONLY tenant that gets the
 * medicines module, and code that hardcodes `business_listings` would pass a naive
 * test suite while doing nothing whatsoever in production.
 *
 * So `ncdaBusiness()` is the DEFAULT helper here, and `genericBusiness()` exists
 * only to prove the adapter keeps the two apart.
 */
abstract class MarketTestCase extends TestCase
{
    use RefreshDatabase;

    protected function capabilities(): CapabilityResolver
    {
        return app(CapabilityResolver::class);
    }

    protected function communication(): CommunicationResolver
    {
        return app(CommunicationResolver::class);
    }

    protected function businesses(): MarketBusinessResolver
    {
        return app(MarketBusinessResolver::class);
    }

    protected function tradeCategories(): TradeCategoryService
    {
        return app(TradeCategoryService::class);
    }

    /** Seed the five system trade-role categories into the NCDA fork. */
    protected function seedNcdaTradeRoles(): void
    {
        $this->tradeCategories()->seedFor('ncda_business_listings');
    }

    protected function admin(): AdminUser
    {
        return AdminUser::factory()->create();
    }

    /**
     * A user who is explicitly NOT a member (§6.2: any registered user may own a
     * business listing — membership is not required).
     */
    protected function nonMemberUser(): User
    {
        return User::factory()->create(['is_member' => false]);
    }

    /**
     * An ACTIVE listing in the NCDA FORK, in the given trade-role category,
     * resolved back through the source adapter — i.e. exactly the object the
     * production code path would get.
     */
    protected function ncdaBusiness(string $categorySlug, ?User $user = null, string $status = 'active'): BusinessRef
    {
        $user ??= $this->nonMemberUser();

        $category = NcdaBusinessCategory::query()->where('slug', $categorySlug)->first();

        if ($category === null) {
            $category = NcdaBusinessCategory::factory()->create([
                'slug' => $categorySlug,
                'name_en' => Str::headline($categorySlug),
                'name_ne' => Str::headline($categorySlug),
            ]);
        }

        NcdaBusinessListing::factory()->create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'status' => $status,
            'province_id' => null,
            'district_id' => null,
            'local_level_id' => null,
        ]);

        // Deliberately resolve through the RESOLVER rather than returning a
        // hand-built BusinessRef: a test that constructs the ref itself would
        // pass even if the adapter were broken.
        $ref = $this->businesses()->forUser($user->id);

        if ($status === 'active') {
            $this->assertNotNull($ref, 'NCDA listing did not resolve through the business-source adapter');
            $this->assertSame('ncda_business_listings', $ref->source);
        }

        return $ref ?? $this->refFor($user->id, 'ncda_business_listings');
    }

    /** An ACTIVE listing in the GENERIC directory — used to prove the two do not bleed. */
    protected function genericBusiness(string $categorySlug, ?User $user = null): BusinessRef
    {
        $user ??= $this->nonMemberUser();

        $category = BusinessCategory::query()->where('slug', $categorySlug)->first()
            ?? BusinessCategory::factory()->create([
                'slug' => $categorySlug,
                'name_en' => Str::headline($categorySlug),
                'name_ne' => Str::headline($categorySlug),
            ]);

        BusinessListing::factory()->create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'status' => 'active',
            'province_id' => null,
            'district_id' => null,
            'local_level_id' => null,
        ]);

        return app(\App\Support\Availability\BusinessSourceResolver::class)
            ->for('business_listings')
            ->forUser($user->id);
    }

    /** Resolve a listing that may be non-active (forUser only returns active ones). */
    private function refFor(int $userId, string $source): BusinessRef
    {
        $id = $source === 'ncda_business_listings'
            ? NcdaBusinessListing::query()->where('user_id', $userId)->value('id')
            : BusinessListing::query()->where('user_id', $userId)->value('id');

        $ref = app(\App\Support\Availability\BusinessSourceResolver::class)
            ->for($source)
            ->find((int) $id);

        $this->assertNotNull($ref);

        return $ref;
    }

    /**
     * Point the capability matrix at an explicit truth table, so a test asserts
     * against what IT configured rather than against whatever the defaults happen
     * to be today.
     *
     * The writer (MedicineCatalogSettings::saveCapabilities) drops any slug that is
     * not a grantable category at write time, consulting the per-request category
     * memo. A test that creates a category and then grants it in the SAME method
     * must refresh that memo first — otherwise the writer answers from the set it
     * read before the category existed. In production this never bites: category
     * creation and settings-save are separate requests, each with a fresh memo.
     *
     * @param  array<string, array<string, bool>>  $matrix
     */
    protected function setCapabilities(array $matrix): void
    {
        MedicineCatalogSettings::flushCategoryCache();
        $this->capabilities()->setMatrix($matrix);
        Settings::flushCache();
    }

    /** @param  array<string, string>  $claimsByCategory */
    protected function setModeration(string $brandSubmissions, array $claimsByCategory): void
    {
        MedicineCatalogSettings::flushCategoryCache();
        $this->capabilities()->setModeration($brandSubmissions, $claimsByCategory);
        Settings::flushCache();
    }
}
