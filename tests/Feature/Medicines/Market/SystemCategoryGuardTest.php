<?php

namespace Tests\Feature\Medicines\Market;

use App\Models\NcdaBusinessCategory;
use App\Services\Medicines\Exceptions\SystemCategoryException;
use App\Support\Medicines\MedicineCapability;
use App\Support\Medicines\TradeRole;
use PHPUnit\Framework\Attributes\Test;

/**
 * §6.1 — the fixed trade roles are FIXED. Two guards, both at the MODEL level so
 * they hold for every call site (admin panel, console command, seeder, service,
 * tinker):
 *
 *   1. `is_system` rows cannot be DELETED.        (already covered by TradeCategoryTest)
 *   2. `is_system` rows cannot be RE-SLUGGED.     (this file)
 *   3. `is_system` cannot be MASS-ASSIGNED off.   (this file)
 *
 * The slug is not cosmetic: it is the ROW KEY of every matrix in Settings (§7.1
 * capabilities, §7.2 moderation, §7.4 communication). A slug that drifts revokes
 * every capability of every business holding that role — silently, at the next
 * read — and then `medicines:sync-trade-roles` (firstOrNew(['slug' => …])) creates
 * a DUPLICATE category and strands every listing on the drifted one.
 */
class SystemCategoryGuardTest extends MarketTestCase
{
    private const SOURCE = 'ncda_business_listings';

    /**
     * THE REPRO. Renaming "Manufacturer" → "Manufacturers (Pharma)" used to re-slug
     * the row to `manufacturers-pharma`, at which point the capability matrix no
     * longer had a row for the business's category and every capability — including
     * `claim_company` — flipped to false.
     */
    #[Test]
    public function renaming_a_fixed_trade_role_keeps_its_slug_and_all_its_capabilities(): void
    {
        $this->seedNcdaTradeRoles();

        $business = $this->ncdaBusiness(TradeRole::MANUFACTURER);

        // Baseline: the §7.1 defaults give a Manufacturer these.
        $this->assertTrue($this->capabilities()->allows($business, MedicineCapability::CLAIM_COMPANY));
        $this->assertTrue($this->capabilities()->allows($business, MedicineCapability::SUBMIT_MEDICINES));

        $category = NcdaBusinessCategory::query()->where('slug', TradeRole::MANUFACTURER)->firstOrFail();

        // The admin renames the DISPLAY NAME — a legitimate action — and, as
        // CategoriesIndex::save() did, recomputes the slug from it.
        $category->fill([
            'name' => ['en' => 'Manufacturers (Pharma)', 'ne' => 'उत्पादक (फार्मा)'],
            'slug' => 'manufacturers-pharma',
        ])->save();

        $category->refresh();

        $this->assertSame(
            TradeRole::MANUFACTURER,
            $category->slug,
            'the slug of a fixed trade role must be frozen — the capability matrix is keyed by it',
        );

        // The rename itself must still have landed. Freezing the slug is not
        // "refuse the edit"; an admin may absolutely call the role something else.
        $this->assertSame('Manufacturers (Pharma)', $category->name_en);

        // And the business still holds everything it held before the rename.
        $after = $this->businesses()->find(self::SOURCE, $business->id);

        $this->assertTrue($this->capabilities()->allows($after, MedicineCapability::CLAIM_COMPANY));
        $this->assertTrue($this->capabilities()->allows($after, MedicineCapability::SUBMIT_MEDICINES));
    }

    /**
     * The guard lives on the MODEL, so a direct write from anywhere is refused too —
     * not merely the two Livewire components we happen to know about today.
     * (SlugGenerator::generate() collides against LISTING slugs, not category slugs,
     * so a role could re-slug itself to `retailer-2` without anyone touching name_en.)
     */
    #[Test]
    public function no_call_site_can_re_slug_a_fixed_trade_role(): void
    {
        $this->seedNcdaTradeRoles();

        $category = NcdaBusinessCategory::query()->where('slug', TradeRole::RETAILER)->firstOrFail();

        $category->slug = 'retailer-2';
        $category->save();

        $this->assertSame(TradeRole::RETAILER, $category->fresh()->slug);

        // The mass-assignment route is closed as well.
        $category->update(['slug' => 'shop-keepers']);

        $this->assertSame(TradeRole::RETAILER, $category->fresh()->slug);
    }

    /** `others` is is_system too — and it is the reassignment target, so it matters most. */
    #[Test]
    public function the_others_fallback_slug_is_frozen_as_well(): void
    {
        $this->seedNcdaTradeRoles();

        $others = NcdaBusinessCategory::query()->where('slug', TradeRole::OTHERS)->firstOrFail();
        $others->update(['name_en' => 'Miscellaneous', 'slug' => 'miscellaneous']);

        $others->refresh();

        $this->assertSame(TradeRole::OTHERS, $others->slug);
        $this->assertSame('Miscellaneous', $others->name_en);

        // Still resolvable as THE fallback — a drifted slug would have made
        // TradeCategoryService::others() return null and deletion start refusing.
        $this->assertNotNull($this->tradeCategories()->others(self::SOURCE));
    }

    /**
     * A drifted slug also breaks the SEEDER: firstOrNew(['slug' => 'manufacturer'])
     * would no longer find the renamed row and would create a second one, stranding
     * every listing on the drifted category.
     */
    #[Test]
    public function re_seeding_after_a_rename_does_not_create_a_duplicate_role(): void
    {
        $this->seedNcdaTradeRoles();

        $category = NcdaBusinessCategory::query()->where('slug', TradeRole::MANUFACTURER)->firstOrFail();
        $category->fill(['name' => ['en' => 'Pharma Producers', 'ne' => 'उत्पादक']])->save();
        $category->update(['slug' => 'pharma-producers']);

        $this->seedNcdaTradeRoles();

        $this->assertSame(
            5,
            NcdaBusinessCategory::query()->where('is_system', true)->count(),
            'a re-slugged role would make sync-trade-roles create a duplicate row',
        );
        $this->assertSame(
            1,
            NcdaBusinessCategory::query()->where('slug', TradeRole::MANUFACTURER)->count(),
        );
    }

    /**
     * `is_system` is the ONLY backstop on both guards, so it must not be reachable
     * from a mass-assignment payload — one `update(['is_system' => false])` anywhere
     * would disarm the delete guard AND the slug freeze at once.
     */
    #[Test]
    public function is_system_cannot_be_mass_assigned_away(): void
    {
        $this->seedNcdaTradeRoles();

        $category = NcdaBusinessCategory::query()->where('slug', TradeRole::IMPORTER)->firstOrFail();

        $category->update(['is_system' => false, 'name_en' => 'Importers']);

        $this->assertTrue($category->fresh()->isSystem(), 'is_system must not be mass-assignable');

        // …so the delete guard is still armed.
        $this->expectException(SystemCategoryException::class);
        $category->fresh()->delete();
    }

    /**
     * Non-system categories are completely unaffected: an ordinary admin-added
     * category still re-slugs on rename, exactly as it does today on every tenant.
     * This is the non-regression half of the guard.
     */
    #[Test]
    public function an_ordinary_category_still_re_slugs_freely(): void
    {
        $category = NcdaBusinessCategory::factory()->create([
            'slug' => 'courier',
            'name_en' => 'Courier',
            'name_ne' => 'कुरियर',
        ]);

        $category->update(['slug' => 'courier-services', 'name_en' => 'Courier Services']);

        $this->assertSame('courier-services', $category->fresh()->slug);
    }
}
