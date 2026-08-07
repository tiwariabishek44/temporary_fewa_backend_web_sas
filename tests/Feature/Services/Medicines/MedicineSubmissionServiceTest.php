<?php

namespace Tests\Feature\Services\Medicines;

use App\Events\Medicines\MedicineApproved;
use App\Events\Medicines\MedicineRejected;
use App\Events\Medicines\MedicineSubmitted;
use App\Models\AdminUser;
use App\Models\AppSetting;
use App\Models\Company;
use App\Models\Generic;
use App\Models\Medicine;
use App\Models\MedicineCatalogAuditLog;
use App\Models\NcdaBusinessCategory;
use App\Models\PriceTier;
use App\Models\Unit;
use App\Models\User;
use App\Services\Medicines\Exceptions\CapabilityDeniedException;
use App\Services\Medicines\Exceptions\MedicineSubmissionException;
use App\Services\Medicines\MedicineCatalogSettings;
use App\Services\Medicines\MedicineSubmissionService;
use App\Services\Medicines\TradeCategoryService;
use App\Support\Availability\BusinessSourceResolver;
use App\Support\Medicines\TradeRole;
use App\Support\Settings\Settings;
use Database\Seeders\PriceTierSeeder;
use Database\Seeders\UnitSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Member-driven brand contribution.
 *
 * The two rules that matter and that nothing else enforces:
 *
 *  1. **MRP is compulsory on submission** (§5.3/§5.4). It is NOT a DB NOT NULL —
 *     admin quick-add drafts legitimately have no prices, and legacy rows
 *     migrated off `pack_sizes` carry a unit and a qty but no price. So the rule
 *     lives here, and only a test here can prove it.
 *
 *  2. **The contributor is resolved through BusinessSourceResolver.** NCDA runs
 *     a FORK of the business directory (`ncda_business_listings`). Every test
 *     below submits through the fork, because that is the only table that
 *     matters in production — a service that silently hardcoded
 *     `business_listings` would pass a naive test and fail on the only tenant
 *     that has this module.
 */
class MedicineSubmissionServiceTest extends TestCase
{
    use RefreshDatabase;

    private const SOURCE = 'ncda_business_listings';

    protected function setUp(): void
    {
        parent::setUp();

        (new PriceTierSeeder)->run();
        (new UnitSeeder)->run();
    }

    // ---------------------------------------------------------------- helpers

    private function service(): MedicineSubmissionService
    {
        return app(MedicineSubmissionService::class);
    }

    /**
     * Create a listing on the NCDA fork and return [userId, businessId].
     *
     * The listing carries a TRADE-ROLE CATEGORY. It must: a business's capability
     * is resolved from its category slug (§7.1), and CapabilityResolver is
     * fail-closed — a listing with a null `category_id` (which is nullable on both
     * directory tables) holds NO capability and cannot submit anything. Defaulting
     * to `manufacturer` gives the happy-path tests a role that `submit_medicines`
     * is granted to by default, so they exercise the gate rather than dodge it.
     */
    private function ncdaBusiness(
        string $categorySlug = TradeRole::MANUFACTURER,
        string $status = 'active',
    ): array {
        $user = User::factory()->create();

        // Seed the five system trade roles into the FORK — the only directory
        // NCDA's medicines module ever reads.
        app(TradeCategoryService::class)->seedFor(self::SOURCE);

        $categoryId = NcdaBusinessCategory::query()->where('slug', $categorySlug)->value('id');

        $businessId = DB::table('ncda_business_listings')->insertGetId([
            'user_id' => $user->id,
            'category_id' => $categoryId,
            'business_name' => 'Magnus Pharma',
            'slug' => 'magnus-pharma-'.$user->id,
            'phone_primary' => '+9779800000000',
            'status' => $status,
            'submitted_at' => now(),
            'approved_at' => $status === 'active' ? now() : null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // The category memo is per-request; these rows were created after the
        // container booted, so drop it or the gate answers from the empty set.
        MedicineCatalogSettings::flushCategoryCache();

        return [$user->id, $businessId];
    }

    /** @return array<string, mixed> */
    private function payload(array $overrides = [], ?array $prices = null): array
    {
        return array_merge([
            'name' => 'Lukast 4mg',
            'strength' => '4mg',
            'generic_id' => Generic::factory()->create()->id,
            'company_id' => Company::factory()->create()->id,
            'prices' => $prices ?? [
                ['tier' => PriceTier::KEY_MRP, 'unit_id' => $this->unitId('tablet'), 'qty' => 1, 'price_npr' => '7.00'],
            ],
        ], $overrides);
    }

    private function unitId(string $slug): int
    {
        return (int) Unit::query()->where('slug', $slug)->value('id');
    }

    // ------------------------------------------------------------- happy path

    public function test_a_business_can_submit_a_brand_and_it_lands_pending(): void
    {
        Event::fake([MedicineSubmitted::class, MedicineApproved::class]);

        [$userId, $businessId] = $this->ncdaBusiness();

        $medicine = $this->service()->submitForOwner($userId, self::SOURCE, $this->payload([
            'prices' => [
                ['tier' => PriceTier::KEY_MRP, 'unit_id' => $this->unitId('tablet'), 'qty' => 1, 'price_npr' => '7.00'],
                ['tier' => PriceTier::KEY_RETAIL, 'unit_id' => $this->unitId('strip'), 'qty' => 10, 'price_npr' => '70.00'],
                ['tier' => PriceTier::KEY_WHOLESALE, 'unit_id' => $this->unitId('box'), 'qty' => 100, 'price_npr' => '650.00'],
            ],
        ]));

        $this->assertSame(Medicine::STATUS_PENDING, $medicine->status);
        $this->assertSame(Medicine::SOURCE_MEMBER, $medicine->source);
        $this->assertSame($businessId, (int) $medicine->created_by_business_id);
        $this->assertSame(self::SOURCE, $medicine->created_by_business_source);
        $this->assertNotNull($medicine->submitted_at);
        $this->assertNull($medicine->approved_at);
        $this->assertSame('lukast-4mg', $medicine->slug);
        $this->assertCount(3, $medicine->prices);

        // Audit row on the transition — the codebase writes one on EVERY one.
        $this->assertDatabaseHas('medicine_catalog_audit_logs', [
            'subject_type' => MedicineCatalogAuditLog::SUBJECT_MEDICINE,
            'subject_id' => $medicine->id,
            'actor_type' => MedicineCatalogAuditLog::ACTOR_MEMBER,
            'actor_id' => $userId,
            'action' => MedicineCatalogAuditLog::ACTION_SUBMITTED,
        ]);

        Event::assertDispatched(MedicineSubmitted::class);
        Event::assertNotDispatched(MedicineApproved::class);
    }

    /** A pending brand must not reach the public site or the API. */
    public function test_a_pending_submission_is_not_published(): void
    {
        [$userId] = $this->ncdaBusiness();

        $medicine = $this->service()->submitForOwner($userId, self::SOURCE, $this->payload());

        $this->assertFalse($medicine->isPublished());
        $this->assertSame(0, Medicine::query()->published()->whereKey($medicine->id)->count());
    }

    /** The tier prices are what make a brand comparable — qty must survive. */
    public function test_submitted_prices_carry_unit_and_qty_and_compute_per_base_unit(): void
    {
        [$userId] = $this->ncdaBusiness();

        $medicine = $this->service()->submitForOwner($userId, self::SOURCE, $this->payload([
            'prices' => [
                ['tier' => PriceTier::KEY_MRP, 'unit_id' => $this->unitId('tablet'), 'qty' => 1, 'price_npr' => '7.00'],
                ['tier' => PriceTier::KEY_WHOLESALE, 'unit_id' => $this->unitId('box'), 'qty' => 100, 'price_npr' => '650.00'],
            ],
        ]));

        $wholesale = $medicine->prices->first(fn ($p) => $p->tier->key === PriceTier::KEY_WHOLESALE);

        $this->assertSame(100, $wholesale->qty);
        $this->assertSame('Box', $wholesale->unit->name);
        $this->assertSame(6.5, $wholesale->pricePerBaseUnit());
    }

    // ------------------------------------------------------- MRP is compulsory

    public function test_submission_without_any_mrp_row_is_rejected(): void
    {
        [$userId] = $this->ncdaBusiness();

        try {
            $this->service()->submitForOwner($userId, self::SOURCE, $this->payload([], [
                ['tier' => PriceTier::KEY_RETAIL, 'unit_id' => $this->unitId('strip'), 'qty' => 10, 'price_npr' => '70.00'],
            ]));
            $this->fail('Expected a ValidationException: MRP is compulsory on submission.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('prices', $e->errors());
        }

        $this->assertSame(0, Medicine::query()->count(), 'nothing may persist when the MRP is missing');
    }

    public function test_submission_with_no_prices_at_all_is_rejected(): void
    {
        [$userId] = $this->ncdaBusiness();

        $this->expectException(ValidationException::class);

        $this->service()->submitForOwner($userId, self::SOURCE, $this->payload([], []));
    }

    /**
     * The point of an MRP is the NUMBER. An MRP row that carries a unit and a
     * qty but a null price is exactly the shape a legacy migrated row has — it
     * must not satisfy the compulsory-MRP rule on a member submission.
     */
    public function test_an_mrp_row_with_a_null_price_does_not_satisfy_the_rule(): void
    {
        [$userId] = $this->ncdaBusiness();

        $this->expectException(ValidationException::class);

        $this->service()->submitForOwner($userId, self::SOURCE, $this->payload([], [
            ['tier' => PriceTier::KEY_MRP, 'unit_id' => $this->unitId('tablet'), 'qty' => 1, 'price_npr' => null],
        ]));
    }

    // ------------------------------------------------------- field validation

    public function test_generic_is_required_on_a_member_submission(): void
    {
        [$userId] = $this->ncdaBusiness();

        try {
            $this->service()->submitForOwner($userId, self::SOURCE, $this->payload(['generic_id' => null]));
            $this->fail('Expected a ValidationException: generic_id is required.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('generic_id', $e->errors());
        }
    }

    public function test_strength_is_required_on_a_member_submission(): void
    {
        [$userId] = $this->ncdaBusiness();

        try {
            $this->service()->submitForOwner($userId, self::SOURCE, $this->payload(['strength' => '']));
            $this->fail('Expected a ValidationException: strength is required.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('strength', $e->errors());
        }
    }

    /**
     * unique(medicine_id, tier_id): two rows for the same tier must be caught
     * with a usable message here, not surface as a raw MySQL 23000.
     */
    public function test_two_price_rows_on_the_same_tier_are_rejected(): void
    {
        [$userId] = $this->ncdaBusiness();

        $this->expectException(ValidationException::class);

        $this->service()->submitForOwner($userId, self::SOURCE, $this->payload([], [
            ['tier' => PriceTier::KEY_MRP, 'unit_id' => $this->unitId('tablet'), 'qty' => 1, 'price_npr' => '7.00'],
            ['tier' => PriceTier::KEY_MRP, 'unit_id' => $this->unitId('strip'), 'qty' => 10, 'price_npr' => '70.00'],
        ]));
    }

    public function test_a_price_row_without_a_valid_unit_is_rejected(): void
    {
        [$userId] = $this->ncdaBusiness();

        $this->expectException(ValidationException::class);

        $this->service()->submitForOwner($userId, self::SOURCE, $this->payload([], [
            ['tier' => PriceTier::KEY_MRP, 'unit_id' => 99999, 'qty' => 1, 'price_npr' => '7.00'],
        ]));
    }

    /** The API sends `tier_id`; the admin form sends `tier`. Both must work. */
    public function test_price_rows_may_be_keyed_by_tier_id_instead_of_tier_key(): void
    {
        [$userId] = $this->ncdaBusiness();

        $medicine = $this->service()->submitForOwner($userId, self::SOURCE, $this->payload([], [
            ['tier_id' => PriceTier::mrpId(), 'unit_id' => $this->unitId('tablet'), 'qty' => 1, 'price_npr' => '7.00'],
        ]));

        $this->assertNotNull($medicine->mrpPrice());
    }

    // ------------------------------------------------ business-source resolution

    public function test_a_user_with_no_listing_on_the_source_cannot_submit(): void
    {
        $stranger = User::factory()->create();

        $this->expectException(MedicineSubmissionException::class);

        $this->service()->submitForOwner($stranger->id, self::SOURCE, $this->payload());
    }

    /**
     * The fork trap: NCDA's listings live in `ncda_business_listings`. A caller
     * resolved against the GENERIC source must not find them — which is exactly
     * why this service goes through BusinessSourceResolver instead of a hardcoded
     * table, and why ProductListing (bound only to the generic table) could not
     * be reused.
     */
    public function test_an_ncda_listing_is_not_visible_on_the_generic_business_source(): void
    {
        [$userId] = $this->ncdaBusiness();

        $this->expectException(MedicineSubmissionException::class);

        $this->service()->submitForOwner($userId, 'business_listings', $this->payload());
    }

    /** The resolved business is recoverable from the brand afterwards. */
    public function test_the_contributing_business_resolves_back_off_the_brand(): void
    {
        [$userId, $businessId] = $this->ncdaBusiness();

        $medicine = $this->service()->submitForOwner($userId, self::SOURCE, $this->payload());

        $ref = $medicine->contributingBusiness();

        $this->assertNotNull($ref);
        $this->assertSame($businessId, $ref->id);
        $this->assertSame('Magnus Pharma', $ref->name);
    }

    public function test_an_admin_entered_brand_has_no_contributing_business(): void
    {
        $this->assertNull(Medicine::factory()->create()->contributingBusiness());
    }

    // ------------------------------------------------------------- moderation

    public function test_admin_approve_publishes_the_brand_and_audits_it(): void
    {
        Event::fake([MedicineApproved::class]);

        [$userId] = $this->ncdaBusiness();
        $admin = AdminUser::factory()->create();

        $medicine = $this->service()->submitForOwner($userId, self::SOURCE, $this->payload());
        $approved = $this->service()->approve($medicine, $admin);

        $this->assertSame(Medicine::STATUS_PUBLISHED, $approved->status);
        $this->assertSame($admin->id, $approved->approved_by);
        $this->assertNotNull($approved->approved_at);
        $this->assertSame(1, Medicine::query()->published()->whereKey($approved->id)->count());

        $this->assertDatabaseHas('medicine_catalog_audit_logs', [
            'subject_id' => $medicine->id,
            'actor_type' => MedicineCatalogAuditLog::ACTOR_ADMIN,
            'action' => MedicineCatalogAuditLog::ACTION_APPROVED,
        ]);

        Event::assertDispatched(MedicineApproved::class);
    }

    public function test_admin_reject_records_the_reason_and_audits_it(): void
    {
        Event::fake([MedicineRejected::class]);

        [$userId] = $this->ncdaBusiness();
        $admin = AdminUser::factory()->create();

        $medicine = $this->service()->submitForOwner($userId, self::SOURCE, $this->payload());
        $rejected = $this->service()->reject($medicine, $admin, 'Strength does not match the generic.');

        $this->assertSame(Medicine::STATUS_REJECTED, $rejected->status);
        $this->assertSame('Strength does not match the generic.', $rejected->reject_reason);
        $this->assertSame($admin->id, $rejected->rejected_by);
        $this->assertSame(0, Medicine::query()->published()->whereKey($rejected->id)->count());

        $this->assertDatabaseHas('medicine_catalog_audit_logs', [
            'subject_id' => $medicine->id,
            'action' => MedicineCatalogAuditLog::ACTION_REJECTED,
        ]);

        Event::assertDispatched(MedicineRejected::class);
    }

    /** A rejected brand can be fixed and re-enters the queue. */
    public function test_owner_edit_of_a_rejected_brand_resubmits_it_and_clears_the_rejection(): void
    {
        [$userId] = $this->ncdaBusiness();
        $admin = AdminUser::factory()->create();

        $medicine = $this->service()->submitForOwner($userId, self::SOURCE, $this->payload());
        $this->service()->reject($medicine, $admin, 'Wrong strength.');

        $updated = $this->service()->updateByOwner($medicine->fresh(), $userId, $this->payload([
            'strength' => '10mg',
        ]));

        $this->assertSame(Medicine::STATUS_PENDING, $updated->status);
        $this->assertSame('10mg', $updated->strength);
        $this->assertNull($updated->rejected_at);
        $this->assertNull($updated->reject_reason);
    }

    /**
     * A price correction on a LIVE brand must not pull the product off the
     * shelf — the edit stays published and is audit-logged instead.
     */
    public function test_owner_edit_of_a_published_brand_stays_published(): void
    {
        [$userId] = $this->ncdaBusiness();
        $admin = AdminUser::factory()->create();

        $medicine = $this->service()->submitForOwner($userId, self::SOURCE, $this->payload());
        $this->service()->approve($medicine, $admin);

        $updated = $this->service()->updateByOwner($medicine->fresh(), $userId, $this->payload([], [
            ['tier' => PriceTier::KEY_MRP, 'unit_id' => $this->unitId('tablet'), 'qty' => 1, 'price_npr' => '9.00'],
        ]));

        $this->assertSame(Medicine::STATUS_PUBLISHED, $updated->status);
        $this->assertSame('9.00', (string) $updated->mrpPrice()->price_npr);

        $this->assertDatabaseHas('medicine_catalog_audit_logs', [
            'subject_id' => $medicine->id,
            'action' => MedicineCatalogAuditLog::ACTION_EDITED,
        ]);
    }

    /** An edit still has to carry an MRP — the rule does not lapse after approval. */
    public function test_owner_edit_still_requires_an_mrp(): void
    {
        [$userId] = $this->ncdaBusiness();

        $medicine = $this->service()->submitForOwner($userId, self::SOURCE, $this->payload());

        $this->expectException(ValidationException::class);

        $this->service()->updateByOwner($medicine, $userId, $this->payload([], [
            ['tier' => PriceTier::KEY_RETAIL, 'unit_id' => $this->unitId('strip'), 'qty' => 10, 'price_npr' => '70.00'],
        ]));
    }

    // ------------------------------------------------------------ auto-approve
    //
    // §5.1 — THE MODERATION SPLIT-BRAIN, and the regression test for it.
    //
    // The predecessor of this test seeded `medicines.submissions.auto_approve`
    // directly and asserted the row published. It passed on `main` — while the
    // feature was completely broken in production — because it wrote the SAME
    // orphan key the service read. No admin, and no other line of code, ever
    // wrote that key: SettingsPanel writes `medicines.moderation.brand_submissions`.
    // The test and the service agreed with each other and with nothing else.
    //
    // So these tests drive the setting through the ADMIN-FACING WRITER
    // (MedicineCatalogSettings::saveModeration — what SettingsPanel::save calls),
    // never by poking a key. That is the only way the assertion means "the toggle
    // an admin can actually tick does what it says".

    /** The admin ticks "publish instantly" → a member submission publishes on the spot. */
    public function test_brand_submissions_set_to_instant_publishes_on_submission(): void
    {
        Event::fake([MedicineApproved::class, MedicineSubmitted::class]);

        MedicineCatalogSettings::saveModeration([
            MedicineCatalogSettings::MOD_BRAND_SUBMISSIONS => MedicineCatalogSettings::MODERATION_INSTANT,
        ]);
        Settings::flushCache();

        [$userId] = $this->ncdaBusiness();

        $medicine = $this->service()->submitForOwner($userId, self::SOURCE, $this->payload());

        $this->assertSame(Medicine::STATUS_PUBLISHED, $medicine->status);
        $this->assertNotNull($medicine->approved_at);

        Event::assertDispatched(MedicineApproved::class);
        Event::assertNotDispatched(MedicineSubmitted::class);
    }

    /** The admin leaves it on "queue" → the submission parks as pending. */
    public function test_brand_submissions_set_to_queue_parks_the_submission_as_pending(): void
    {
        Event::fake([MedicineApproved::class, MedicineSubmitted::class]);

        MedicineCatalogSettings::saveModeration([
            MedicineCatalogSettings::MOD_BRAND_SUBMISSIONS => MedicineCatalogSettings::MODERATION_QUEUE,
        ]);
        Settings::flushCache();

        [$userId] = $this->ncdaBusiness();

        $medicine = $this->service()->submitForOwner($userId, self::SOURCE, $this->payload());

        $this->assertSame(Medicine::STATUS_PENDING, $medicine->status);
        $this->assertNull($medicine->approved_at);

        Event::assertDispatched(MedicineSubmitted::class);
        Event::assertNotDispatched(MedicineApproved::class);
    }

    /** The same toggle must govern the EDIT path (:139), not only the submit path. */
    public function test_brand_submissions_instant_republishes_a_pending_edit(): void
    {
        [$userId] = $this->ncdaBusiness();

        $medicine = $this->service()->submitForOwner($userId, self::SOURCE, $this->payload());
        $this->assertSame(Medicine::STATUS_PENDING, $medicine->status);

        Event::fake([MedicineApproved::class, MedicineSubmitted::class]);

        MedicineCatalogSettings::saveModeration([
            MedicineCatalogSettings::MOD_BRAND_SUBMISSIONS => MedicineCatalogSettings::MODERATION_INSTANT,
        ]);
        Settings::flushCache();

        $updated = $this->service()->updateByOwner($medicine, $userId, $this->payload(['name' => 'Lukast 10mg']));

        $this->assertSame(Medicine::STATUS_PUBLISHED, $updated->status);
        $this->assertNotNull($updated->approved_at);

        Event::assertDispatched(MedicineApproved::class);
        Event::assertNotDispatched(MedicineSubmitted::class);
    }

    /** Default is QUEUE, not publish (§7.2) — an unset setting must not auto-publish. */
    public function test_submissions_queue_by_default(): void
    {
        $this->assertFalse(
            MedicineCatalogSettings::autoApproves(MedicineCatalogSettings::MOD_BRAND_SUBMISSIONS)
        );
    }

    /**
     * The orphan key is DEAD. A row left behind on a tenant that somehow acquired
     * one (or a future hand-edit reviving the old name) must not resurrect the
     * split-brain: the only key that decides this is the one Settings writes.
     */
    public function test_the_retired_auto_approve_key_no_longer_publishes_anything(): void
    {
        AppSetting::query()->updateOrCreate(
            ['key' => 'medicines.submissions.auto_approve'],
            ['value_bool' => true],
        );
        MedicineCatalogSettings::saveModeration([
            MedicineCatalogSettings::MOD_BRAND_SUBMISSIONS => MedicineCatalogSettings::MODERATION_QUEUE,
        ]);
        Settings::flushCache();

        [$userId] = $this->ncdaBusiness();

        $medicine = $this->service()->submitForOwner($userId, self::SOURCE, $this->payload());

        $this->assertSame(Medicine::STATUS_PENDING, $medicine->status);
    }

    // ---------------------------------------------------- §5.2 capability gate

    /**
     * A retailer holds `submit_medicines: false` by default (§7.1). Before Wave 2
     * this service injected no resolver at all, so it submitted happily.
     */
    public function test_a_retailer_may_not_submit_a_brand(): void
    {
        [$userId] = $this->ncdaBusiness(TradeRole::RETAILER);

        $this->expectException(CapabilityDeniedException::class);

        $this->service()->submitForOwner($userId, self::SOURCE, $this->payload());
    }

    /** The gate must hold on the EDIT path too, or it is a one-request detour. */
    public function test_a_retailer_may_not_update_a_brand(): void
    {
        // Author the brand as a manufacturer, then demote the matrix so the same
        // listing loses the capability — this is the revoked-mid-life case.
        [$userId] = $this->ncdaBusiness(TradeRole::MANUFACTURER);
        $medicine = $this->service()->submitForOwner($userId, self::SOURCE, $this->payload());

        MedicineCatalogSettings::saveCapabilities([
            TradeRole::MANUFACTURER => [MedicineCatalogSettings::CAP_SUBMIT_MEDICINES => false],
        ]);
        Settings::flushCache();

        $this->expectException(CapabilityDeniedException::class);

        $this->service()->updateByOwner($medicine, $userId, $this->payload(['name' => 'Lukast 10mg']));
    }

    /**
     * The guard the slug-level `MedicineCatalogSettings::can()` API cannot express:
     * the LISTING itself must be approved, even in a permitted category. A business
     * still pending directory moderation cannot use the catalog to bypass that queue.
     */
    public function test_an_unapproved_listing_may_not_submit_even_in_a_permitted_category(): void
    {
        [$userId] = $this->ncdaBusiness(TradeRole::MANUFACTURER, status: 'pending');

        // A pending listing does not resolve as the caller's business at all, so the
        // refusal lands as MedicineSubmissionException. Either way: no write.
        $this->expectException(MedicineSubmissionException::class);

        $this->service()->submitForOwner($userId, self::SOURCE, $this->payload());
    }

    /**
     * SOURCE-AWARENESS. The category is gated against the business's OWN directory.
     * A manufacturer on the NCDA fork submits; the identically-named category in the
     * GENERIC directory is a different row in a different table and must not be what
     * the gate consults. NCDA is the only tenant with this module — a service that
     * resolved against `business_listings` would pass a naive test and do nothing live.
     */
    public function test_a_manufacturer_on_the_ncda_fork_is_resolved_against_the_fork(): void
    {
        [$userId, $businessId] = $this->ncdaBusiness(TradeRole::MANUFACTURER);

        $medicine = $this->service()->submitForOwner($userId, self::SOURCE, $this->payload());

        $this->assertSame(self::SOURCE, $medicine->created_by_business_source);
        $this->assertSame($businessId, $medicine->created_by_business_id);

        // The ref the gate saw really did come from the fork, carrying the fork's
        // category — not from the generic table.
        $ref = app(BusinessSourceResolver::class)->for(self::SOURCE)->forUser($userId);
        $this->assertSame(self::SOURCE, $ref->source);
        $this->assertSame(TradeRole::MANUFACTURER, $ref->categorySlug);
    }

    // ------------------------------------------------------- ownership (IDOR)

    /**
     * THE ATTACK PATH. Manufacturer A edits Manufacturer B's brand.
     *
     * A passes every other gate on the way in — approved listing, `submit_medicines`
     * granted, grantable category — because none of them is about ownership. The
     * capability matrix answers "may a manufacturer edit brands?", never "may THIS
     * manufacturer edit THIS brand?". Before the guard, this succeeded.
     */
    public function test_a_business_may_not_edit_another_businesss_brand(): void
    {
        [$victimUserId] = $this->ncdaBusiness(TradeRole::MANUFACTURER);
        $victimBrand = $this->service()->submitForOwner($victimUserId, self::SOURCE, $this->payload([
            'name' => 'Victim Brand',
        ]));

        // The attacker is a fully legitimate manufacturer in their own right.
        [$attackerUserId] = $this->ncdaBusiness(TradeRole::MANUFACTURER);

        try {
            $this->service()->updateByOwner($victimBrand->fresh(), $attackerUserId, $this->payload([
                'name' => 'Hijacked Brand',
            ]));
            $this->fail('A business must not be able to edit a brand it did not contribute.');
        } catch (CapabilityDeniedException $e) {
            // Same exception TYPE as a capability denial on purpose: the refusal must
            // not tell an attacker whether the brand exists, or whose it is.
        }

        $this->assertSame('Victim Brand', $victimBrand->fresh()->name, 'the victim brand must be untouched');
    }

    /**
     * NEGATIVE CONTROL for the test above. A guard that denied EVERYONE would pass
     * the attack test while breaking the feature — so prove the legitimate owner
     * still gets through the very same code path.
     */
    public function test_the_legitimate_owner_can_still_edit_their_own_brand(): void
    {
        [$userId] = $this->ncdaBusiness(TradeRole::MANUFACTURER);
        $brand = $this->service()->submitForOwner($userId, self::SOURCE, $this->payload(['name' => 'My Brand']));

        $updated = $this->service()->updateByOwner($brand->fresh(), $userId, $this->payload(['name' => 'My Brand v2']));

        $this->assertSame('My Brand v2', $updated->name);
    }

    /**
     * CROSS-DIRECTORY. Ownership is judged against the BRAND's own source, so
     * holding the same listing id in the OTHER directory owns nothing.
     *
     * The id alone is never the key: there are deliberately no FKs on business
     * references because NCDA runs the fork, so id 7 is a different business in each
     * table. Here the brand is re-pointed at `business_listings` id N while the
     * caller holds fork listing id N — the identical id, the other directory.
     *
     * The refusal lands one step BEFORE the ownership guard (the caller has no
     * listing on `business_listings` at all, so the business does not resolve),
     * which is why this asserts MedicineSubmissionException rather than
     * CapabilityDeniedException. That ordering is the point: resolving the caller
     * against the brand's source is itself a source-awareness guard, and it fires
     * first.
     */
    public function test_the_same_listing_id_on_the_other_directory_owns_nothing(): void
    {
        [$userId, $businessId] = $this->ncdaBusiness(TradeRole::MANUFACTURER);
        $brand = $this->service()->submitForOwner($userId, self::SOURCE, $this->payload(['name' => 'Fork Brand']));

        $this->assertSame(self::SOURCE, $brand->created_by_business_source);
        $this->assertSame($businessId, $brand->created_by_business_id);

        // Same id, other directory.
        $brand->forceFill(['created_by_business_source' => 'business_listings'])->save();

        $this->expectException(MedicineSubmissionException::class);

        $this->service()->updateByOwner($brand->fresh(), $userId, $this->payload(['name' => 'Cross-fork Hijack']));
    }

    /** An admin-entered brand has no contributing business, so no member owns it. */
    public function test_an_admin_entered_brand_cannot_be_edited_by_a_member(): void
    {
        [$userId] = $this->ncdaBusiness(TradeRole::MANUFACTURER);
        $brand = $this->service()->submitForOwner($userId, self::SOURCE, $this->payload());

        $brand->forceFill([
            'created_by_business_id' => null,
            'created_by_business_source' => null,
        ])->save();

        $this->expectException(MedicineSubmissionException::class);

        $this->service()->updateByOwner($brand->fresh(), $userId, $this->payload(['name' => 'Hijacked']));
    }

    // ------------------------------------------- §5.3 require_generic_on_submission

    /** The setting OFF → a brand submits with no generic_id (:265 hardcoded `required`). */
    public function test_generic_is_optional_when_require_generic_on_submission_is_off(): void
    {
        MedicineCatalogSettings::saveCatalogDefaults(['require_generic_on_submission' => false]);
        Settings::flushCache();

        [$userId] = $this->ncdaBusiness();

        $payload = $this->payload();
        unset($payload['generic_id']);

        $medicine = $this->service()->submitForOwner($userId, self::SOURCE, $payload);

        $this->assertNull($medicine->generic_id);
    }

    /** The setting ON (the default) → generic_id stays compulsory. */
    public function test_generic_is_required_when_require_generic_on_submission_is_on(): void
    {
        MedicineCatalogSettings::saveCatalogDefaults(['require_generic_on_submission' => true]);
        Settings::flushCache();

        [$userId] = $this->ncdaBusiness();

        $payload = $this->payload();
        unset($payload['generic_id']);

        $this->expectException(ValidationException::class);

        $this->service()->submitForOwner($userId, self::SOURCE, $payload);
    }

    /** Off ≠ "anything goes": a generic_id that IS supplied must still be real. */
    public function test_a_supplied_generic_id_is_still_validated_when_the_setting_is_off(): void
    {
        MedicineCatalogSettings::saveCatalogDefaults(['require_generic_on_submission' => false]);
        Settings::flushCache();

        [$userId] = $this->ncdaBusiness();

        $this->expectException(ValidationException::class);

        $this->service()->submitForOwner($userId, self::SOURCE, $this->payload(['generic_id' => 999999]));
    }

    // ------------------------------------- §5.4 members_may_propose_companies (deferred)

    /**
     * ┌─ READ THIS BEFORE "FIXING" THIS TEST ─────────────────────────────────┐
     * │ This test locks the Wave-2 FLOOR. It is NOT a spec constraint to      │
     * │ preserve, and it is NOT the finished behaviour. Wave 4 is EXPECTED to │
     * │ change it when it builds the member add-brand form.                   │
     * └───────────────────────────────────────────────────────────────────────┘
     *
     * `members_may_propose_companies` is deliberately UNWIRED this wave. Wave 2's
     * boundary is "settings that gate writes", and this setting has no write to
     * gate yet: `MedicineSubmissionService` has no company-creation path at all
     * (`validateSubmission()` requires an existing `company_id`), so the setting is
     * inert in the SAFE direction — a member cannot propose a company whether it is
     * on or off. OFF is already structurally true; ON merely withholds a permission,
     * which cannot leak one. That is categorically unlike §5.1/§5.2, which were live
     * holes. Inert-and-safe is not inert-and-leaking.
     *
     * Its real consumer is the Wave-4 member add-brand form (predecessor spec
     * §421: "propose new companies ALONGSIDE a brand submission") — the same
     * consumer `defaultPriceTiers()` is already deferred to. Wiring enforcement
     * against a caller nobody has designed is exactly how the §5.1 split-brain
     * happened, so we are not doing it twice.
     *
     * WHAT WAVE 4 MUST DECIDE (open questions, deliberately NOT invented here):
     *   · payload shape — does a submission accept `company_name` alongside
     *     `company_id`, or a separate propose endpoint?
     *   · does a proposed company land `is_active = false`, or `pending` with its
     *     own status column?
     *   · does it get its own moderation lane, or ride `brand_submissions`?
     *   · does proposing write a MedicineCatalogAuditLog row, and under which
     *     subject/actor?
     *
     * So: this asserts only that TODAY a submission cannot conjure a company —
     * the floor Wave 4 builds up from, pinned so the propose path is designed
     * deliberately instead of discovered, and so the unwired getter is not
     * mistaken for a live hole.
     */
    public function test_wave2_floor_a_member_submission_cannot_yet_propose_a_company(): void
    {
        [$userId] = $this->ncdaBusiness();

        // Build the payload BEFORE counting: the helper mints a Company of its own
        // via the factory, and counting first would attribute that row to the
        // service under test.
        $payload = $this->payload([
            'company_id' => 999999,
            'company_name' => 'Brand New Pharma Ltd',
        ]);

        $countBefore = Company::query()->count();

        try {
            $this->service()->submitForOwner($userId, self::SOURCE, $payload);
            $this->fail('An unknown company_id must be refused.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('company_id', $e->errors());
        }

        $this->assertSame($countBefore, Company::query()->count(), 'No company may be created by a submission.');
    }
}
