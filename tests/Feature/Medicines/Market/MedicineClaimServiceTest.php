<?php

namespace Tests\Feature\Medicines\Market;

use App\Events\Medicines\MedicineClaimApproved;
use App\Events\Medicines\MedicineClaimSubmitted;
use App\Models\Medicine;
use App\Models\MedicineCatalogAuditLog;
use App\Models\MedicineClaim;
use App\Services\Medicines\MedicineClaimService;
use App\Support\Medicines\TradeRole;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\Test;

/**
 * §6.3/§6.4/§7.2 — the SUPPLY claim.
 */
class MedicineClaimServiceTest extends MarketTestCase
{
    private function service(): MedicineClaimService
    {
        return app(MedicineClaimService::class);
    }

    #[Test]
    public function a_claim_queues_by_default(): void
    {
        Event::fake([MedicineClaimSubmitted::class]);
        $this->seedNcdaTradeRoles();

        $business = $this->ncdaBusiness(TradeRole::RETAILER);
        $claim = $this->service()->claim($business, Medicine::factory()->create());

        $this->assertSame(MedicineClaim::STATUS_PENDING, $claim->status);
        $this->assertNull($claim->approved_at);

        Event::assertDispatched(MedicineClaimSubmitted::class);
    }

    /** §7.2 — moderation is Settings-driven, PER CATEGORY. */
    #[Test]
    public function a_category_configured_instant_auto_approves_the_claim(): void
    {
        Event::fake([MedicineClaimApproved::class, MedicineClaimSubmitted::class]);
        $this->seedNcdaTradeRoles();

        $this->setModeration('queue', [TradeRole::RETAILER => 'instant']);

        $business = $this->ncdaBusiness(TradeRole::RETAILER);
        $claim = $this->service()->claim($business, Medicine::factory()->create());

        $this->assertSame(MedicineClaim::STATUS_APPROVED, $claim->status);
        $this->assertNotNull($claim->approved_at);

        // The owner is told it is live; admins are NOT paged for a claim they
        // never had to look at.
        Event::assertDispatched(MedicineClaimApproved::class);
        Event::assertNotDispatched(MedicineClaimSubmitted::class);

        $this->assertDatabaseHas('medicine_catalog_audit_logs', [
            'subject_type' => MedicineCatalogAuditLog::SUBJECT_MEDICINE_CLAIM,
            'subject_id' => $claim->id,
            'action' => MedicineCatalogAuditLog::ACTION_APPROVED,
            'actor_type' => MedicineCatalogAuditLog::ACTOR_SYSTEM,
        ]);
    }

    /** The same setting, per category: Wholesaler instant, Retailer still queued. */
    #[Test]
    public function moderation_is_resolved_per_category_not_globally(): void
    {
        $this->seedNcdaTradeRoles();
        $this->setModeration('queue', [TradeRole::WHOLESALER => 'instant']);

        $wholesaler = $this->ncdaBusiness(TradeRole::WHOLESALER);
        $retailer = $this->ncdaBusiness(TradeRole::RETAILER, $this->nonMemberUser());
        $medicine = Medicine::factory()->create();

        $a = $this->service()->claim($wholesaler, $medicine);
        $b = $this->service()->claim($retailer, $medicine);

        $this->assertSame(MedicineClaim::STATUS_APPROVED, $a->status);
        $this->assertSame(MedicineClaim::STATUS_PENDING, $b->status);
    }

    /** Spec §14: "medicine claim uniqueness per business". */
    #[Test]
    public function claiming_the_same_medicine_twice_updates_the_same_row(): void
    {
        $this->seedNcdaTradeRoles();

        $business = $this->ncdaBusiness(TradeRole::RETAILER);
        $medicine = Medicine::factory()->create();

        $first = $this->service()->claim($business, $medicine, ['own_price_npr' => 7.00]);
        $second = $this->service()->claim($business, $medicine, ['own_price_npr' => 6.50]);

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, MedicineClaim::query()->count());
        $this->assertSame('6.50', (string) $second->own_price_npr);
    }

    #[Test]
    public function the_database_forbids_a_duplicate_claim_for_one_business(): void
    {
        $this->seedNcdaTradeRoles();
        $medicine = Medicine::factory()->create();

        MedicineClaim::factory()->create([
            'medicine_id' => $medicine->id,
            'business_listing_id' => 1,
            'business_source' => 'ncda_business_listings',
        ]);

        $this->expectException(QueryException::class);

        MedicineClaim::factory()->create([
            'medicine_id' => $medicine->id,
            'business_listing_id' => 1,
            'business_source' => 'ncda_business_listings',
        ]);
    }

    /** Two DIFFERENT businesses may of course both stock the same medicine. */
    #[Test]
    public function two_businesses_may_both_claim_one_medicine(): void
    {
        $this->seedNcdaTradeRoles();

        $a = $this->ncdaBusiness(TradeRole::RETAILER);
        $b = $this->ncdaBusiness(TradeRole::WHOLESALER, $this->nonMemberUser());
        $medicine = Medicine::factory()->create();

        $this->service()->claim($a, $medicine);
        $this->service()->claim($b, $medicine);

        $this->assertSame(2, MedicineClaim::query()->where('medicine_id', $medicine->id)->count());
    }

    /**
     * An APPROVED claim must not fall back into the queue when the supplier merely
     * changes a price or flags itself out of stock — the SUPPLY RELATIONSHIP was
     * approved, not the number.
     */
    #[Test]
    public function editing_price_on_an_approved_claim_keeps_it_approved(): void
    {
        $this->seedNcdaTradeRoles();

        $business = $this->ncdaBusiness(TradeRole::RETAILER);
        $claim = $this->service()->claim($business, Medicine::factory()->create());
        $approved = $this->service()->approve($claim, $this->admin());

        $updated = $this->service()->updateByOwner($approved, [
            'own_price_npr' => 12.25,
            'is_available' => false,
        ]);

        $this->assertSame(MedicineClaim::STATUS_APPROVED, $updated->status);
        $this->assertSame('12.25', (string) $updated->own_price_npr);
        $this->assertFalse($updated->is_available);
    }

    /** …but a REJECTED claim that the owner fixes DOES re-enter the queue. */
    #[Test]
    public function editing_a_rejected_claim_returns_it_to_the_queue(): void
    {
        $this->seedNcdaTradeRoles();

        $business = $this->ncdaBusiness(TradeRole::RETAILER);
        $claim = $this->service()->claim($business, Medicine::factory()->create());
        $rejected = $this->service()->reject($claim, $this->admin(), 'Price looks wrong');

        $updated = $this->service()->updateByOwner($rejected, ['own_price_npr' => 9.00]);

        $this->assertSame(MedicineClaim::STATUS_PENDING, $updated->status);
        $this->assertNull($updated->reject_reason);
    }

    #[Test]
    public function an_approved_claim_that_is_out_of_stock_is_not_in_the_public_supplier_list(): void
    {
        $this->seedNcdaTradeRoles();

        $business = $this->ncdaBusiness(TradeRole::WHOLESALER);
        $medicine = Medicine::factory()->create();

        $claim = $this->service()->claim($business, $medicine, ['is_available' => false]);
        $this->service()->approve($claim, $this->admin());

        $this->assertSame(1, MedicineClaim::query()->approved()->count());
        $this->assertSame(0, MedicineClaim::query()->stocking()->count());
    }

    #[Test]
    public function revoking_pulls_the_business_out_of_the_supplier_list(): void
    {
        $this->seedNcdaTradeRoles();

        $business = $this->ncdaBusiness(TradeRole::WHOLESALER);
        $claim = $this->service()->claim($business, Medicine::factory()->create());
        $approved = $this->service()->approve($claim, $this->admin());

        $revoked = $this->service()->revoke($approved, $this->admin(), 'Repeatedly out of stock');

        $this->assertSame(MedicineClaim::STATUS_REVOKED, $revoked->status);
        $this->assertSame(0, MedicineClaim::query()->stocking()->count());

        // The row survives so the owner can see WHY.
        $this->assertNotNull(MedicineClaim::query()->find($claim->id));
    }

    /**
     * Unclaim hard-deletes so the (medicine, business) unique index is free for a
     * future re-claim — but the audit trail must survive the delete.
     */
    #[Test]
    public function unclaiming_deletes_the_row_but_keeps_the_audit_trail(): void
    {
        $this->seedNcdaTradeRoles();

        $business = $this->ncdaBusiness(TradeRole::RETAILER);
        $medicine = Medicine::factory()->create();

        $claim = $this->service()->claim($business, $medicine);
        $claimId = $claim->id;

        $this->service()->unclaim($claim);

        $this->assertSame(0, MedicineClaim::query()->count());
        $this->assertDatabaseHas('medicine_catalog_audit_logs', [
            'subject_type' => MedicineCatalogAuditLog::SUBJECT_MEDICINE_CLAIM,
            'subject_id' => $claimId,
            'action' => MedicineCatalogAuditLog::ACTION_UNCLAIMED,
        ]);

        // …and re-claiming afterwards works, which is the point of the hard delete.
        $again = $this->service()->claim($business, $medicine);
        $this->assertNotNull($again->id);
    }

    #[Test]
    public function every_transition_writes_an_audit_row(): void
    {
        $this->seedNcdaTradeRoles();

        $business = $this->ncdaBusiness(TradeRole::RETAILER);
        $admin = $this->admin();

        $claim = $this->service()->claim($business, Medicine::factory()->create());
        $this->service()->approve($claim, $admin);
        $this->service()->revoke($claim->fresh(), $admin);

        $actions = MedicineCatalogAuditLog::query()
            ->where('subject_type', MedicineCatalogAuditLog::SUBJECT_MEDICINE_CLAIM)
            ->where('subject_id', $claim->id)
            ->orderBy('id')
            ->pluck('action')
            ->all();

        $this->assertSame(['submitted', 'approved', 'revoked'], $actions);
    }
}
