<?php

namespace Tests\Feature\Medicines\Market;

use App\Events\Medicines\CompanyClaimApproved;
use App\Events\Medicines\CompanyClaimRejected;
use App\Events\Medicines\CompanyClaimSubmitted;
use App\Models\Company;
use App\Models\CompanyClaim;
use App\Models\MedicineCatalogAuditLog;
use App\Services\Medicines\CompanyClaimService;
use App\Services\Medicines\Exceptions\BusinessAlreadyRepresentsCompanyException;
use App\Services\Medicines\Exceptions\CompanyAlreadyClaimedException;
use App\Support\Medicines\TradeRole;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\Test;

/**
 * §6.3/§6.4 — the IDENTITY claim.
 */
class CompanyClaimServiceTest extends MarketTestCase
{
    private function service(): CompanyClaimService
    {
        return app(CompanyClaimService::class);
    }

    #[Test]
    public function submitting_queues_the_claim_and_never_auto_approves(): void
    {
        Event::fake([CompanyClaimSubmitted::class]);
        $this->seedNcdaTradeRoles();

        // Even with moderation configured `instant`, a company claim MUST queue —
        // §7.2 says it is not overridable, because it grants brand-editing rights.
        $this->setModeration('instant', [TradeRole::MANUFACTURER => 'instant']);

        $business = $this->ncdaBusiness(TradeRole::MANUFACTURER);
        $company = Company::factory()->create();

        $claim = $this->service()->submit($business, $company);

        $this->assertSame(CompanyClaim::STATUS_PENDING, $claim->status);
        $this->assertNull($claim->approved_at);
        $this->assertFalse($company->fresh()->isClaimed());

        Event::assertDispatched(CompanyClaimSubmitted::class);
    }

    #[Test]
    public function approving_writes_both_halves_of_the_identity_link(): void
    {
        Event::fake([CompanyClaimApproved::class]);
        $this->seedNcdaTradeRoles();

        $business = $this->ncdaBusiness(TradeRole::IMPORTER);
        $company = Company::factory()->create();

        $claim = $this->service()->submit($business, $company);
        $approved = $this->service()->approve($claim, $this->admin());

        $this->assertSame(CompanyClaim::STATUS_APPROVED, $approved->status);

        $company->refresh();
        $this->assertSame($business->id, (int) $company->business_listing_id);
        $this->assertSame($business->source, $company->business_listing_source);

        Event::assertDispatched(CompanyClaimApproved::class);
    }

    /**
     * Spec §14: "two businesses cannot both own one company".
     */
    #[Test]
    public function a_second_business_cannot_claim_an_already_claimed_company(): void
    {
        $this->seedNcdaTradeRoles();

        $first = $this->ncdaBusiness(TradeRole::MANUFACTURER);
        $second = $this->ncdaBusiness(TradeRole::MANUFACTURER, $this->nonMemberUser());
        $company = Company::factory()->create();

        $claim = $this->service()->submit($first, $company);
        $this->service()->approve($claim, $this->admin());

        $this->expectException(CompanyAlreadyClaimedException::class);

        $this->service()->submit($second, $company);
    }

    /**
     * The rival claim may already be sitting in the queue when the first is
     * approved — approving the second must then fail, not silently re-point the
     * company.
     */
    #[Test]
    public function a_rival_pending_claim_cannot_be_approved_after_another_wins(): void
    {
        $this->seedNcdaTradeRoles();

        $first = $this->ncdaBusiness(TradeRole::MANUFACTURER);
        $second = $this->ncdaBusiness(TradeRole::MANUFACTURER, $this->nonMemberUser());
        $company = Company::factory()->create();

        // Both claims are submitted BEFORE either is moderated.
        $claimA = $this->service()->submit($first, $company);
        $claimB = $this->service()->submit($second, $company);

        $this->service()->approve($claimA, $this->admin());

        $this->expectException(CompanyAlreadyClaimedException::class);
        $this->service()->approve($claimB, $this->admin());
    }

    /**
     * Belt and braces: the DATABASE refuses a second approved claim even if the
     * service check were bypassed entirely. MySQL has no partial unique index, so
     * this is enforced by a unique index over a generated column.
     */
    #[Test]
    public function the_database_itself_forbids_two_approved_claims_on_one_company(): void
    {
        $this->seedNcdaTradeRoles();
        $company = Company::factory()->create();

        CompanyClaim::factory()->approved()->create([
            'company_id' => $company->id,
            'business_listing_id' => 1,
            'business_source' => 'ncda_business_listings',
        ]);

        $this->expectException(QueryException::class);

        // Different business, same company, also approved → must hit the index.
        CompanyClaim::factory()->approved()->create([
            'company_id' => $company->id,
            'business_listing_id' => 2,
            'business_source' => 'ncda_business_listings',
        ]);
    }

    /** Two REJECTED/PENDING claims on one company are fine — only `approved` is exclusive. */
    #[Test]
    public function many_pending_claims_on_one_company_are_allowed(): void
    {
        $this->seedNcdaTradeRoles();
        $company = Company::factory()->create();

        CompanyClaim::factory()->create([
            'company_id' => $company->id, 'business_listing_id' => 1, 'business_source' => 'ncda_business_listings',
        ]);
        CompanyClaim::factory()->create([
            'company_id' => $company->id, 'business_listing_id' => 2, 'business_source' => 'ncda_business_listings',
        ]);

        $this->assertSame(2, CompanyClaim::query()->where('company_id', $company->id)->count());
    }

    /**
     * THE REPRO. `companies_business_listing_unique` enforces the invariant in BOTH
     * directions: one company → one business, AND one business → one company.
     * assertClaimable() only checked the company side, so the business side was
     * discovered by the DATABASE — the moderating admin got a raw QueryException
     * (1062) → HTTP 500 instead of something they could act on.
     */
    #[Test]
    public function approving_a_second_company_for_the_same_business_is_a_domain_error_not_a_500(): void
    {
        $this->seedNcdaTradeRoles();

        $business = $this->ncdaBusiness(TradeRole::MANUFACTURER);
        $alpha = Company::factory()->create(['name' => 'Alpha Pharma']);
        $beta = Company::factory()->create(['name' => 'Beta Labs']);

        // Both claims are legal to SUBMIT: nothing is linked yet.
        $alphaClaim = $this->service()->submit($business, $alpha);
        $betaClaim = $this->service()->submit($business, $beta);

        $this->service()->approve($alphaClaim, $this->admin());

        try {
            $this->service()->approve($betaClaim, $this->admin());
            $this->fail('approving a second company for the same business must be refused');
        } catch (BusinessAlreadyRepresentsCompanyException $e) {
            $this->assertStringContainsString('Alpha Pharma', $e->getMessage());
        }

        // The DB is intact either way — that was never the bug. Beta stays unlinked,
        // its claim stays pending, and Alpha keeps the business.
        $this->assertFalse($beta->fresh()->isClaimed());
        $this->assertSame(CompanyClaim::STATUS_PENDING, $betaClaim->fresh()->status);
        $this->assertSame($business->id, (int) $alpha->fresh()->business_listing_id);
    }

    /** Same guard on the submit path — a bound business cannot even queue a second claim. */
    #[Test]
    public function a_business_that_already_represents_a_company_cannot_claim_another(): void
    {
        $this->seedNcdaTradeRoles();

        $business = $this->ncdaBusiness(TradeRole::MANUFACTURER);
        $alpha = Company::factory()->create(['name' => 'Alpha Pharma']);

        $this->service()->approve($this->service()->submit($business, $alpha), $this->admin());

        $this->expectException(BusinessAlreadyRepresentsCompanyException::class);
        $this->service()->submit($business, Company::factory()->create(['name' => 'Beta Labs']));
    }

    /** …and on the admin direct-link bypass, which writes the same unique pair. */
    #[Test]
    public function an_admin_cannot_direct_link_a_business_that_already_represents_a_company(): void
    {
        $this->seedNcdaTradeRoles();

        $business = $this->ncdaBusiness(TradeRole::IMPORTER);
        $admin = $this->admin();

        $this->service()->linkDirectly(Company::factory()->create(['name' => 'Alpha Pharma']), $business, $admin);

        $this->expectException(BusinessAlreadyRepresentsCompanyException::class);
        $this->service()->linkDirectly(Company::factory()->create(['name' => 'Beta Labs']), $business, $admin);
    }

    /**
     * Revoking frees the business again — the guard keys off the LIVE link, not off
     * claim history, so a business whose claim was revoked can claim someone else.
     */
    #[Test]
    public function a_business_freed_by_a_revoke_may_claim_another_company(): void
    {
        $this->seedNcdaTradeRoles();

        $business = $this->ncdaBusiness(TradeRole::MANUFACTURER);
        $alpha = Company::factory()->create(['name' => 'Alpha Pharma']);
        $beta = Company::factory()->create(['name' => 'Beta Labs']);
        $admin = $this->admin();

        $claim = $this->service()->approve($this->service()->submit($business, $alpha), $admin);
        $this->service()->revoke($claim, $admin, 'wrong company');

        $approved = $this->service()->approve($this->service()->submit($business, $beta), $admin);

        $this->assertSame(CompanyClaim::STATUS_APPROVED, $approved->status);
        $this->assertSame($business->id, (int) $beta->fresh()->business_listing_id);
        $this->assertFalse($alpha->fresh()->isClaimed());
    }

    #[Test]
    public function rejecting_leaves_the_company_unlinked_and_records_the_reason(): void
    {
        Event::fake([CompanyClaimRejected::class]);
        $this->seedNcdaTradeRoles();

        $business = $this->ncdaBusiness(TradeRole::IMPORTER);
        $company = Company::factory()->create();

        $claim = $this->service()->submit($business, $company);
        $rejected = $this->service()->reject($claim, $this->admin(), 'Registration number does not match');

        $this->assertSame(CompanyClaim::STATUS_REJECTED, $rejected->status);
        $this->assertSame('Registration number does not match', $rejected->reject_reason);
        $this->assertFalse($company->fresh()->isClaimed());

        Event::assertDispatched(CompanyClaimRejected::class);
    }

    #[Test]
    public function revoking_clears_the_identity_link(): void
    {
        $this->seedNcdaTradeRoles();

        $business = $this->ncdaBusiness(TradeRole::MANUFACTURER);
        $company = Company::factory()->create();

        $claim = $this->service()->submit($business, $company);
        $this->service()->approve($claim, $this->admin());
        $this->assertTrue($company->fresh()->isClaimed());

        $revoked = $this->service()->revoke($claim->fresh(), $this->admin(), 'Company disputed the claim');

        $this->assertSame(CompanyClaim::STATUS_REVOKED, $revoked->status);

        $company->refresh();
        $this->assertFalse($company->isClaimed());
        $this->assertNull($company->business_listing_id);
        $this->assertNull($company->business_listing_source);
    }

    /**
     * Revoking a STALE claim must not blank a link that now points somewhere else.
     * (Admin re-linked the company to a different business in the meantime.)
     */
    #[Test]
    public function revoking_a_stale_claim_does_not_clear_someone_elses_link(): void
    {
        $this->seedNcdaTradeRoles();

        $first = $this->ncdaBusiness(TradeRole::MANUFACTURER);
        $second = $this->ncdaBusiness(TradeRole::MANUFACTURER, $this->nonMemberUser());
        $company = Company::factory()->create();
        $admin = $this->admin();

        $claimA = $this->service()->submit($first, $company);
        $this->service()->approve($claimA, $admin);

        // Admin revokes A and re-links the company to B directly.
        $this->service()->revoke($claimA->fresh(), $admin);
        $this->service()->linkDirectly($company->fresh(), $second, $admin);

        $this->assertSame($second->id, (int) $company->fresh()->business_listing_id);

        // Revoking the ALREADY-revoked A again must not blank B's link.
        $this->service()->revoke($claimA->fresh(), $admin);

        $company->refresh();
        $this->assertSame($second->id, (int) $company->business_listing_id);
        $this->assertSame($second->source, $company->business_listing_source);
    }

    /** §6.3 — "Admin may ALSO link directly, bypassing the queue." */
    #[Test]
    public function an_admin_can_link_a_company_directly_bypassing_the_queue(): void
    {
        $this->seedNcdaTradeRoles();

        $business = $this->ncdaBusiness(TradeRole::MANUFACTURER);
        $company = Company::factory()->create();

        $claim = $this->service()->linkDirectly($company, $business, $this->admin());

        $this->assertSame(CompanyClaim::STATUS_APPROVED, $claim->status);

        $company->refresh();
        $this->assertSame($business->id, (int) $company->business_listing_id);
        $this->assertSame($business->source, $company->business_listing_source);

        // The bypass still leaves a complete history — a linked company with no
        // claim row would look unclaimed to the queue and to any audit.
        $this->assertDatabaseHas('medicine_catalog_audit_logs', [
            'subject_type' => MedicineCatalogAuditLog::SUBJECT_COMPANY_CLAIM,
            'subject_id' => $claim->id,
            'action' => MedicineCatalogAuditLog::ACTION_LINKED,
        ]);
    }

    #[Test]
    public function an_admin_cannot_direct_link_a_company_already_owned_by_another_business(): void
    {
        $this->seedNcdaTradeRoles();

        $first = $this->ncdaBusiness(TradeRole::MANUFACTURER);
        $second = $this->ncdaBusiness(TradeRole::MANUFACTURER, $this->nonMemberUser());
        $company = Company::factory()->create();
        $admin = $this->admin();

        $this->service()->linkDirectly($company, $first, $admin);

        $this->expectException(CompanyAlreadyClaimedException::class);
        $this->service()->linkDirectly($company->fresh(), $second, $admin);
    }

    /** §6.4 — an audit row on EVERY transition. */
    #[Test]
    public function every_transition_writes_an_audit_row(): void
    {
        $this->seedNcdaTradeRoles();

        $business = $this->ncdaBusiness(TradeRole::IMPORTER);
        $company = Company::factory()->create();
        $admin = $this->admin();

        $claim = $this->service()->submit($business, $company);
        $this->service()->approve($claim, $admin);
        $this->service()->revoke($claim->fresh(), $admin);

        $actions = MedicineCatalogAuditLog::query()
            ->where('subject_type', MedicineCatalogAuditLog::SUBJECT_COMPANY_CLAIM)
            ->where('subject_id', $claim->id)
            ->orderBy('id')
            ->pluck('action')
            ->all();

        $this->assertSame(['submitted', 'approved', 'revoked'], $actions);
    }

    #[Test]
    public function resubmitting_after_rejection_updates_the_same_row(): void
    {
        $this->seedNcdaTradeRoles();

        $business = $this->ncdaBusiness(TradeRole::IMPORTER);
        $company = Company::factory()->create();

        $claim = $this->service()->submit($business, $company);
        $this->service()->reject($claim, $this->admin(), 'Missing documents');

        $resubmitted = $this->service()->submit($business, $company);

        $this->assertSame($claim->id, $resubmitted->id, 'a re-submit must not pile up a second row');
        $this->assertSame(CompanyClaim::STATUS_PENDING, $resubmitted->status);
        $this->assertNull($resubmitted->reject_reason);
        $this->assertSame(1, CompanyClaim::query()->count());
    }
}
