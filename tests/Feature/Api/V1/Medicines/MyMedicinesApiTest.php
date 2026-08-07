<?php

namespace Tests\Feature\Api\V1\Medicines;

use App\Events\Medicines\CompanyClaimSubmitted;
use App\Events\Medicines\MedicineApproved;
use App\Events\Medicines\MedicineClaimApproved;
use App\Events\Medicines\MedicineClaimSubmitted;
use App\Events\Medicines\MedicineSubmitted;
use App\Models\AppSetting;
use App\Models\Company;
use App\Models\CompanyClaim;
use App\Models\Generic;
use App\Models\Medicine;
use App\Models\MedicineClaim;
use App\Models\PriceTier;
use App\Models\Unit;
use App\Models\User;
use App\Support\Availability\BusinessRef;
use App\Support\Medicines\MedicineCapability;
use App\Support\Medicines\TradeRole;
use App\Support\Settings\Settings;
use Illuminate\Support\Facades\Event;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\InitializesNcdaTenant;
use Tests\Feature\Medicines\Market\MarketTestCase;

/**
 * Wave 4 — the nine `me/medicines/*` contributor endpoints (spec §10 / Appendix B).
 *
 * Extends MarketTestCase for its fixture rig, whose central premise is the one
 * that matters most here: every business is created in the NCDA **FORK**
 * (`ncda_business_listings`) and resolved back through the real source adapter.
 * NCDA is the only tenant that gets this module, so an endpoint that silently
 * bound to the generic `business_listings` would pass a naive test and do nothing
 * whatsoever in production.
 *
 * `medicines` is tenant-locked (`only_tenants => ['ncda']`), so `module:medicines`
 * 403s in central context — hence InitializesNcdaTenant, which binds the tenant
 * WITHOUT swapping the DB connection (and so without dropping RefreshDatabase's
 * transaction). Same rig as MedicinesApiTest.
 */
class MyMedicinesApiTest extends MarketTestCase
{
    use InitializesNcdaTenant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
        ]);

        $this->initializeNcdaTenant();

        AppSetting::query()->updateOrCreate(['key' => 'modules.medicines'], ['value_bool' => true]);

        // Tenancy init snapshots app_settings under the tenant-scoped key BEFORE
        // the row above exists, so without this flush `module:medicines` still
        // sees an uninstalled module and every route 404s.
        Settings::flushCache();

        // The listeners are not under test; several notify admins and would drag
        // the whole notification stack into these assertions.
        Event::fake([
            MedicineSubmitted::class,
            MedicineApproved::class,
            MedicineClaimSubmitted::class,
            MedicineClaimApproved::class,
            CompanyClaimSubmitted::class,
        ]);

        $this->seedNcdaTradeRoles();
    }

    /**
     * A user who owns an NCDA listing in the given trade role, authenticated.
     * Returns the BusinessRef so a test can assert against the same (id, source)
     * pair the production code resolves.
     */
    private function actingAsBusiness(string $role, string $status = 'active'): BusinessRef
    {
        $user = $this->nonMemberUser();
        $business = $this->ncdaBusiness($role, $user, $status);

        Sanctum::actingAs($user);

        return $business;
    }

    /** @return array<string, mixed> A payload the submission service accepts. */
    private function brandPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Lukast',
            'strength' => '4mg',
            'generic_id' => Generic::factory()->create()->id,
            'company_id' => Company::factory()->create()->id,
            'prices' => [[
                'tier' => PriceTier::KEY_MRP,
                'unit_id' => Unit::factory()->create()->id,
                'qty' => 10,
                'price_npr' => '75.00',
            ]],
        ], $overrides);
    }

    private function publishedMedicine(): Medicine
    {
        return Medicine::factory()->create([
            'status' => Medicine::STATUS_PUBLISHED,
            'is_active' => true,
        ]);
    }

    // -----------------------------------------------------------------
    // GET me/medicines/capabilities
    // -----------------------------------------------------------------

    /**
     * Appendix B decision #5 — the flat, `can_`-prefixed shape the client parses,
     * and ONLY that shape.
     */
    #[Test]
    public function capabilities_returns_the_frozen_flat_shape(): void
    {
        $business = $this->actingAsBusiness(TradeRole::MANUFACTURER);

        $this->setCapabilities([
            TradeRole::MANUFACTURER => [
                MedicineCapability::SUBMIT_MEDICINES => true,
                MedicineCapability::CLAIM_MEDICINES => false,
                MedicineCapability::CLAIM_COMPANY => true,
            ],
        ]);

        $response = $this->getJson('/api/v1/me/medicines/capabilities');

        $response->assertOk();
        $response->assertJsonPath('data.can_submit_medicines', true);
        $response->assertJsonPath('data.can_claim_medicines', false);
        $response->assertJsonPath('data.can_claim_company', true);
        $response->assertJsonPath('data.business.id', $business->id);
        $response->assertJsonPath('data.business.category_slug', TradeRole::MANUFACTURER);
        // The LABEL, not the raw JSON i18n blob. `name` is a json column with
        // generated name_en/name_ne over it; a raw column read would emit
        // {"en":"Manufacturer",...} here and the app would render that string.
        $response->assertJsonPath('data.business.category_label', 'Manufacturer');
        $response->assertJsonPath('data.moderation.brands', MedicineCapability::MODERATION_QUEUE);
        $response->assertJsonPath('data.moderation.claims', MedicineCapability::MODERATION_QUEUE);
        $response->assertJsonPath('error', null);
    }

    /**
     * Appendix B behavioural contract: "Do not return 500 for 'this user has no
     * business'." §6.2 makes having no listing the ORDINARY case, not an error.
     */
    #[Test]
    public function capabilities_returns_200_and_all_false_for_a_user_with_no_business(): void
    {
        Sanctum::actingAs($this->nonMemberUser());

        $response = $this->getJson('/api/v1/me/medicines/capabilities');

        $response->assertOk();
        $response->assertJsonPath('data.can_submit_medicines', false);
        $response->assertJsonPath('data.can_claim_medicines', false);
        $response->assertJsonPath('data.can_claim_company', false);
        $response->assertJsonPath('data.business', null);
    }

    // -----------------------------------------------------------------
    // THE GATE — §7.1 capability matrix
    // -----------------------------------------------------------------

    /**
     * THE headline gate. The matrix says a Wholesaler may not submit brands, so
     * it may not — no matter that it holds a perfectly good approved listing.
     * Before Wave 2 this path had no gate at all and this request succeeded.
     */
    #[Test]
    public function a_business_whose_matrix_forbids_submitting_cannot_submit(): void
    {
        $this->actingAsBusiness(TradeRole::WHOLESALER);

        $this->setCapabilities([
            TradeRole::WHOLESALER => [
                MedicineCapability::SUBMIT_MEDICINES => false,
                MedicineCapability::CLAIM_MEDICINES => true,
                MedicineCapability::CLAIM_COMPANY => false,
            ],
        ]);

        $response = $this->postJson('/api/v1/me/medicines/brands', $this->brandPayload());

        $response->assertStatus(403);
        $response->assertJsonPath('error.code', 'CAPABILITY_DENIED');
        // The gate must stop the WRITE, not merely the response.
        $this->assertSame(0, Medicine::query()->where('name', 'Lukast')->count());
    }

    /**
     * The resolver's guard that MedicineCatalogSettings::can() structurally cannot
     * express: the listing must not merely exist, it must be APPROVED. Otherwise
     * the catalog becomes a way around the directory's own moderation queue.
     */
    #[Test]
    public function a_business_whose_listing_is_not_approved_cannot_submit(): void
    {
        $this->actingAsBusiness(TradeRole::MANUFACTURER, status: 'pending');

        $this->setCapabilities([
            TradeRole::MANUFACTURER => [
                MedicineCapability::SUBMIT_MEDICINES => true,
                MedicineCapability::CLAIM_MEDICINES => false,
                MedicineCapability::CLAIM_COMPANY => true,
            ],
        ]);

        $response = $this->postJson('/api/v1/me/medicines/brands', $this->brandPayload());

        $response->assertStatus(403);
        $this->assertSame(0, Medicine::query()->where('name', 'Lukast')->count());
    }

    /** No listing at all → the same refusal, and never a 500. */
    #[Test]
    public function a_user_with_no_listing_cannot_submit(): void
    {
        Sanctum::actingAs($this->nonMemberUser());

        $response = $this->postJson('/api/v1/me/medicines/brands', $this->brandPayload());

        $response->assertStatus(403);
        $response->assertJsonPath('error.code', 'CAPABILITY_DENIED');
    }

    // -----------------------------------------------------------------
    // §7.2 — auto-approve vs queue
    // -----------------------------------------------------------------

    /** Default moderation is `queue`: the brand parks as pending, unpublished. */
    #[Test]
    public function a_submission_queues_by_default(): void
    {
        $this->actingAsBusiness(TradeRole::MANUFACTURER);
        $this->setCapabilities([
            TradeRole::MANUFACTURER => [MedicineCapability::SUBMIT_MEDICINES => true],
        ]);
        $this->setModeration(MedicineCapability::MODERATION_QUEUE, []);

        $response = $this->postJson('/api/v1/me/medicines/brands', $this->brandPayload());

        $response->assertCreated();
        $response->assertJsonPath('data.status', Medicine::STATUS_PENDING);
        $this->assertSame(Medicine::STATUS_PENDING, Medicine::query()->where('name', 'Lukast')->value('status'));
    }

    /**
     * `instant` publishes on the spot. This is the toggle that rendered, saved and
     * did NOTHING before Wave 2 (the service read its own orphan key). Pin it.
     */
    #[Test]
    public function a_submission_auto_approves_when_moderation_is_instant(): void
    {
        $this->actingAsBusiness(TradeRole::MANUFACTURER);
        $this->setCapabilities([
            TradeRole::MANUFACTURER => [MedicineCapability::SUBMIT_MEDICINES => true],
        ]);
        $this->setModeration(MedicineCapability::MODERATION_INSTANT, []);

        $response = $this->postJson('/api/v1/me/medicines/brands', $this->brandPayload());

        $response->assertCreated();
        $response->assertJsonPath('data.status', Medicine::STATUS_PUBLISHED);
        $this->assertNotNull(Medicine::query()->where('name', 'Lukast')->value('approved_at'));
    }

    /** §5.3 — MRP is the one compulsory tier on a member submission. */
    #[Test]
    public function a_submission_without_an_mrp_price_is_rejected(): void
    {
        $this->actingAsBusiness(TradeRole::MANUFACTURER);
        $this->setCapabilities([
            TradeRole::MANUFACTURER => [MedicineCapability::SUBMIT_MEDICINES => true],
        ]);

        $response = $this->postJson('/api/v1/me/medicines/brands', $this->brandPayload(['prices' => []]));

        $response->assertStatus(422);
        $response->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $response->assertJsonStructure(['error' => ['details' => ['prices']]]);
    }

    // -----------------------------------------------------------------
    // OWNERSHIP — PATCH me/medicines/brands/{id}
    // -----------------------------------------------------------------

    /**
     * The IDOR this whole layer exists to refuse. Manufacturer B passes every
     * OTHER gate on the way in — approved listing, role holds submit_medicines,
     * category grantable — and must still not touch Manufacturer A's brand.
     */
    #[Test]
    public function a_business_cannot_edit_another_businesses_brand(): void
    {
        $this->setCapabilities([
            TradeRole::MANUFACTURER => [MedicineCapability::SUBMIT_MEDICINES => true],
        ]);

        $ownerBusiness = $this->actingAsBusiness(TradeRole::MANUFACTURER);
        $brand = $this->postJson('/api/v1/me/medicines/brands', $this->brandPayload())
            ->assertCreated()
            ->json('data.id');

        // A DIFFERENT manufacturer, equally well-credentialed.
        $this->actingAsBusiness(TradeRole::MANUFACTURER);

        $response = $this->patchJson("/api/v1/me/medicines/brands/{$brand}", $this->brandPayload(['name' => 'Stolen']));

        $response->assertStatus(403);
        $response->assertJsonPath('error.code', 'CAPABILITY_DENIED');
        $this->assertSame('Lukast', Medicine::query()->whereKey($brand)->value('name'));
        $this->assertSame(
            $ownerBusiness->id,
            (int) Medicine::query()->whereKey($brand)->value('created_by_business_id'),
        );
    }

    /** The owner may edit their own brand. */
    #[Test]
    public function the_owner_can_edit_their_own_brand(): void
    {
        $this->setCapabilities([
            TradeRole::MANUFACTURER => [MedicineCapability::SUBMIT_MEDICINES => true],
        ]);

        $this->actingAsBusiness(TradeRole::MANUFACTURER);
        $brand = $this->postJson('/api/v1/me/medicines/brands', $this->brandPayload())
            ->assertCreated()
            ->json('data.id');

        $response = $this->patchJson("/api/v1/me/medicines/brands/{$brand}", $this->brandPayload(['name' => 'Lukast Forte']));

        $response->assertOk();
        $response->assertJsonPath('data.name', 'Lukast Forte');
    }

    /**
     * A MISSING brand must be refused with the SAME status as one that is not
     * yours — otherwise 404-vs-403 enumerates other businesses' unpublished
     * submissions one id at a time. See CapabilityDeniedException::notTheOwner().
     */
    #[Test]
    public function editing_a_nonexistent_brand_is_refused_identically_to_someone_elses(): void
    {
        $this->setCapabilities([
            TradeRole::MANUFACTURER => [MedicineCapability::SUBMIT_MEDICINES => true],
        ]);
        $this->actingAsBusiness(TradeRole::MANUFACTURER);

        $response = $this->patchJson('/api/v1/me/medicines/brands/999999', $this->brandPayload());

        $response->assertStatus(403);
        $response->assertJsonPath('error.code', 'CAPABILITY_DENIED');
    }

    /** My list shows only MY brands — never the other business's. */
    #[Test]
    public function my_brands_lists_only_my_own_submissions(): void
    {
        $this->setCapabilities([
            TradeRole::MANUFACTURER => [MedicineCapability::SUBMIT_MEDICINES => true],
        ]);

        $this->actingAsBusiness(TradeRole::MANUFACTURER);
        $this->postJson('/api/v1/me/medicines/brands', $this->brandPayload(['name' => 'Mine']))->assertCreated();

        $this->actingAsBusiness(TradeRole::MANUFACTURER);
        $this->postJson('/api/v1/me/medicines/brands', $this->brandPayload(['name' => 'Theirs']))->assertCreated();

        $response = $this->getJson('/api/v1/me/medicines/brands');

        $response->assertOk();
        $response->assertJsonCount(1, 'data.items');
        $response->assertJsonPath('data.items.0.name', 'Theirs');
        // The envelope's cursor meta, per repo convention.
        $response->assertJsonStructure(['meta' => ['next_cursor', 'prev_cursor', 'cursors' => ['next', 'prev']]]);
    }

    // -----------------------------------------------------------------
    // Medicine claims (the SUPPLY verb, §6.3)
    // -----------------------------------------------------------------

    #[Test]
    public function a_business_whose_matrix_forbids_claiming_cannot_claim(): void
    {
        $this->actingAsBusiness(TradeRole::MANUFACTURER);
        $this->setCapabilities([
            TradeRole::MANUFACTURER => [
                MedicineCapability::SUBMIT_MEDICINES => true,
                MedicineCapability::CLAIM_MEDICINES => false,
            ],
        ]);

        $response = $this->postJson('/api/v1/me/medicines/claims', [
            'medicine_id' => $this->publishedMedicine()->id,
        ]);

        $response->assertStatus(403);
        $response->assertJsonPath('error.code', 'CAPABILITY_DENIED');
        $this->assertSame(0, MedicineClaim::query()->count());
    }

    /** §7.2 — claim moderation is per CATEGORY, and the endpoint honours it. */
    #[Test]
    public function a_claim_auto_approves_when_the_category_is_instant(): void
    {
        $this->actingAsBusiness(TradeRole::RETAILER);
        $this->setCapabilities([
            TradeRole::RETAILER => [MedicineCapability::CLAIM_MEDICINES => true],
        ]);
        $this->setModeration(MedicineCapability::MODERATION_QUEUE, [TradeRole::RETAILER => MedicineCapability::MODERATION_INSTANT]);

        $response = $this->postJson('/api/v1/me/medicines/claims', [
            'medicine_id' => $this->publishedMedicine()->id,
            'own_price_npr' => '6.50',
        ]);

        $response->assertCreated();
        $response->assertJsonPath('data.status', MedicineClaim::STATUS_APPROVED);
        // decimal:2 casts to STRING — the client's parser takes num-or-string for
        // exactly this field, but the shape must not silently become a float.
        $response->assertJsonPath('data.own_price_npr', '6.50');
        // A real JSON boolean: the client casts `as bool?` and a 0/1 would throw.
        $this->assertTrue($response->json('data.is_available'));
    }

    #[Test]
    public function a_claim_queues_when_the_category_is_not_instant(): void
    {
        $this->actingAsBusiness(TradeRole::RETAILER);
        $this->setCapabilities([
            TradeRole::RETAILER => [MedicineCapability::CLAIM_MEDICINES => true],
        ]);
        $this->setModeration(MedicineCapability::MODERATION_QUEUE, [TradeRole::RETAILER => MedicineCapability::MODERATION_QUEUE]);

        $response = $this->postJson('/api/v1/me/medicines/claims', [
            'medicine_id' => $this->publishedMedicine()->id,
        ]);

        $response->assertCreated();
        $response->assertJsonPath('data.status', MedicineClaim::STATUS_PENDING);
    }

    /** An unpublished brand is not claimable — see the controller's rationale. */
    #[Test]
    public function an_unpublished_brand_cannot_be_claimed(): void
    {
        $this->actingAsBusiness(TradeRole::RETAILER);
        $this->setCapabilities([
            TradeRole::RETAILER => [MedicineCapability::CLAIM_MEDICINES => true],
        ]);

        $pending = Medicine::factory()->create(['status' => Medicine::STATUS_PENDING]);

        $response = $this->postJson('/api/v1/me/medicines/claims', ['medicine_id' => $pending->id]);

        $response->assertStatus(422);
        $this->assertSame(0, MedicineClaim::query()->count());
    }

    /**
     * Ownership on the claim write paths, via MedicineClaimPolicy — which Wave 1
     * shipped with ZERO callers, so nothing had ever exercised it.
     */
    #[Test]
    public function a_business_cannot_update_or_delete_another_businesses_claim(): void
    {
        $this->setCapabilities([
            TradeRole::RETAILER => [MedicineCapability::CLAIM_MEDICINES => true],
        ]);

        $this->actingAsBusiness(TradeRole::RETAILER);
        $claimId = $this->postJson('/api/v1/me/medicines/claims', [
            'medicine_id' => $this->publishedMedicine()->id,
        ])->assertCreated()->json('data.id');

        // A different retailer.
        $this->actingAsBusiness(TradeRole::RETAILER);

        $this->patchJson("/api/v1/me/medicines/claims/{$claimId}", ['is_available' => false])
            ->assertStatus(403);
        $this->deleteJson("/api/v1/me/medicines/claims/{$claimId}")
            ->assertStatus(403);

        $this->assertDatabaseHas('medicine_claims', ['id' => $claimId, 'is_available' => true]);
    }

    /**
     * DELETE must return `data` as a JSON OBJECT.
     *
     * The client declares the call `Future<void>` and never reads the body, but it
     * still runs `parseJsonMap`, which throws unless `data` is a map. A 204, an
     * empty body, or `ApiResponse::success([])` (which encodes as the JSON ARRAY
     * `[]`) would make every SUCCESSFUL unclaim surface to the user as "Unable to
     * remove this medicine."
     */
    #[Test]
    public function unclaim_deletes_the_row_and_returns_a_json_object(): void
    {
        $this->setCapabilities([
            TradeRole::RETAILER => [MedicineCapability::CLAIM_MEDICINES => true],
        ]);

        $this->actingAsBusiness(TradeRole::RETAILER);
        $claimId = $this->postJson('/api/v1/me/medicines/claims', [
            'medicine_id' => $this->publishedMedicine()->id,
        ])->assertCreated()->json('data.id');

        $response = $this->deleteJson("/api/v1/me/medicines/claims/{$claimId}");

        $response->assertOk();
        $response->assertJsonPath('data.deleted', true);
        $this->assertIsArray($response->json('data'));
        $this->assertArrayHasKey('id', $response->json('data'));
        $this->assertDatabaseMissing('medicine_claims', ['id' => $claimId]);
    }

    /** An APPROVED claim stays approved when its price/stock is nudged (§6.3). */
    #[Test]
    public function updating_an_approved_claim_does_not_send_it_back_to_the_queue(): void
    {
        $this->setCapabilities([
            TradeRole::RETAILER => [MedicineCapability::CLAIM_MEDICINES => true],
        ]);
        $this->setModeration(MedicineCapability::MODERATION_QUEUE, [TradeRole::RETAILER => MedicineCapability::MODERATION_INSTANT]);

        $this->actingAsBusiness(TradeRole::RETAILER);
        $claimId = $this->postJson('/api/v1/me/medicines/claims', [
            'medicine_id' => $this->publishedMedicine()->id,
        ])->assertCreated()->json('data.id');

        $response = $this->patchJson("/api/v1/me/medicines/claims/{$claimId}", ['is_available' => false]);

        $response->assertOk();
        $response->assertJsonPath('data.status', MedicineClaim::STATUS_APPROVED);
        $response->assertJsonPath('data.is_available', false);
    }

    // -----------------------------------------------------------------
    // Company claims (the IDENTITY verb, §6.3)
    // -----------------------------------------------------------------

    #[Test]
    public function a_business_whose_matrix_forbids_claiming_a_company_is_refused(): void
    {
        $this->actingAsBusiness(TradeRole::RETAILER);
        $this->setCapabilities([
            TradeRole::RETAILER => [
                MedicineCapability::CLAIM_MEDICINES => true,
                MedicineCapability::CLAIM_COMPANY => false,
            ],
        ]);

        $response = $this->postJson('/api/v1/me/medicines/company-claims', [
            'company_id' => Company::factory()->create()->id,
        ]);

        $response->assertStatus(403);
        $this->assertSame(0, CompanyClaim::query()->count());
    }

    /**
     * §7.2 — company claims are ALWAYS queued, and that is NOT overridable. Even
     * with brand submissions set to `instant`, the identity claim still parks as
     * pending, because it grants brand-editing rights over a whole company.
     */
    #[Test]
    public function a_company_claim_is_always_queued_even_when_moderation_is_instant(): void
    {
        $this->actingAsBusiness(TradeRole::MANUFACTURER);
        $this->setCapabilities([
            TradeRole::MANUFACTURER => [MedicineCapability::CLAIM_COMPANY => true],
        ]);
        $this->setModeration(MedicineCapability::MODERATION_INSTANT, [TradeRole::MANUFACTURER => MedicineCapability::MODERATION_INSTANT]);

        $response = $this->postJson('/api/v1/me/medicines/company-claims', [
            'company_id' => Company::factory()->create()->id,
        ]);

        $response->assertCreated();
        // A JSON object, not an empty envelope — the client runs parseJsonMap here
        // too, despite declaring the call Future<void>.
        $response->assertJsonPath('data.status', CompanyClaim::STATUS_PENDING);
        $this->assertNotNull($response->json('data.id'));
    }

    /** §6.3 — one company, at most one business. The rival claim is a 409. */
    #[Test]
    public function claiming_a_company_another_business_already_owns_is_a_conflict(): void
    {
        $this->setCapabilities([
            TradeRole::MANUFACTURER => [MedicineCapability::CLAIM_COMPANY => true],
        ]);

        $company = Company::factory()->create();

        $first = $this->actingAsBusiness(TradeRole::MANUFACTURER);
        $company->update([
            'business_listing_id' => $first->id,
            'business_listing_source' => $first->source,
        ]);

        $this->actingAsBusiness(TradeRole::MANUFACTURER);

        $response = $this->postJson('/api/v1/me/medicines/company-claims', ['company_id' => $company->id]);

        $response->assertStatus(409);
        $response->assertJsonPath('error.code', 'COMPANY_ALREADY_CLAIMED');
    }

    // -----------------------------------------------------------------
    // Module + auth gates
    // -----------------------------------------------------------------

    #[Test]
    public function the_contributor_endpoints_require_authentication(): void
    {
        $this->getJson('/api/v1/me/medicines/capabilities')->assertStatus(401);
        $this->postJson('/api/v1/me/medicines/brands', [])->assertStatus(401);
        $this->getJson('/api/v1/me/medicines/claims')->assertStatus(401);
    }

    /** `page_size` is clamped to the house 5–50 range, not taken at face value. */
    #[Test]
    public function my_brands_clamps_page_size(): void
    {
        $this->setCapabilities([
            TradeRole::MANUFACTURER => [MedicineCapability::SUBMIT_MEDICINES => true],
        ]);
        $this->actingAsBusiness(TradeRole::MANUFACTURER);

        foreach (range(1, 7) as $i) {
            $this->postJson('/api/v1/me/medicines/brands', $this->brandPayload(['name' => 'Brand '.$i]))
                ->assertCreated();
        }

        // Asks for 1000, must not get more than 50 (and here: no more than 5,
        // since the floor clamps a hostile `1` UP rather than down).
        $this->getJson('/api/v1/me/medicines/brands?page_size=1')
            ->assertOk()
            ->assertJsonCount(5, 'data.items');
    }
}
