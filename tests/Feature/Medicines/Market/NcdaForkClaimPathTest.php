<?php

namespace Tests\Feature\Medicines\Market;

use App\Models\Company;
use App\Models\Medicine;
use App\Models\MedicineClaim;
use App\Models\NcdaBusinessListing;
use App\Services\Medicines\CompanyClaimService;
use App\Services\Medicines\MedicineClaimService;
use App\Support\Medicines\TradeRole;
use PHPUnit\Framework\Attributes\Test;

/**
 * THE test for this track (spec §14: "every claim path works on the NCDA fork,
 * not just the generic table — this is the #1 thing that will break").
 *
 * NCDA is the only tenant that gets the medicines module, and NCDA runs a FORK of
 * the business directory. Code bound to `business_listings` would sail through a
 * naive suite and then do exactly nothing in production. These tests assert the
 * claim paths run end-to-end against `ncda_business_listings` /
 * `ncda_business_categories`, and that the two directories never bleed into one
 * another.
 */
class NcdaForkClaimPathTest extends MarketTestCase
{
    #[Test]
    public function business_ref_resolves_from_the_ncda_fork_with_its_trade_role(): void
    {
        $this->seedNcdaTradeRoles();

        $business = $this->ncdaBusiness(TradeRole::WHOLESALER);

        // The source, not just the id — an id alone is ambiguous across the fork.
        $this->assertSame('ncda_business_listings', $business->source);

        // The category slug must have come from `ncda_business_categories`. This
        // is what makes every capability gate evaluable (§6.5).
        $this->assertSame(TradeRole::WHOLESALER, $business->categorySlug);
        $this->assertNotNull($business->categoryId);

        // The ref points at a REAL row in the fork table. (Scoped to this test's
        // own user rather than "the first listing in the table": the NCDA suites
        // initialize tenancy, which drops the connection out of RefreshDatabase's
        // transaction, so rows from other suites can survive in the same run.)
        $this->assertSame(
            NcdaBusinessListing::query()->where('user_id', $business->userId)->value('id'),
            $business->id,
        );
    }

    #[Test]
    public function a_medicine_claim_is_written_against_the_fork_and_is_readable_back(): void
    {
        $this->seedNcdaTradeRoles();
        $business = $this->ncdaBusiness(TradeRole::RETAILER);
        $medicine = Medicine::factory()->create();

        $claim = app(MedicineClaimService::class)->claim($business, $medicine);

        // The row records WHICH directory the business lives in.
        $this->assertSame('ncda_business_listings', $claim->business_source);
        $this->assertSame($business->id, (int) $claim->business_listing_id);

        // …and rehydrating it lands back on the same fork listing, not on a
        // same-numbered row in the generic table.
        $rehydrated = $claim->fresh()->businessRef();
        $this->assertNotNull($rehydrated);
        $this->assertSame('ncda_business_listings', $rehydrated->source);
        $this->assertSame($business->id, $rehydrated->id);
    }

    #[Test]
    public function a_company_claim_links_the_company_to_the_fork_listing_with_its_source(): void
    {
        $this->seedNcdaTradeRoles();
        $business = $this->ncdaBusiness(TradeRole::MANUFACTURER);
        $company = Company::factory()->create();

        $claim = app(CompanyClaimService::class)->submit($business, $company);
        app(CompanyClaimService::class)->approve($claim, $this->admin());

        $company->refresh();

        $this->assertSame($business->id, (int) $company->business_listing_id);
        $this->assertSame('ncda_business_listings', $company->business_listing_source);
        $this->assertTrue($company->isClaimed());

        // The company resolves back to the FORK listing.
        $ref = $company->businessRef();
        $this->assertNotNull($ref);
        $this->assertSame('ncda_business_listings', $ref->source);
        $this->assertSame($business->id, $ref->id);
    }

    /**
     * The regression this whole design exists to prevent.
     *
     * The SAME numeric id means two DIFFERENT businesses in the two directories.
     * If any claim code matched on the bare id, the generic business would be able
     * to read, edit, or unclaim the NCDA business's claim.
     *
     * The id is deliberately reused verbatim across both sources here, rather than
     * hoping the two auto-increment sequences happen to collide — that would make
     * the test's whole point depend on luck.
     */
    #[Test]
    public function the_same_id_in_the_two_directories_is_two_different_businesses(): void
    {
        $this->seedNcdaTradeRoles();

        $ncda = $this->ncdaBusiness(TradeRole::RETAILER);
        $medicine = Medicine::factory()->create();

        app(MedicineClaimService::class)->claim($ncda, $medicine);

        $id = $ncda->id;

        // The NCDA business has claimed it…
        $this->assertSame(
            1,
            MedicineClaim::query()->forBusiness($id, 'ncda_business_listings')->count(),
        );

        // …and the SAME id in the generic directory — a different business
        // entirely — must NOT be seen as the claimant.
        $this->assertSame(
            0,
            MedicineClaim::query()->forBusiness($id, 'business_listings')->count(),
        );

        // Nor may a bare-id match ever be the authorization key: resolving that id
        // against the generic source yields a different listing (or nothing at
        // all), never the NCDA one.
        $wrongSource = $this->businesses()->find('business_listings', $id);
        $this->assertNotSame('ncda_business_listings', $wrongSource?->source);
    }

    /**
     * §6.2 — non-member businesses. Membership (`users.is_member`) is NOT required
     * to own a listing or to claim through it.
     */
    #[Test]
    public function a_non_member_can_own_a_fork_listing_and_claim_a_medicine(): void
    {
        $this->seedNcdaTradeRoles();

        $user = $this->nonMemberUser();
        $this->assertFalse((bool) $user->is_member, 'precondition: the user is NOT a member');

        $business = $this->ncdaBusiness(TradeRole::WHOLESALER, $user);
        $medicine = Medicine::factory()->create();

        $claim = app(MedicineClaimService::class)->claim($business, $medicine);

        $this->assertSame($user->id, (int) $claim->user_id);
        $this->assertNotNull($claim->id);
    }

    /**
     * A stored source key that does not match a real adapter must resolve to
     * NULL, never silently fall back to the generic table — BusinessSourceResolver
     * defaults to GenericBusinessSource for any unknown key, which would return a
     * REAL row belonging to somebody else.
     */
    #[Test]
    public function an_unknown_business_source_resolves_to_null_not_to_the_generic_table(): void
    {
        $generic = $this->genericBusiness(TradeRole::RETAILER);

        $this->assertNull($this->businesses()->find('totally_bogus_table', $generic->id));
        $this->assertNull($this->businesses()->find(null, $generic->id));
        $this->assertNull($this->businesses()->find('business_listings', null));

        // The real key still resolves, so the guard is not simply refusing
        // everything — which is what would make the assertions above vacuous.
        $this->assertNotNull($this->businesses()->find('business_listings', $generic->id));
    }
}
