<?php

namespace Tests\Feature\Medicines\Market;

use App\Models\AppSetting;
use App\Models\Company;
use App\Models\Medicine;
use App\Models\NcdaBusinessCategory;
use App\Services\Medicines\CapabilityResolver;
use App\Services\Medicines\CompanyClaimService;
use App\Services\Medicines\Exceptions\CapabilityDeniedException;
use App\Services\Medicines\MedicineCatalogSettings;
use App\Services\Medicines\MedicineClaimService;
use App\Support\Medicines\MedicineCapability;
use App\Support\Medicines\TradeRole;
use App\Support\Settings\Settings;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/**
 * Spec §14: "each capability × each business category × Settings on/off. A
 * retailer must NOT be able to submit a brand when the matrix says no."
 *
 * The gate is FAIL-CLOSED throughout: no listing, no category, an unapproved
 * listing, or a category the matrix has no opinion about all resolve to "denied".
 */
class CapabilityGateTest extends MarketTestCase
{
    /**
     * The §7.1 default matrix, asserted cell by cell — all 3 capabilities × all 4
     * fixed roles (+ Others). This is the truth table the spec ships.
     *
     * @return array<string, array{string, string, bool}>
     */
    public static function defaultMatrixProvider(): array
    {
        $cases = [];

        $expected = [
            TradeRole::MANUFACTURER => ['submit_medicines' => true, 'claim_medicines' => false, 'claim_company' => true],
            TradeRole::IMPORTER => ['submit_medicines' => true, 'claim_medicines' => true, 'claim_company' => true],
            TradeRole::WHOLESALER => ['submit_medicines' => false, 'claim_medicines' => true, 'claim_company' => false],
            TradeRole::RETAILER => ['submit_medicines' => false, 'claim_medicines' => true, 'claim_company' => false],
            TradeRole::OTHERS => ['submit_medicines' => false, 'claim_medicines' => false, 'claim_company' => false],
        ];

        foreach ($expected as $role => $capabilities) {
            foreach ($capabilities as $capability => $allowed) {
                $cases["{$role} may ".($allowed ? '' : 'NOT ')."{$capability}"] = [$role, $capability, $allowed];
            }
        }

        return $cases;
    }

    #[Test]
    #[DataProvider('defaultMatrixProvider')]
    public function the_default_capability_matrix_holds(string $role, string $capability, bool $allowed): void
    {
        $this->seedNcdaTradeRoles();
        $business = $this->ncdaBusiness($role);

        $this->assertSame(
            $allowed,
            $this->capabilities()->allows($business, $capability),
            "default matrix: {$role} / {$capability}",
        );
    }

    /**
     * Settings OFF — the headline case from the spec. Every role is stripped of
     * every capability and NOTHING gets through, including the roles that hold it
     * by default.
     */
    #[Test]
    public function turning_a_capability_off_in_settings_denies_it_for_that_role(): void
    {
        $this->seedNcdaTradeRoles();

        $this->setCapabilities([
            TradeRole::MANUFACTURER => [
                MedicineCapability::SUBMIT_MEDICINES => false,
                MedicineCapability::CLAIM_MEDICINES => false,
                MedicineCapability::CLAIM_COMPANY => false,
            ],
            TradeRole::RETAILER => [
                MedicineCapability::SUBMIT_MEDICINES => false,
                MedicineCapability::CLAIM_MEDICINES => false,
                MedicineCapability::CLAIM_COMPANY => false,
            ],
        ]);

        $manufacturer = $this->ncdaBusiness(TradeRole::MANUFACTURER);
        $retailer = $this->ncdaBusiness(TradeRole::RETAILER);

        // A Manufacturer submits + claims companies BY DEFAULT — settings win.
        $this->assertFalse($this->capabilities()->allows($manufacturer, MedicineCapability::SUBMIT_MEDICINES));
        $this->assertFalse($this->capabilities()->allows($manufacturer, MedicineCapability::CLAIM_COMPANY));

        // A Retailer claims medicines BY DEFAULT — settings win.
        $this->assertFalse($this->capabilities()->allows($retailer, MedicineCapability::CLAIM_MEDICINES));
    }

    /** Settings ON — a role can be GRANTED a capability it does not hold by default. */
    #[Test]
    public function turning_a_capability_on_in_settings_grants_it_for_that_role(): void
    {
        $this->seedNcdaTradeRoles();

        $this->setCapabilities([
            TradeRole::RETAILER => [
                MedicineCapability::SUBMIT_MEDICINES => true,
                MedicineCapability::CLAIM_MEDICINES => true,
                MedicineCapability::CLAIM_COMPANY => true,
            ],
        ]);

        $retailer = $this->ncdaBusiness(TradeRole::RETAILER);

        $this->assertTrue($this->capabilities()->allows($retailer, MedicineCapability::SUBMIT_MEDICINES));
        $this->assertTrue($this->capabilities()->allows($retailer, MedicineCapability::CLAIM_COMPANY));
    }

    /**
     * The spec's named example, driven through the SERVICE rather than only the
     * resolver — a gate nobody calls is not a gate.
     */
    #[Test]
    public function a_retailer_cannot_claim_a_company_when_the_matrix_says_no(): void
    {
        $this->seedNcdaTradeRoles();
        $retailer = $this->ncdaBusiness(TradeRole::RETAILER);
        $company = Company::factory()->create();

        $this->expectException(CapabilityDeniedException::class);

        app(CompanyClaimService::class)->submit($retailer, $company);
    }

    #[Test]
    public function a_manufacturer_cannot_claim_a_medicine_when_the_matrix_says_no(): void
    {
        $this->seedNcdaTradeRoles();
        // Manufacturer has claim_medicines = false by default.
        $manufacturer = $this->ncdaBusiness(TradeRole::MANUFACTURER);
        $medicine = Medicine::factory()->create();

        $this->expectException(CapabilityDeniedException::class);

        app(MedicineClaimService::class)->claim($manufacturer, $medicine);
    }

    #[Test]
    public function a_business_with_no_category_holds_no_capabilities(): void
    {
        $this->seedNcdaTradeRoles();

        $user = $this->nonMemberUser();
        \App\Models\NcdaBusinessListing::factory()->create([
            'user_id' => $user->id,
            'category_id' => null,
            'status' => 'active',
            'province_id' => null,
            'district_id' => null,
            'local_level_id' => null,
        ]);

        $business = $this->businesses()->forUser($user->id);

        $this->assertNotNull($business, 'a category-less business must still RESOLVE');
        $this->assertNull($business->categorySlug);

        foreach (MedicineCapability::all() as $capability) {
            $this->assertFalse($this->capabilities()->allows($business, $capability));
        }
    }

    /** A user with no listing at all. Fail-closed, no exception, no capabilities. */
    #[Test]
    public function a_user_with_no_business_holds_no_capabilities(): void
    {
        $user = $this->nonMemberUser();

        $this->assertNull($this->businesses()->forUser($user->id));

        foreach (MedicineCapability::all() as $capability) {
            $this->assertFalse($this->capabilities()->allows(null, $capability));
        }
    }

    /**
     * A listing still pending directory moderation cannot claim — otherwise the
     * claim queue becomes a way to bypass the listing queue.
     */
    #[Test]
    public function a_pending_listing_holds_no_capabilities(): void
    {
        $this->seedNcdaTradeRoles();

        $business = $this->ncdaBusiness(TradeRole::RETAILER, status: 'pending');

        $this->assertFalse($business->isApproved());
        $this->assertFalse($this->capabilities()->allows($business, MedicineCapability::CLAIM_MEDICINES));
    }

    /**
     * An admin-added optional category starts with NOTHING until settings grant it —
     * and settings CAN grant it (§7.1: the matrix rows are the four fixed categories
     * "+ any optional ones", and the Settings tab draws live checkboxes for them).
     *
     * This is the deny-BY-DEFAULT half of A.2, not deny-ALWAYS. A reader that denied
     * every non-fixed slug would let an admin tick `courier → claim_medicines`, save,
     * watch it redraw ticked, and silently never work.
     */
    #[Test]
    public function an_optional_category_is_denied_by_default_and_grantable_by_settings(): void
    {
        $this->seedNcdaTradeRoles();
        $business = $this->ncdaBusiness('courier');

        foreach (MedicineCapability::all() as $capability) {
            $this->assertFalse($this->capabilities()->allows($business, $capability));
        }

        $this->setCapabilities([
            'courier' => [MedicineCapability::CLAIM_MEDICINES => true],
        ]);

        $this->assertTrue($this->capabilities()->allows($business, MedicineCapability::CLAIM_MEDICINES));
        $this->assertFalse($this->capabilities()->allows($business, MedicineCapability::SUBMIT_MEDICINES));
    }

    /**
     * …but "optional" means a category that REALLY EXISTS and is ACTIVE. A.2's word is
     * UNKNOWN, and this is what unknown means: a settings row naming a category the
     * directory has never heard of grants nothing, and neither does one naming a
     * category an admin has since deactivated.
     *
     * Both are the realistic shapes of a stale `app_settings` row — the matrix outlives
     * the categories it names.
     */
    #[Test]
    public function an_unknown_or_deactivated_category_is_denied_even_when_a_settings_row_grants_it(): void
    {
        $this->seedNcdaTradeRoles();

        // 1. A slug naming no category at all.
        $this->setCapabilities([
            'totally-made-up-role' => [
                MedicineCapability::CLAIM_MEDICINES => true,
                MedicineCapability::SUBMIT_MEDICINES => true,
                MedicineCapability::CLAIM_COMPANY => true,
            ],
        ]);

        // The collapsed reader DROPS a non-grantable slug from the matrix entirely
        // rather than listing it as all-false — the deny is identical either way,
        // so assert the contract shape-agnostically: nothing this row named is
        // granted true.
        $this->assertSame(
            [],
            array_filter($this->capabilities()->matrix()['totally-made-up-role'] ?? []),
            'a settings row naming no real category must grant nothing',
        );

        // 2. A category that WAS real and granted, then deactivated. The grant must
        //    stop applying the moment the category leaves the directory.
        $business = $this->ncdaBusiness('pharmacy-college');
        $this->setCapabilities([
            'pharmacy-college' => [MedicineCapability::CLAIM_MEDICINES => true],
        ]);

        $this->assertTrue($this->capabilities()->allows($business, MedicineCapability::CLAIM_MEDICINES));

        NcdaBusinessCategory::query()
            ->where('slug', 'pharmacy-college')
            ->update(['is_active' => false]);

        $this->assertFalse(
            $this->capabilities()->allows($business, MedicineCapability::CLAIM_MEDICINES),
            'a deactivated category is no longer a registered category and holds nothing',
        );
    }

    /**
     * THE FAIL-OPEN REPRO, and the one that matters most: `others` is where listings
     * LAND when an admin deletes an optional category, so it accumulates real
     * businesses. A row written straight into `app_settings` — hostile, hand-edited,
     * restored from a backup, or left over from an older build — must not be able to
     * hand that bucket the right to claim a company.
     *
     * Written through AppSetting directly (NOT setMatrix) on purpose: the invariant
     * has to hold at the READ path, because a write-side guard only ever protects the
     * rows that went through it.
     */
    #[Test]
    public function others_is_denied_every_capability_even_when_a_stored_row_grants_them(): void
    {
        $this->seedNcdaTradeRoles();
        $business = $this->ncdaBusiness(TradeRole::OTHERS);

        AppSetting::updateValue(CapabilityResolver::KEY_CAPABILITIES, [
            'value_json' => [
                TradeRole::OTHERS => [
                    MedicineCapability::CLAIM_COMPANY => true,
                    MedicineCapability::CLAIM_MEDICINES => true,
                    MedicineCapability::SUBMIT_MEDICINES => true,
                ],
            ],
        ]);
        Settings::flushCache();

        foreach (MedicineCapability::all() as $capability) {
            $this->assertFalse(
                $this->capabilities()->allows($business, $capability),
                "`others` must be denied `{$capability}` whatever the settings row says",
            );
        }

        // …and the claim service refuses on the way in, not just the resolver.
        $this->expectException(CapabilityDeniedException::class);
        app(CompanyClaimService::class)->submit($business, Company::factory()->create());
    }

    /** Moderation is fail-closed for non-roles too — no `instant` lane for `others`. */
    #[Test]
    public function a_non_role_category_can_never_be_configured_instant(): void
    {
        $this->seedNcdaTradeRoles();
        $business = $this->ncdaBusiness(TradeRole::OTHERS);

        $this->setModeration('queue', [TradeRole::OTHERS => 'instant']);

        $this->assertFalse(
            $this->capabilities()->autoApproves($business, MedicineCapability::CLAIM_MEDICINES),
        );
    }

    #[Test]
    public function an_unknown_capability_name_is_denied(): void
    {
        $this->seedNcdaTradeRoles();
        $business = $this->ncdaBusiness(TradeRole::IMPORTER);

        $this->assertFalse($this->capabilities()->allows($business, 'delete_the_catalog'));
    }

    /**
     * WAVE-2 COLLAPSE (behaviour-preserving). CapabilityResolver no longer reads
     * the `medicines.capabilities` key itself — it delegates to the single reader,
     * MedicineCatalogSettings. This proves the collapse changed nothing an actor
     * can DO: for every (grantable role × capability), the resolver's gate over an
     * APPROVED business agrees exactly with what the settings reader intends — for
     * a NON-default truth table, so we assert configured values, not the defaults.
     */
    #[Test]
    public function the_collapsed_resolver_agrees_with_the_single_settings_reader_across_the_grid(): void
    {
        $this->seedNcdaTradeRoles();

        $this->setCapabilities([
            TradeRole::MANUFACTURER => [
                MedicineCapability::SUBMIT_MEDICINES => true,
                MedicineCapability::CLAIM_MEDICINES => true,   // granted (default: false)
                MedicineCapability::CLAIM_COMPANY => false,    // revoked (default: true)
            ],
            TradeRole::RETAILER => [
                MedicineCapability::SUBMIT_MEDICINES => true,  // granted (default: false)
                MedicineCapability::CLAIM_MEDICINES => false,  // revoked (default: true)
                MedicineCapability::CLAIM_COMPANY => false,
            ],
        ]);

        foreach (TradeRole::fixed() as $role) {
            $business = $this->ncdaBusiness($role);

            foreach (MedicineCapability::all() as $capability) {
                $this->assertSame(
                    MedicineCatalogSettings::can($role, $capability),
                    $this->capabilities()->allows($business, $capability),
                    "collapsed resolver must match the settings reader for {$role} / {$capability}",
                );
            }
        }
    }

    /**
     * The deny half of the grid, at the READ path: a non-grantable category
     * (`others`) is denied every capability EVEN when a stored settings row grants
     * it — written straight through AppSetting so the row genuinely contains the
     * grant, the way a hand-edit or a restored backup would. The resolver's own
     * source-aware gate rejects it before the reader is consulted, and the reader
     * agrees it is not grantable. This is the fail-closed direction the collapse
     * must not have widened.
     */
    #[Test]
    public function a_non_grantable_category_stays_denied_after_the_collapse(): void
    {
        $this->seedNcdaTradeRoles();
        $business = $this->ncdaBusiness(TradeRole::OTHERS);

        AppSetting::updateValue(CapabilityResolver::KEY_CAPABILITIES, [
            'value_json' => [
                TradeRole::OTHERS => array_fill_keys(MedicineCapability::all(), true),
            ],
        ]);
        Settings::flushCache();

        foreach (MedicineCapability::all() as $capability) {
            $this->assertFalse(
                $this->capabilities()->allows($business, $capability),
                "`others` must stay denied `{$capability}` after the collapse",
            );
            $this->assertFalse(
                MedicineCatalogSettings::can(TradeRole::OTHERS, $capability),
                "the single reader must also refuse `others` `{$capability}`",
            );
        }
    }
}
