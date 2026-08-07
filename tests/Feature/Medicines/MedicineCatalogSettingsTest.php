<?php

namespace Tests\Feature\Medicines;

use App\Models\AppSetting;
use App\Models\BusinessCategory;
use App\Services\Medicines\MedicineCatalogSettings as S;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Medicine Catalog v2 settings (spec §7). The storage contract every other
 * track reads through: five `medicines.*` app_settings rows, read via
 * Settings::get(), written via AppSetting::updateValue() + flushCache().
 */
class MedicineCatalogSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    public function test_capability_defaults_match_the_spec_table(): void
    {
        $caps = S::capabilities();

        // §7.1: manufacturer submits + claims company, but does not claim medicines.
        $this->assertTrue($caps[S::CATEGORY_MANUFACTURER][S::CAP_SUBMIT_MEDICINES]);
        $this->assertFalse($caps[S::CATEGORY_MANUFACTURER][S::CAP_CLAIM_MEDICINES]);
        $this->assertTrue($caps[S::CATEGORY_MANUFACTURER][S::CAP_CLAIM_COMPANY]);

        // Importer does all three.
        $this->assertTrue($caps[S::CATEGORY_IMPORTER][S::CAP_SUBMIT_MEDICINES]);
        $this->assertTrue($caps[S::CATEGORY_IMPORTER][S::CAP_CLAIM_MEDICINES]);
        $this->assertTrue($caps[S::CATEGORY_IMPORTER][S::CAP_CLAIM_COMPANY]);

        // Wholesaler + retailer claim medicines only.
        foreach ([S::CATEGORY_WHOLESALER, S::CATEGORY_RETAILER] as $slug) {
            $this->assertFalse($caps[$slug][S::CAP_SUBMIT_MEDICINES]);
            $this->assertTrue($caps[$slug][S::CAP_CLAIM_MEDICINES]);
            $this->assertFalse($caps[$slug][S::CAP_CLAIM_COMPANY]);
        }
    }

    public function test_unknown_or_missing_category_is_denied_everything(): void
    {
        $this->assertFalse(S::can(null, S::CAP_SUBMIT_MEDICINES));
        $this->assertFalse(S::can('', S::CAP_SUBMIT_MEDICINES));
        $this->assertFalse(S::can(S::CATEGORY_OTHERS, S::CAP_SUBMIT_MEDICINES));
        $this->assertFalse(S::can('pharmacy-college', S::CAP_CLAIM_MEDICINES));
        $this->assertFalse(S::can(S::CATEGORY_IMPORTER, 'delete_everything'));
    }

    public function test_capabilities_can_be_saved_and_are_read_back(): void
    {
        S::saveCapabilities([
            S::CATEGORY_RETAILER => [
                S::CAP_SUBMIT_MEDICINES => true,
                S::CAP_CLAIM_MEDICINES => true,
                S::CAP_CLAIM_COMPANY => false,
            ],
        ]);

        $this->assertTrue(S::can(S::CATEGORY_RETAILER, S::CAP_SUBMIT_MEDICINES));
        $this->assertFalse(S::can(S::CATEGORY_RETAILER, S::CAP_CLAIM_COMPANY));

        // Untouched rows keep their defaults.
        $this->assertTrue(S::can(S::CATEGORY_IMPORTER, S::CAP_SUBMIT_MEDICINES));

        // Stored as one JSON row under the frozen key.
        $row = AppSetting::query()->where('key', S::KEY_CAPABILITIES)->firstOrFail();
        $this->assertIsArray($row->value_json);
        $this->assertTrue($row->value_json[S::CATEGORY_RETAILER][S::CAP_SUBMIT_MEDICINES]);
    }

    public function test_capabilities_for_returns_a_full_row(): void
    {
        $this->assertSame([
            S::CAP_SUBMIT_MEDICINES => false,
            S::CAP_CLAIM_MEDICINES => true,
            S::CAP_CLAIM_COMPANY => false,
        ], S::capabilitiesFor(S::CATEGORY_WHOLESALER));

        $this->assertSame([
            S::CAP_SUBMIT_MEDICINES => false,
            S::CAP_CLAIM_MEDICINES => false,
            S::CAP_CLAIM_COMPANY => false,
        ], S::capabilitiesFor(null));
    }

    public function test_moderation_defaults_to_queue_everywhere(): void
    {
        $this->assertSame(S::MODERATION_QUEUE, S::moderationFor(S::MOD_BRAND_SUBMISSIONS));
        $this->assertSame(S::MODERATION_QUEUE, S::moderationFor(S::MOD_COMPANY_CLAIMS));
        $this->assertSame(S::MODERATION_QUEUE, S::moderationFor(S::MOD_MEDICINE_CLAIMS, S::CATEGORY_RETAILER));
        $this->assertFalse(S::autoApproves(S::MOD_BRAND_SUBMISSIONS));
    }

    public function test_medicine_claim_moderation_is_per_category(): void
    {
        S::saveModeration([
            S::MOD_BRAND_SUBMISSIONS => S::MODERATION_INSTANT,
            S::MOD_MEDICINE_CLAIMS => [
                S::CATEGORY_WHOLESALER => S::MODERATION_INSTANT,
                S::CATEGORY_RETAILER => S::MODERATION_QUEUE,
            ],
        ]);

        $this->assertTrue(S::autoApproves(S::MOD_BRAND_SUBMISSIONS));
        $this->assertTrue(S::autoApproves(S::MOD_MEDICINE_CLAIMS, S::CATEGORY_WHOLESALER));
        $this->assertFalse(S::autoApproves(S::MOD_MEDICINE_CLAIMS, S::CATEGORY_RETAILER));

        // Unknown category → queue (deny-by-default).
        $this->assertFalse(S::autoApproves(S::MOD_MEDICINE_CLAIMS, 'unknown'));
        $this->assertFalse(S::autoApproves(S::MOD_MEDICINE_CLAIMS, null));
    }

    public function test_company_claims_are_always_queued_even_if_the_stored_value_says_instant(): void
    {
        // Tamper with the row directly — a reader must never trust it (§7.2).
        AppSetting::updateValue(S::KEY_MODERATION, ['value_json' => [
            S::MOD_BRAND_SUBMISSIONS => S::MODERATION_QUEUE,
            S::MOD_COMPANY_CLAIMS => S::MODERATION_INSTANT,
            S::MOD_MEDICINE_CLAIMS => [],
        ]]);
        \App\Support\Settings\Settings::flushCache();

        $this->assertSame(S::MODERATION_QUEUE, S::moderationFor(S::MOD_COMPANY_CLAIMS));
        $this->assertFalse(S::autoApproves(S::MOD_COMPANY_CLAIMS));
        $this->assertSame(S::MODERATION_QUEUE, S::moderation()[S::MOD_COMPANY_CLAIMS]);
    }

    public function test_public_visibility_defaults_and_round_trip(): void
    {
        $this->assertTrue(S::isPubliclyVisible('generic_library'));
        $this->assertTrue(S::isPubliclyVisible('definitions'));
        $this->assertTrue(S::supplierPhoneRequiresLogin());
        $this->assertFalse(S::isPubliclyVisible('not_a_key'));

        S::savePublicVisibility([
            'generic_library' => true,
            'definitions' => false,
            'brands' => false,
            'companies' => true,
            'supplier_directory' => false,
            'supplier_phone_requires_login' => false,
        ]);

        $this->assertTrue(S::isPubliclyVisible('generic_library'));
        $this->assertFalse(S::isPubliclyVisible('definitions'));
        $this->assertFalse(S::isPubliclyVisible('supplier_directory'));
        $this->assertFalse(S::supplierPhoneRequiresLogin());
    }

    public function test_communication_defaults_match_the_spec_matrix(): void
    {
        // §7.4 rows: manufacturer → importer, wholesaler.
        $this->assertTrue(S::mayMessage(S::CATEGORY_MANUFACTURER, S::CATEGORY_IMPORTER));
        $this->assertTrue(S::mayMessage(S::CATEGORY_MANUFACTURER, S::CATEGORY_WHOLESALER));
        $this->assertFalse(S::mayMessage(S::CATEGORY_MANUFACTURER, S::CATEGORY_RETAILER));

        // Retailer → everyone but itself.
        $this->assertTrue(S::mayMessage(S::CATEGORY_RETAILER, S::CATEGORY_MANUFACTURER));
        $this->assertTrue(S::mayMessage(S::CATEGORY_RETAILER, S::CATEGORY_IMPORTER));
        $this->assertTrue(S::mayMessage(S::CATEGORY_RETAILER, S::CATEGORY_WHOLESALER));
        $this->assertFalse(S::mayMessage(S::CATEGORY_RETAILER, S::CATEGORY_RETAILER));

        // Wholesaler → importer + retailer, but not manufacturer.
        $this->assertTrue(S::mayMessage(S::CATEGORY_WHOLESALER, S::CATEGORY_IMPORTER));
        $this->assertTrue(S::mayMessage(S::CATEGORY_WHOLESALER, S::CATEGORY_RETAILER));
        $this->assertFalse(S::mayMessage(S::CATEGORY_WHOLESALER, S::CATEGORY_MANUFACTURER));

        $this->assertFalse(S::mayMessage(null, S::CATEGORY_RETAILER));
        $this->assertFalse(S::mayMessage(S::CATEGORY_RETAILER, null));
        $this->assertFalse(S::mayMessage('unknown', S::CATEGORY_RETAILER));
    }

    public function test_communication_is_editable_in_one_direction_only(): void
    {
        S::saveCommunication([
            S::CATEGORY_MANUFACTURER => [S::CATEGORY_RETAILER => true],
            S::CATEGORY_RETAILER => [S::CATEGORY_MANUFACTURER => false],
        ]);

        $this->assertTrue(S::mayMessage(S::CATEGORY_MANUFACTURER, S::CATEGORY_RETAILER));
        $this->assertFalse(S::mayMessage(S::CATEGORY_RETAILER, S::CATEGORY_MANUFACTURER));
    }

    public function test_saving_communication_forces_the_diagonal_off(): void
    {
        S::saveCommunication([
            S::CATEGORY_RETAILER => [S::CATEGORY_RETAILER => true],
        ]);

        $this->assertFalse(S::mayMessage(S::CATEGORY_RETAILER, S::CATEGORY_RETAILER));
    }

    public function test_catalog_defaults_round_trip_and_mrp_is_never_droppable(): void
    {
        $this->assertSame(['wholesale', 'retail', 'mrp'], S::defaultPriceTiers());
        $this->assertTrue(S::membersMayProposeCompanies());
        $this->assertTrue(S::requireGenericOnSubmission());

        // MRP is compulsory on every brand (§5.3) — dropping it is not allowed.
        S::saveCatalogDefaults([
            'default_price_tiers' => ['retail'],
            'members_may_propose_companies' => false,
            'require_generic_on_submission' => false,
        ]);

        $this->assertSame(['retail', 'mrp'], S::defaultPriceTiers());
        $this->assertFalse(S::membersMayProposeCompanies());
        $this->assertFalse(S::requireGenericOnSubmission());
    }

    public function test_the_reader_drops_price_tiers_that_are_not_real(): void
    {
        // The row can be edited outside the UI (tinker, a bad import, a future
        // migration). Track C builds the add-brand form straight off this list,
        // so an unknown tier here would have no `price_tiers` row behind it.
        AppSetting::updateValue(S::KEY_CATALOG_DEFAULTS, ['value_json' => [
            'default_price_tiers' => ['retail', 'not-a-real-tier', 'DROP TABLE', 42],
        ]]);
        \App\Support\Settings\Settings::flushCache();

        $this->assertSame(['retail', 'mrp'], S::defaultPriceTiers());
    }

    public function test_the_writer_drops_price_tiers_that_are_not_real(): void
    {
        S::saveCatalogDefaults(['default_price_tiers' => ['wholesale', 'bogus']]);

        $this->assertSame(['wholesale', 'mrp'], S::defaultPriceTiers());
    }

    // ── Hostile persisted values (Appendix A.2 — enforced in the READER) ──
    //
    // Every test below writes the hostile value STRAIGHT ONTO THE ROW with
    // updateOrCreate(), bypassing MedicineCatalogSettings' own setters entirely.
    // That is the point: a UI guard or a writer guard is not a guard. The row can
    // arrive from tinker, a bad import, an older build, or a hand-edit, and the
    // reader is the only thing standing between it and a granted permission.

    public function test_the_reader_denies_others_every_capability_even_when_the_row_grants_them(): void
    {
        // `others` is the reassignment target when an optional category is deleted
        // (§6.1), so it accumulates real listings over time — the one direction
        // where fail-open silently hands a growing pile of businesses rights they
        // were never granted.
        $this->persistHostile(S::KEY_CAPABILITIES, [
            S::CATEGORY_OTHERS => [
                S::CAP_SUBMIT_MEDICINES => true,
                S::CAP_CLAIM_MEDICINES => true,
                S::CAP_CLAIM_COMPANY => true,
            ],
        ]);

        $this->assertFalse(S::can(S::CATEGORY_OTHERS, S::CAP_SUBMIT_MEDICINES));
        $this->assertFalse(S::can(S::CATEGORY_OTHERS, S::CAP_CLAIM_MEDICINES));
        $this->assertFalse(S::can(S::CATEGORY_OTHERS, S::CAP_CLAIM_COMPANY));

        $this->assertSame([
            S::CAP_SUBMIT_MEDICINES => false,
            S::CAP_CLAIM_MEDICINES => false,
            S::CAP_CLAIM_COMPANY => false,
        ], S::capabilitiesFor(S::CATEGORY_OTHERS));

        // The row is not merely overridden — it never enters the matrix.
        $this->assertArrayNotHasKey(S::CATEGORY_OTHERS, S::capabilities());
    }

    /**
     * THE OTHER HALF OF THE REPRO. "Not `others`" is NOT the same test as "known".
     *
     * A slug that no category row backs — an invented one, or a stale row left by a
     * category that was later deleted — is "unknown" in A.2's sense and is denied
     * EVEN WHEN THE ROW EXPLICITLY GRANTS IT. A gate that only excludes `others`
     * still hands `totally-made-up-role` a capability, which is exactly what the
     * reviewer reproduced.
     */
    public function test_the_reader_denies_an_unknown_slug_even_when_the_row_grants_it(): void
    {
        // No BusinessCategory backs either slug.
        $this->persistHostile(S::KEY_CAPABILITIES, [
            'totally-made-up-role' => [
                S::CAP_SUBMIT_MEDICINES => true,
                S::CAP_CLAIM_MEDICINES => true,
                S::CAP_CLAIM_COMPANY => true,
            ],
            'deleted-last-year' => [S::CAP_CLAIM_COMPANY => true],
        ]);

        foreach (S::capabilityKeys() as $cap) {
            $this->assertFalse(S::can('totally-made-up-role', $cap));
            $this->assertFalse(S::can('deleted-last-year', $cap));
        }

        $this->assertArrayNotHasKey('totally-made-up-role', S::capabilities());
    }

    /** A category that exists but is DEACTIVATED is no longer grantable either. */
    public function test_the_reader_denies_a_deactivated_category_even_when_the_row_grants_it(): void
    {
        $this->seedCategory('retired-wing', active: false);

        $this->persistHostile(S::KEY_CAPABILITIES, [
            'retired-wing' => [S::CAP_CLAIM_MEDICINES => true],
        ]);

        $this->assertFalse(S::can('retired-wing', S::CAP_CLAIM_MEDICINES));
    }

    /**
     * The spec MANDATES admin-addable optional categories as extra matrix rows
     * (§6.1 "plus admin-addable optional categories"; §7.1 "Rows = the 4 fixed
     * business categories (+ any optional ones)") — so a REAL, ACTIVE optional
     * category must stay grantable, or an admin ticks a box for their own category,
     * saves, sees it redrawn ticked, and the reader denies it forever.
     *
     * What must NOT be grantable is `others`: it is the orphan-reassignment fallback
     * a listing lands in when its category is DELETED, so honouring a grant for it
     * would hand capabilities to businesses precisely because an admin removed their
     * category.
     */
    public function test_a_real_optional_category_stays_grantable_but_others_never_is(): void
    {
        $this->seedCategory('pharmacy-college');

        S::saveCapabilities([
            'pharmacy-college' => [S::CAP_CLAIM_MEDICINES => true],
            S::CATEGORY_OTHERS => [S::CAP_CLAIM_MEDICINES => true, S::CAP_CLAIM_COMPANY => true],
            S::CATEGORY_RETAILER => [S::CAP_CLAIM_MEDICINES => true],
        ]);

        // The optional category an admin added works — that is the feature.
        $this->assertTrue(S::can('pharmacy-college', S::CAP_CLAIM_MEDICINES));
        $this->assertFalse(S::can('pharmacy-college', S::CAP_SUBMIT_MEDICINES));
        $this->assertTrue(S::can(S::CATEGORY_RETAILER, S::CAP_CLAIM_MEDICINES));

        // `others` is denied, and the row does not even claim the grant.
        $this->assertFalse(S::can(S::CATEGORY_OTHERS, S::CAP_CLAIM_MEDICINES));
        $this->assertArrayNotHasKey(S::CATEGORY_OTHERS, S::capabilities());

        $stored = AppSetting::query()->where('key', S::KEY_CAPABILITIES)->firstOrFail()->value_json;
        $this->assertArrayNotHasKey(S::CATEGORY_OTHERS, $stored);
        $this->assertArrayHasKey('pharmacy-college', $stored);
    }

    /** The four fixed roles resolve from CONSTANTS — even in a tenant that seeded none. */
    public function test_the_fixed_trade_roles_are_grantable_without_any_category_rows(): void
    {
        $this->assertSame([], BusinessCategory::query()->pluck('slug')->all());

        $this->assertTrue(S::can(S::CATEGORY_IMPORTER, S::CAP_SUBMIT_MEDICINES));
        $this->assertTrue(S::can(S::CATEGORY_RETAILER, S::CAP_CLAIM_MEDICINES));
    }

    public function test_the_reader_forces_the_communication_diagonal_off_even_when_the_row_opens_it(): void
    {
        // saveCommunication() forces the diagonal off, so the ONLY way this row
        // exists is a write that skipped it — exactly the case that matters.
        $this->persistHostile(S::KEY_COMMUNICATION, [
            S::CATEGORY_RETAILER => [S::CATEGORY_RETAILER => true],
            S::CATEGORY_MANUFACTURER => [S::CATEGORY_MANUFACTURER => true],
        ]);

        $this->assertFalse(S::mayMessage(S::CATEGORY_RETAILER, S::CATEGORY_RETAILER));
        $this->assertFalse(S::mayMessage(S::CATEGORY_MANUFACTURER, S::CATEGORY_MANUFACTURER));

        $this->assertFalse(S::communication()[S::CATEGORY_RETAILER][S::CATEGORY_RETAILER]);
    }

    public function test_the_reader_denies_message_routes_to_and_from_others_and_unknown_slugs(): void
    {
        $this->seedCategory('pharmacy-college');

        $this->persistHostile(S::KEY_COMMUNICATION, [
            S::CATEGORY_OTHERS => [S::CATEGORY_RETAILER => true],
            S::CATEGORY_RETAILER => [S::CATEGORY_OTHERS => true],
            'pharmacy-college' => [S::CATEGORY_MANUFACTURER => true],
            'totally-made-up-role' => [S::CATEGORY_MANUFACTURER => true],
            S::CATEGORY_MANUFACTURER => ['totally-made-up-role' => true],
        ]);

        // `others` — denied in both directions.
        $this->assertFalse(S::mayMessage(S::CATEGORY_OTHERS, S::CATEGORY_RETAILER));
        $this->assertFalse(S::mayMessage(S::CATEGORY_RETAILER, S::CATEGORY_OTHERS));

        // An unknown slug — denied in both directions too.
        $this->assertFalse(S::mayMessage('totally-made-up-role', S::CATEGORY_MANUFACTURER));
        $this->assertFalse(S::mayMessage(S::CATEGORY_MANUFACTURER, 'totally-made-up-role'));

        // A REAL optional admin-added category is a legitimate row and may message.
        $this->assertTrue(S::mayMessage('pharmacy-college', S::CATEGORY_MANUFACTURER));

        $this->assertArrayNotHasKey(S::CATEGORY_OTHERS, S::communication());
        $this->assertArrayNotHasKey('totally-made-up-role', S::communication());
    }

    public function test_the_reader_always_queues_medicine_claims_for_others_and_unknown_slugs(): void
    {
        $this->seedCategory('pharmacy-college');

        $this->persistHostile(S::KEY_MODERATION, [
            S::MOD_BRAND_SUBMISSIONS => S::MODERATION_QUEUE,
            S::MOD_MEDICINE_CLAIMS => [
                S::CATEGORY_OTHERS => S::MODERATION_INSTANT,
                'totally-made-up-role' => S::MODERATION_INSTANT,
                'pharmacy-college' => S::MODERATION_INSTANT,
                S::CATEGORY_RETAILER => S::MODERATION_INSTANT,
            ],
        ]);

        // Neither `others` nor an unknown slug can ever auto-approve, whatever the
        // row says — instant-publish for a category nobody can actually hold is a
        // moderation bypass waiting for a matching capability bug.
        $this->assertFalse(S::autoApproves(S::MOD_MEDICINE_CLAIMS, S::CATEGORY_OTHERS));
        $this->assertFalse(S::autoApproves(S::MOD_MEDICINE_CLAIMS, 'totally-made-up-role'));

        // A real category — fixed or optional — may be configured to publish
        // instantly. That is the setting doing its job, not a hole.
        $this->assertTrue(S::autoApproves(S::MOD_MEDICINE_CLAIMS, S::CATEGORY_RETAILER));
        $this->assertTrue(S::autoApproves(S::MOD_MEDICINE_CLAIMS, 'pharmacy-college'));
    }

    public function test_the_reader_puts_mrp_back_when_the_row_removes_it_entirely(): void
    {
        $this->persistHostile(S::KEY_CATALOG_DEFAULTS, ['default_price_tiers' => ['wholesale']]);

        $this->assertContains(S::TIER_MRP, S::defaultPriceTiers());
        $this->assertSame(['wholesale', S::TIER_MRP], S::defaultPriceTiers());

        // Even an empty list cannot drop it (§5.3: compulsory on every brand).
        $this->persistHostile(S::KEY_CATALOG_DEFAULTS, ['default_price_tiers' => []]);

        $this->assertSame([S::TIER_MRP], S::defaultPriceTiers());
    }

    public function test_the_writer_refuses_to_persist_a_grant_for_others_or_an_unknown_slug(): void
    {
        // The reader is the gate — but the row should not *claim* a grant it will
        // never honour, or the next person to read app_settings is misled.
        S::saveCapabilities([
            S::CATEGORY_OTHERS => [S::CAP_CLAIM_COMPANY => true],
            'totally-made-up-role' => [S::CAP_CLAIM_COMPANY => true],
            S::CATEGORY_IMPORTER => [S::CAP_CLAIM_COMPANY => true],
        ]);

        $stored = AppSetting::query()->where('key', S::KEY_CAPABILITIES)->firstOrFail()->value_json;

        $this->assertSame([S::CATEGORY_IMPORTER], array_keys($stored));

        S::saveCommunication([
            S::CATEGORY_OTHERS => [S::CATEGORY_RETAILER => true],
            S::CATEGORY_RETAILER => [
                S::CATEGORY_OTHERS => true,
                'totally-made-up-role' => true,
                S::CATEGORY_IMPORTER => true,
            ],
        ]);

        $stored = AppSetting::query()->where('key', S::KEY_COMMUNICATION)->firstOrFail()->value_json;

        $this->assertSame([S::CATEGORY_RETAILER], array_keys($stored));
        $this->assertSame([S::CATEGORY_IMPORTER], array_keys($stored[S::CATEGORY_RETAILER]));
    }

    /**
     * Write a value straight onto the `app_settings` row, bypassing every
     * MedicineCatalogSettings setter — the attack the reader has to survive.
     *
     * @param  array<string, mixed>  $json
     */
    private function persistHostile(string $key, array $json): void
    {
        AppSetting::query()->updateOrCreate(['key' => $key], ['value_json' => $json]);

        \App\Support\Settings\Settings::flushCache();
    }

    /**
     * Register a real optional category in the business directory — what makes a
     * slug "known" to isGrantableCategory(). The memo is per-request, so it must be
     * dropped after seeding or the gate keeps answering from the pre-seed set.
     */
    private function seedCategory(string $slug, bool $active = true): BusinessCategory
    {
        $category = BusinessCategory::factory()->create([
            'slug' => $slug,
            'is_active' => $active,
        ]);

        S::flushCategoryCache();

        return $category;
    }

    public function test_every_setting_lives_under_its_frozen_key(): void
    {
        S::saveCapabilities([]);
        S::saveModeration([]);
        S::savePublicVisibility([]);
        S::saveCommunication([]);
        S::saveCatalogDefaults([]);

        foreach ([
            'medicines.capabilities',
            'medicines.moderation',
            'medicines.public_visibility',
            'medicines.communication',
            'medicines.catalog_defaults',
        ] as $key) {
            $this->assertDatabaseHas('app_settings', ['key' => $key]);
        }
    }
}
