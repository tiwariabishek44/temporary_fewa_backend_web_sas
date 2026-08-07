<?php

namespace Tests\Feature\Admin\Medicines;

use App\Livewire\Admin\Medicines\SettingsPanel;
use App\Models\AdminUser;
use App\Models\NcdaBusinessCategory;
use App\Models\Permission;
use App\Services\Medicines\MedicineCatalogSettings as S;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Medicines → Settings tab (spec §7). Gated on `medicines.settings`; writes go
 * through MedicineCatalogSettings so the five frozen keys stay the only storage.
 */
class SettingsPanelTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    public function test_requires_the_settings_permission(): void
    {
        // `medicines.manage` is NOT enough — the Settings tab needs its own key.
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        // Livewire's test harness renders an abort into a response rather than
        // rethrowing it, so the guard is exercised on the bare component (the
        // pattern MedicinesPageTest already uses for its 403).
        try {
            (new SettingsPanel)->mount();
            $this->fail('Expected mount() to abort with 403.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    public function test_saving_is_refused_without_the_settings_permission(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        try {
            (new SettingsPanel)->save();
            $this->fail('Expected save() to abort with 403.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        $this->assertDatabaseMissing('app_settings', ['key' => S::KEY_CAPABILITIES]);
    }

    public function test_it_loads_the_spec_defaults(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.settings']);

        Livewire::test(SettingsPanel::class)
            ->assertSet('capabilities.manufacturer.submit_medicines', true)
            ->assertSet('capabilities.manufacturer.claim_medicines', false)
            ->assertSet('capabilities.wholesaler-supplier.claim_medicines', true)
            ->assertSet('moderation.brand_submissions', 'queue')
            ->assertSet('moderation.medicine_claims.retailer', 'queue')
            ->assertSet('visibility.generic_library', true)
            ->assertSet('communication.retailer.manufacturer', true)
            ->assertSet('communication.manufacturer.retailer', false)
            ->assertSet('catalogDefaults.require_generic_on_submission', true)
            ->assertSeeHtml('data-med-settings');
    }

    public function test_saving_writes_every_section_through_the_service(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.settings']);

        Livewire::test(SettingsPanel::class)
            ->set('capabilities.retailer.submit_medicines', true)
            ->set('moderation.brand_submissions', 'instant')
            ->set('moderation.medicine_claims.wholesaler-supplier', 'instant')
            ->set('visibility.definitions', false)
            ->set('communication.manufacturer.retailer', true)
            ->set('catalogDefaults.members_may_propose_companies', false)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertTrue(S::can(S::CATEGORY_RETAILER, S::CAP_SUBMIT_MEDICINES));
        $this->assertTrue(S::autoApproves(S::MOD_BRAND_SUBMISSIONS));
        $this->assertTrue(S::autoApproves(S::MOD_MEDICINE_CLAIMS, S::CATEGORY_WHOLESALER));
        $this->assertFalse(S::isPubliclyVisible('definitions'));
        $this->assertTrue(S::mayMessage(S::CATEGORY_MANUFACTURER, S::CATEGORY_RETAILER));
        $this->assertFalse(S::membersMayProposeCompanies());

        // Company claims stay queued no matter what the form did (§7.2).
        $this->assertFalse(S::autoApproves(S::MOD_COMPANY_CLAIMS));
    }

    /**
     * §5.6 — every setter accepts $updatedBy; none was ever passed one, so the five
     * medicine settings rows always audited as NULL. These rows ARE the catalog's
     * authorization state, so "who widened the capability matrix" is precisely the
     * question an audit has to answer — and the column that answers it was blank.
     *
     * Asserted on ALL FIVE rows, not one: the bug was five identical omissions on
     * five adjacent lines, which is exactly the shape a fix half-lands on.
     */
    public function test_saving_records_which_admin_made_the_change(): void
    {
        $admin = $this->actingAsAdminWithPermissions(['medicines.settings']);

        Livewire::test(SettingsPanel::class)
            ->set('moderation.brand_submissions', 'instant')
            ->call('save')
            ->assertHasNoErrors();

        foreach ([
            S::KEY_CAPABILITIES,
            S::KEY_MODERATION,
            S::KEY_PUBLIC_VISIBILITY,
            S::KEY_COMMUNICATION,
            S::KEY_CATALOG_DEFAULTS,
        ] as $key) {
            $this->assertDatabaseHas('app_settings', [
                'key' => $key,
                'updated_by' => $admin->id,
            ]);
        }
    }

    public function test_an_invalid_moderation_mode_is_rejected(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.settings']);

        Livewire::test(SettingsPanel::class)
            ->set('moderation.brand_submissions', 'whenever')
            ->call('save')
            ->assertHasErrors('moderation.brand_submissions');
    }

    public function test_reset_restores_the_defaults_without_saving(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.settings']);

        Livewire::test(SettingsPanel::class)
            ->set('capabilities.retailer.submit_medicines', true)
            ->set('moderation.brand_submissions', 'instant')
            ->call('resetToDefaults')
            ->assertSet('capabilities.retailer.submit_medicines', false)
            ->assertSet('moderation.brand_submissions', 'queue');

        // Nothing was persisted by the reset itself.
        $this->assertDatabaseMissing('app_settings', ['key' => S::KEY_CAPABILITIES]);
    }

    // ── The write path: matrix KEYS are as client-writable as the values ──
    //
    // $capabilities / $communication / $moderation.medicine_claims are public
    // Livewire props. A legitimate `medicines.settings` admin can $wire.set an
    // arbitrary KEY on them and hit Save — no DB access required. The page renders
    // no row for a non-grantable slug, so a grant made this way would be invisible
    // in the UI and unrevokable through it. It must never reach the row.

    public function test_save_refuses_a_tampered_others_capability_slug(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.settings']);

        // The bare component, because Livewire's harness renders an abort into a
        // response rather than rethrowing it (same reason as the 403 tests above).
        // Setting the prop directly IS the exploit: `$wire.set` reaches exactly here.
        $panel = new SettingsPanel;
        $panel->mount();
        $panel->capabilities[S::CATEGORY_OTHERS] = [
            S::CAP_SUBMIT_MEDICINES => true,
            S::CAP_CLAIM_COMPANY => true,
        ];

        try {
            $panel->save();
            $this->fail('Expected save() to abort on a non-grantable slug.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        // Nothing persisted, and the reader still denies.
        $this->assertDatabaseMissing('app_settings', ['key' => S::KEY_CAPABILITIES]);
        $this->assertFalse(S::can(S::CATEGORY_OTHERS, S::CAP_SUBMIT_MEDICINES));
        $this->assertFalse(S::can(S::CATEGORY_OTHERS, S::CAP_CLAIM_COMPANY));
    }

    public function test_save_refuses_a_tampered_invented_capability_slug(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.settings']);

        $panel = new SettingsPanel;
        $panel->mount();
        $panel->capabilities['evil-slug'] = [S::CAP_CLAIM_COMPANY => true];

        try {
            $panel->save();
            $this->fail('Expected save() to abort on an invented slug.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        $this->assertDatabaseMissing('app_settings', ['key' => S::KEY_CAPABILITIES]);
        $this->assertFalse(S::can('evil-slug', S::CAP_CLAIM_COMPANY));
    }

    public function test_save_refuses_a_tampered_communication_route(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.settings']);

        $panel = new SettingsPanel;
        $panel->mount();
        $panel->communication[S::CATEGORY_RETAILER]['evil-slug'] = true;

        try {
            $panel->save();
            $this->fail('Expected save() to abort on an invented recipient.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        $this->assertDatabaseMissing('app_settings', ['key' => S::KEY_COMMUNICATION]);
        $this->assertFalse(S::mayMessage(S::CATEGORY_RETAILER, 'evil-slug'));
    }

    /**
     * A grant that is already in the row (legacy build, seeder, direct edit) is
     * inert — the reader denies it — but the page draws no row for it, so it would
     * be INVISIBLE and unremovable through the UI. It must be surfaced, and a Save
     * must clear it out of the stored settings.
     */
    public function test_a_stale_non_grantable_grant_is_surfaced_and_cleared_on_save(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.settings']);

        \App\Models\AppSetting::query()->updateOrCreate(
            ['key' => S::KEY_CAPABILITIES],
            ['value_json' => [
                S::CATEGORY_OTHERS => [S::CAP_CLAIM_COMPANY => true],
                'deleted-category' => [S::CAP_CLAIM_MEDICINES => true],
                S::CATEGORY_RETAILER => [S::CAP_CLAIM_MEDICINES => true],
            ]],
        );
        \App\Support\Settings\Settings::flushCache();

        // The admin can SEE it.
        $component = Livewire::test(SettingsPanel::class)
            ->assertSet('staleGrants', ['deleted-category', S::CATEGORY_OTHERS])
            ->assertSeeHtml('data-med-stale-grants');

        // And a plain Save removes it from the row.
        $component->call('save')->assertSet('staleGrants', []);

        $stored = \App\Models\AppSetting::query()->where('key', S::KEY_CAPABILITIES)->firstOrFail()->value_json;

        $this->assertArrayNotHasKey(S::CATEGORY_OTHERS, $stored);
        $this->assertArrayNotHasKey('deleted-category', $stored);
        $this->assertArrayHasKey(S::CATEGORY_RETAILER, $stored);
    }

    /**
     * The trap this page is most likely to hide: the four trade-role rows are
     * rendered from CONSTANTS, so the matrix looks healthy and saves happily even
     * when no business can actually carry those roles — at which point every gate
     * denies everything. The screen must say so rather than look fine.
     */
    public function test_it_warns_when_the_trade_role_categories_do_not_exist(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.settings']);

        Livewire::test(SettingsPanel::class)
            ->assertSet('missingTradeRoles', [
                S::CATEGORY_MANUFACTURER,
                S::CATEGORY_IMPORTER,
                S::CATEGORY_WHOLESALER,
                S::CATEGORY_RETAILER,
            ])
            ->assertSeeHtml('data-med-trade-roles-missing');
    }

    public function test_the_warning_clears_once_the_trade_roles_are_seeded(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.settings']);

        foreach ([
            S::CATEGORY_MANUFACTURER => 'Manufacturer',
            S::CATEGORY_IMPORTER => 'Importer',
            S::CATEGORY_WHOLESALER => 'Wholesaler / Supplier',
            S::CATEGORY_RETAILER => 'Retailer',
        ] as $slug => $name) {
            NcdaBusinessCategory::query()->create([
                'name_en' => $name,
                'name_ne' => $name,
                'slug' => $slug,
                'is_active' => true,
            ]);
        }

        Livewire::test(SettingsPanel::class)
            ->assertSet('missingTradeRoles', [])
            ->assertDontSeeHtml('data-med-trade-roles-missing')
            // The directory's own label wins over the constant.
            ->assertSee('Wholesaler / Supplier');
    }

    public function test_a_partially_seeded_directory_still_warns(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.settings']);

        NcdaBusinessCategory::query()->create([
            'name_en' => 'Manufacturer',
            'name_ne' => 'Manufacturer',
            'slug' => S::CATEGORY_MANUFACTURER,
            'is_active' => true,
        ]);

        Livewire::test(SettingsPanel::class)
            ->assertSet('missingTradeRoles', [
                S::CATEGORY_IMPORTER,
                S::CATEGORY_WHOLESALER,
                S::CATEGORY_RETAILER,
            ])
            ->assertSeeHtml('data-med-trade-roles-missing');
    }

    /**
     * Spec §6.1/§7.1: the matrix is the four fixed roles PLUS any optional
     * category the admin added — but never `others`. Dropping the optional rows
     * would let an admin add a category, see no row for it, and have no way to
     * grant it anything; drawing an `others` row would promise a grant the reader
     * always refuses.
     */
    public function test_an_optional_category_is_a_row_but_others_is_not(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.settings']);

        foreach ([
            S::CATEGORY_MANUFACTURER => 'Manufacturer',
            S::CATEGORY_IMPORTER => 'Importer',
            S::CATEGORY_WHOLESALER => 'Wholesaler / Supplier',
            S::CATEGORY_RETAILER => 'Retailer',
            'pharmacy-college' => 'Pharmacy College',
            S::CATEGORY_OTHERS => 'Others',
        ] as $slug => $name) {
            NcdaBusinessCategory::query()->create([
                'name_en' => $name,
                'name_ne' => $name,
                'slug' => $slug,
                'is_active' => true,
            ]);
        }

        $component = Livewire::test(SettingsPanel::class);

        $categories = $component->instance()->categories;

        $this->assertArrayHasKey('pharmacy-college', $categories);
        $this->assertArrayNotHasKey(S::CATEGORY_OTHERS, $categories);

        // …and it is a real, grantable row, not decoration.
        $component
            ->set('capabilities.pharmacy-college.claim_medicines', true)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertTrue(S::can('pharmacy-college', S::CAP_CLAIM_MEDICINES));
        $this->assertFalse(S::can(S::CATEGORY_OTHERS, S::CAP_CLAIM_MEDICINES));
    }

    public function test_mrp_is_forced_back_into_the_default_tier_list(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.settings']);

        Livewire::test(SettingsPanel::class)
            ->set('catalogDefaults.default_price_tiers', ['retail'])
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('catalogDefaults.default_price_tiers', ['retail', 'mrp']);
    }

    /**
     * @param  list<string>  $permissions
     */
    private function actingAsAdminWithPermissions(array $permissions): AdminUser
    {
        $admin = AdminUser::factory()->create();

        foreach ($permissions as $permissionName) {
            $permission = Permission::query()->firstOrCreate(
                ['name' => $permissionName],
                [
                    'display_name' => ucfirst(str_replace(['.', '_'], ' ', $permissionName)),
                    'group' => 'medicines',
                ],
            );

            $admin->permissions()->syncWithoutDetaching([$permission->id]);
        }

        session()->start();
        $this->actingAs($admin, 'admin');

        return $admin;
    }
}
