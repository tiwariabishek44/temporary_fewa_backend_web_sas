<?php

namespace Tests\Feature\Medicines\Market;

use App\Models\BusinessCategory;
use App\Models\NcdaBusinessCategory;
use App\Models\NcdaBusinessListing;
use App\Services\Medicines\Exceptions\SystemCategoryException;
use App\Services\NcdaBusinessDirectory\SeedDefaultCategories;
use App\Support\Medicines\TradeRole;
use PHPUnit\Framework\Attributes\Test;

/**
 * §6.1 — trade roles ride on the EXISTING business-category table and the
 * EXISTING single category_id FK. No pivot, no role table.
 *
 * Spec §14: "fixed categories cannot be deleted; deleting an optional category
 * reassigns to Others."
 */
class TradeCategoryTest extends MarketTestCase
{
    private const SOURCE = 'ncda_business_listings';

    #[Test]
    public function seeding_creates_the_four_fixed_roles_plus_others_all_marked_system(): void
    {
        $this->seedNcdaTradeRoles();

        foreach (TradeRole::system() as $slug) {
            $category = NcdaBusinessCategory::query()->where('slug', $slug)->first();

            $this->assertNotNull($category, "missing system category: {$slug}");
            $this->assertTrue($category->isSystem(), "{$slug} must be is_system");
        }

        $this->assertCount(4, TradeRole::fixed());
    }

    #[Test]
    public function seeding_is_idempotent(): void
    {
        $this->seedNcdaTradeRoles();
        $this->seedNcdaTradeRoles();
        $this->seedNcdaTradeRoles();

        $this->assertSame(5, NcdaBusinessCategory::query()->where('is_system', true)->count());
    }

    /**
     * THE reconciliation requirement. The old seeder plants `retail` / `suppliers`
     * / `manufacturer`. Those rows must be RENAMED IN PLACE onto the fixed slugs —
     * NOT replaced — so that every listing already pointing at them keeps its
     * category_id and nothing is orphaned.
     */
    #[Test]
    public function legacy_categories_are_renamed_in_place_without_orphaning_listings(): void
    {
        // The world as it exists today, before this feature.
        app(SeedDefaultCategories::class)->run();

        $retail = NcdaBusinessCategory::query()->where('slug', 'retail')->firstOrFail();
        $suppliers = NcdaBusinessCategory::query()->where('slug', 'suppliers')->firstOrFail();

        $shop = NcdaBusinessListing::factory()->create([
            'user_id' => $this->nonMemberUser()->id,
            'category_id' => $retail->id,
            'province_id' => null, 'district_id' => null, 'local_level_id' => null,
        ]);
        $depot = NcdaBusinessListing::factory()->create([
            'user_id' => $this->nonMemberUser()->id,
            'category_id' => $suppliers->id,
            'province_id' => null, 'district_id' => null, 'local_level_id' => null,
        ]);

        $this->seedNcdaTradeRoles();

        // Same primary keys — the rows were renamed, not replaced.
        $this->assertSame($retail->id, NcdaBusinessCategory::query()->where('slug', TradeRole::RETAILER)->value('id'));
        $this->assertSame($suppliers->id, NcdaBusinessCategory::query()->where('slug', TradeRole::WHOLESALER)->value('id'));

        // The old slugs are gone…
        $this->assertNull(NcdaBusinessCategory::query()->where('slug', 'retail')->first());
        $this->assertNull(NcdaBusinessCategory::query()->where('slug', 'suppliers')->first());

        // …and NO listing was orphaned: both still point at their (renamed) row,
        // which now carries the correct trade role.
        $shop->refresh();
        $depot->refresh();
        $this->assertSame($retail->id, $shop->category_id);
        $this->assertSame($suppliers->id, $depot->category_id);

        $this->assertSame(TradeRole::RETAILER, $this->businesses()->forUser($shop->user_id)->categorySlug);
        $this->assertSame(TradeRole::WHOLESALER, $this->businesses()->forUser($depot->user_id)->categorySlug);
    }

    #[Test]
    public function the_import_commands_name_based_categories_are_also_reconciled(): void
    {
        // ImportWholesalePharmaciesCommand created these BY NAME, not by slug.
        NcdaBusinessCategory::factory()->create([
            'slug' => 'wholesale', 'name_en' => 'Wholesale', 'name_ne' => 'थोक',
        ]);

        $this->seedNcdaTradeRoles();

        $this->assertNotNull(NcdaBusinessCategory::query()->where('slug', TradeRole::WHOLESALER)->first());
        $this->assertNull(NcdaBusinessCategory::query()->where('slug', 'wholesale')->first());
    }

    /** Spec §14: "fixed categories cannot be deleted". Guarded in the SERVICE… */
    #[Test]
    public function the_service_refuses_to_delete_a_fixed_role(): void
    {
        $this->seedNcdaTradeRoles();
        $retailer = NcdaBusinessCategory::query()->where('slug', TradeRole::RETAILER)->firstOrFail();

        $this->expectException(SystemCategoryException::class);

        $this->tradeCategories()->delete($retailer, self::SOURCE);
    }

    /** …AND in the MODEL, so no code path can slip past it. */
    #[Test]
    public function the_model_itself_refuses_to_delete_a_fixed_role(): void
    {
        $this->seedNcdaTradeRoles();
        $others = NcdaBusinessCategory::query()->where('slug', TradeRole::OTHERS)->firstOrFail();

        $this->expectException(SystemCategoryException::class);

        // Straight to the model — bypassing the service entirely.
        $others->delete();
    }

    #[Test]
    public function the_fixed_roles_survive_a_delete_attempt(): void
    {
        $this->seedNcdaTradeRoles();
        $manufacturer = NcdaBusinessCategory::query()->where('slug', TradeRole::MANUFACTURER)->firstOrFail();

        try {
            $manufacturer->delete();
        } catch (SystemCategoryException) {
            // expected
        }

        $this->assertNotNull(NcdaBusinessCategory::query()->where('slug', TradeRole::MANUFACTURER)->first());
    }

    /** Spec §14: "deleting an optional category reassigns to Others". */
    #[Test]
    public function deleting_an_optional_category_reassigns_its_listings_to_others(): void
    {
        $this->seedNcdaTradeRoles();

        $courier = NcdaBusinessCategory::factory()->create([
            'slug' => 'courier', 'name_en' => 'Courier', 'name_ne' => 'कुरियर',
        ]);
        $this->assertFalse($courier->isSystem());

        $listing = NcdaBusinessListing::factory()->create([
            'user_id' => $this->nonMemberUser()->id,
            'category_id' => $courier->id,
            'province_id' => null, 'district_id' => null, 'local_level_id' => null,
        ]);

        $reassigned = $this->tradeCategories()->delete($courier, self::SOURCE);

        $this->assertSame(1, $reassigned);
        $this->assertNull(NcdaBusinessCategory::query()->where('slug', 'courier')->first());

        $others = NcdaBusinessCategory::query()->where('slug', TradeRole::OTHERS)->firstOrFail();

        // Reassigned, NOT nulled — the whole point of the Others fallback.
        $listing->refresh();
        $this->assertSame($others->id, $listing->category_id);
        $this->assertNotNull($listing->category_id);
    }

    #[Test]
    public function an_optional_category_with_no_listings_deletes_cleanly(): void
    {
        $this->seedNcdaTradeRoles();
        $courier = NcdaBusinessCategory::factory()->create(['slug' => 'courier']);

        $reassigned = $this->tradeCategories()->delete($courier, self::SOURCE);

        $this->assertSame(0, $reassigned);
        $this->assertNull(NcdaBusinessCategory::query()->where('slug', 'courier')->first());
    }

    /**
     * NON-REGRESSION for every other tenant: on a directory where the trade roles
     * were never seeded there is no Others fallback, and deletion must behave
     * exactly as it does today — refuse while listings still reference it.
     */
    #[Test]
    public function without_an_others_fallback_deletion_still_refuses_to_orphan_listings(): void
    {
        // NOTE: no seedNcdaTradeRoles() — this is a tenant WITHOUT the medicines module.
        $category = NcdaBusinessCategory::factory()->create(['slug' => 'grocers']);

        NcdaBusinessListing::factory()->create([
            'user_id' => $this->nonMemberUser()->id,
            'category_id' => $category->id,
            'province_id' => null, 'district_id' => null, 'local_level_id' => null,
        ]);

        $this->assertNull($this->tradeCategories()->others(self::SOURCE));

        $this->expectException(SystemCategoryException::class);
        $this->tradeCategories()->delete($category, self::SOURCE);
    }

    /**
     * NON-REGRESSION for every other tenant, part two — and the subtler half.
     *
     * The Others fallback is matched on `is_system`, NOT on the slug alone. Any
     * tenant's admin may have created a category literally called "Others" in their
     * directory years ago; matching by slug would silently enrol that row as a
     * reassignment target, flipping delete() from "refuse while listings reference
     * it" (today's behaviour, and what the component's docblock promises) to
     * "reassign everything and delete" — on a tenant that never asked for the
     * medicines module.
     */
    #[Test]
    public function an_admin_created_others_category_is_not_a_fallback_on_a_tenant_without_the_module(): void
    {
        // NOTE: no seedNcdaTradeRoles() — no medicines module, no is_system rows.
        $adminsOwnOthers = NcdaBusinessCategory::factory()->create([
            'slug' => TradeRole::OTHERS,
            'name_en' => 'Others',
        ]);

        $category = NcdaBusinessCategory::factory()->create(['slug' => 'grocers']);
        $listing = NcdaBusinessListing::factory()->create([
            'user_id' => $this->nonMemberUser()->id,
            'category_id' => $category->id,
            'province_id' => null, 'district_id' => null, 'local_level_id' => null,
        ]);

        $this->assertNull(
            $this->tradeCategories()->others(self::SOURCE),
            'a category an admin happened to name "Others" is NOT the system fallback',
        );

        try {
            $this->tradeCategories()->delete($category, self::SOURCE);
            $this->fail('deleting a populated category must still be refused on a tenant without the module');
        } catch (SystemCategoryException) {
            // expected — exactly today's behaviour.
        }

        $this->assertNotNull($category->fresh(), 'the populated category must survive');
        $this->assertSame(
            $category->id,
            $listing->fresh()->category_id,
            'the listing must NOT have been silently reassigned to the admin\'s own "Others"',
        );
        $this->assertNotNull($adminsOwnOthers->fresh());
    }

    #[Test]
    public function a_deactivated_system_role_is_not_resurrected_by_reseeding(): void
    {
        $this->seedNcdaTradeRoles();

        $importer = NcdaBusinessCategory::query()->where('slug', TradeRole::IMPORTER)->firstOrFail();
        $importer->update(['is_active' => false]);

        $this->seedNcdaTradeRoles();

        $this->assertFalse(
            NcdaBusinessCategory::query()->where('slug', TradeRole::IMPORTER)->firstOrFail()->is_active,
            'reseeding must not silently reactivate a role the admin turned off',
        );
    }

    /**
     * The generic directory is NOT touched by NCDA's trade-role seeding. This is
     * the guard against regressing the live `business_directory` module that other
     * tenants run — seeding the fork must never plant pharmaceutical trade roles
     * in somebody else's directory.
     *
     * Asserts the INVARIANT (no trade roles, no system rows in the generic table)
     * rather than "the generic table is empty": the directory suites initialize
     * tenancy and can leak rows past RefreshDatabase's transaction, so an
     * empty-table assertion would be testing the run order, not the behaviour.
     */
    #[Test]
    public function seeding_the_fork_leaves_the_generic_directory_untouched(): void
    {
        $this->seedNcdaTradeRoles();

        $this->assertSame(
            0,
            BusinessCategory::query()->where('is_system', true)->count(),
            'NCDA trade-role seeding must not create system categories in the generic directory',
        );

        $this->assertSame(
            0,
            BusinessCategory::query()->whereIn('slug', TradeRole::system())->count(),
            'NCDA trade-role slugs must not appear in the generic directory',
        );
    }
}
