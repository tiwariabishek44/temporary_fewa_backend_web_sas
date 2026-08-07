<?php

namespace Tests\Feature\Api\V1\Medicines;

use App\Models\AppSetting;
use App\Models\Company;
use App\Models\Generic;
use App\Models\Medicine;
use App\Models\MedicineClaim;
use App\Models\NcdaBusinessCategory;
use App\Models\NcdaBusinessListing;
use App\Models\User;
use App\Services\Medicines\MedicineCatalogSettings;
use App\Support\Settings\Settings;
use Laravel\Sanctum\Sanctum;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\InitializesNcdaTenant;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Wave 3 — `GET medicines/brands/{slug}/suppliers`, and §7.3 flags 5 and 6.
 *
 * ## The two flags are SEPARATE, and that is the point of this file
 * §7.3: "Supplier contact directory — **and, separately**, whether phone numbers
 * are shown to anonymous visitors or require login." So there are four states, and
 * the interesting one is `supplier_directory: ON` + `supplier_phone_requires_login:
 * ON` — the list is public, the numbers are not. A single combined flag could not
 * express it, and a test that only checked the page gate would not notice if the
 * phone gate silently stopped firing.
 *
 * ## Every phone assertion is on the RESPONSE BODY
 * The number is dropped in SupplierDirectoryService, so a redacted response
 * genuinely does not contain it. Asserting `assertStringNotContainsString($phone)`
 * on the raw content is what separates "withheld" from "rendered as hidden".
 *
 * SOURCE-AWARENESS: every listing here lives in `ncda_business_listings`, the FORK
 * NCDA actually runs. A supplier directory that resolved against `business_listings`
 * would return an empty list on the one tenant that has the module — the exact
 * silent no-op §6.5 exists to prevent.
 */
class SuppliersApiTest extends TestCase
{
    use InitializesNcdaTenant, RefreshDatabase;

    private const PHONE = '+9779812345678';

    private Medicine $medicine;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
        ]);

        $this->initializeNcdaTenant();

        AppSetting::query()->updateOrCreate(['key' => 'modules.medicines'], ['value_bool' => true]);
        Settings::flushCache();

        $generic = Generic::factory()->create(['name' => 'Montelukast', 'slug' => 'montelukast']);
        $company = Company::factory()->create(['name' => 'Magnus Pharma', 'slug' => 'magnus-pharma']);

        $this->medicine = Medicine::factory()->create([
            'name' => 'Lukast 4mg',
            'slug' => 'lukast-4mg',
            'generic_id' => $generic->id,
            'company_id' => $company->id,
            'status' => Medicine::STATUS_PUBLISHED,
            'is_active' => true,
        ]);
    }

    private function setVisibility(array $overrides): void
    {
        MedicineCatalogSettings::savePublicVisibility(
            array_merge(MedicineCatalogSettings::defaultPublicVisibility(), $overrides)
        );
    }

    /**
     * A business in the NCDA FORK with an approved, available claim on the brand.
     * Location ids are left null on purpose — `districts`/`local_levels` are
     * reference data with no factories, and the location label is not what this
     * file is testing.
     */
    private function seedSupplier(
        string $status = NcdaBusinessListing::STATUS_ACTIVE,
        string $claimStatus = MedicineClaim::STATUS_APPROVED,
        bool $isAvailable = true,
    ): NcdaBusinessListing {
        $category = NcdaBusinessCategory::factory()->create([
            'name_en' => 'Wholesaler / Supplier',
            'slug' => MedicineCatalogSettings::CATEGORY_WHOLESALER,
        ]);

        $listing = NcdaBusinessListing::factory()->create([
            'business_name' => 'Everest Distributors',
            'phone_primary' => self::PHONE,
            'category_id' => $category->id,
            'status' => $status,
            'province_id' => null,
            'district_id' => null,
            'local_level_id' => null,
        ]);

        MedicineClaim::factory()->create([
            'medicine_id' => $this->medicine->id,
            'business_listing_id' => $listing->id,
            'business_source' => 'ncda_business_listings',
            'business_name' => $listing->business_name,
            'user_id' => $listing->user_id,
            'status' => $claimStatus,
            'is_available' => $isAvailable,
            'approved_at' => now(),
        ]);

        return $listing;
    }

    private function url(): string
    {
        return '/api/v1/medicines/brands/lukast-4mg/suppliers';
    }

    // ── Flag 5: supplier_directory ───────────────────────────────────────────

    public function test_flag_supplier_directory_off_refuses_anonymous_visitors(): void
    {
        $this->seedSupplier();
        $this->setVisibility(['supplier_directory' => false]);

        $r = $this->getJson($this->url())->assertForbidden();
        $r->assertJsonPath('error.code', 'medicines_not_public');

        // Nothing about the supplier leaks in the refusal body either.
        $this->assertStringNotContainsString('Everest Distributors', $r->getContent());
        $this->assertStringNotContainsString(self::PHONE, $r->getContent());
    }

    public function test_flag_supplier_directory_off_still_serves_an_authenticated_viewer(): void
    {
        $this->seedSupplier();
        $this->setVisibility(['supplier_directory' => false]);

        Sanctum::actingAs(User::factory()->create());

        $this->getJson($this->url())->assertOk()
            ->assertJsonPath('data.items.0.name', 'Everest Distributors');
    }

    public function test_flag_supplier_directory_on_lists_suppliers_to_anonymous_visitors(): void
    {
        $this->seedSupplier();
        $this->setVisibility(['supplier_directory' => true, 'supplier_phone_requires_login' => false]);

        $r = $this->getJson($this->url())->assertOk();

        $r->assertJsonPath('data.items.0.name', 'Everest Distributors');
        // Source-awareness: resolved through the FORK, not the generic table.
        $r->assertJsonPath('data.items.0.source', 'ncda_business_listings');
        $r->assertJsonPath('data.items.0.category_slug', MedicineCatalogSettings::CATEGORY_WHOLESALER);
        $r->assertJsonPath('data.brand.slug', 'lukast-4mg');
    }

    // ── Flag 6: supplier_phone_requires_login — the SEPARATE gate ─────────────

    /**
     * THE combination the two-flag design exists for: the directory is public, the
     * phone numbers are not.
     */
    public function test_phone_requires_login_withholds_the_number_while_the_list_stays_public(): void
    {
        $this->seedSupplier();
        $this->setVisibility(['supplier_directory' => true, 'supplier_phone_requires_login' => true]);

        $r = $this->getJson($this->url())->assertOk();

        // The list itself is served — the flags really are independent.
        $r->assertJsonPath('data.items.0.name', 'Everest Distributors');

        // The number is GONE from the payload, not merely flagged. This is the
        // assertion that makes the flag a data gate.
        $this->assertStringNotContainsString(self::PHONE, $r->getContent());

        // Appendix B decision #4: redacted rows OMIT `phone` entirely — they do not
        // send it as null, and they carry no per-row redaction flag.
        $this->assertArrayNotHasKey('phone', $r->json('data.items.0'));
        $this->assertArrayNotHasKey('contact_requires_login', $r->json('data.items.0'));
        $this->assertArrayNotHasKey('contact_redacted', $r->json('data.items.0'));

        // ONE spelling of the signal, on meta, list-level.
        $r->assertJsonPath('meta.contacts_redacted', true);
        $r->assertJsonPath('meta.contacts_require_login', true);
    }

    public function test_phone_requires_login_does_not_withhold_from_an_authenticated_viewer(): void
    {
        $this->seedSupplier();
        $this->setVisibility(['supplier_directory' => true, 'supplier_phone_requires_login' => true]);

        Sanctum::actingAs(User::factory()->create());

        $r = $this->getJson($this->url())->assertOk();

        // The flag is literally named "requires LOGIN" — logging in must satisfy it,
        // or the setting is just "never show phones".
        $r->assertJsonPath('data.items.0.phone', self::PHONE);
        $r->assertJsonPath('meta.contacts_redacted', false);
        $r->assertJsonPath('meta.contacts_require_login', false);
    }

    public function test_phone_is_shown_to_anonymous_visitors_when_login_is_not_required(): void
    {
        $this->seedSupplier();
        $this->setVisibility(['supplier_directory' => true, 'supplier_phone_requires_login' => false]);

        $r = $this->getJson($this->url())->assertOk();

        $r->assertJsonPath('data.items.0.phone', self::PHONE);
        $r->assertJsonPath('meta.contacts_redacted', false);
        $r->assertJsonPath('meta.contacts_require_login', false);
    }

    // ── Which claims count as "stocking" ─────────────────────────────────────

    public function test_a_pending_claim_is_not_a_public_supplier(): void
    {
        $this->seedSupplier(claimStatus: MedicineClaim::STATUS_PENDING);
        $this->setVisibility(['supplier_directory' => true]);

        $r = $this->getJson($this->url())->assertOk();

        // A pending claim is an unverified assertion. Publishing it would let any
        // business appear as a supplier of anything simply by claiming it.
        $this->assertSame([], $r->json('data.items'));
    }

    public function test_an_approved_but_unavailable_claim_is_not_a_public_supplier(): void
    {
        $this->seedSupplier(isAvailable: false);
        $this->setVisibility(['supplier_directory' => true]);

        $r = $this->getJson($this->url())->assertOk();

        // The supplier's own `is_available` toggle is them saying "not right now".
        $this->assertSame([], $r->json('data.items'));
    }

    public function test_suppliers_of_an_unpublished_brand_are_not_reachable(): void
    {
        $this->seedSupplier();
        $this->setVisibility(['supplier_directory' => true]);

        $this->medicine->update(['status' => Medicine::STATUS_PENDING]);

        // Not merely an empty list: the supplier route must not confirm that an
        // unpublished brand exists.
        $this->getJson($this->url())->assertNotFound();
    }

    public function test_page_size_is_clamped_to_the_house_range(): void
    {
        $this->seedSupplier();
        $this->setVisibility(['supplier_directory' => true]);

        $this->getJson($this->url().'?page_size=9999')->assertOk()
            ->assertJsonPath('meta.page_size', 50);

        $this->getJson($this->url().'?page_size=1')->assertOk()
            ->assertJsonPath('meta.page_size', 5);
    }
}
