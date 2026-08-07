<?php

namespace Tests\Feature\Superadmin;

use App\Livewire\Superadmin\Tenants\TenantDetail;
use App\Models\SuperadminUser;
use App\Models\Tenant;
use App\Models\ThemeSetting;
use App\Support\Theme\Theme;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * TenantDetail — Menu tab: navbar variant selection.
 *
 * These assertions used to live in tests/Feature/Admin/ThemeSettingsNavbarMarqueeTest
 * against ThemeSettingsForm::save(). That form went display-only — navbar variant
 * selection moved to the superadmin panel (ThemeSettingsForm:35-37) — so the old
 * tests described behaviour that component no longer has. The behaviour itself was
 * NOT dropped: it moved to TenantDetail::selectMenuVariant(), which had no coverage
 * at all. Rewritten against the new write path rather than deleted.
 *
 * RESOLVED — the two persist tests above were previously RED because of a real
 * production bug: selectMenuVariant() wrote `auth('superadmin')->id()` into the
 * tenant's `theme_settings.updated_by`, which is a nullable foreign key to the
 * TENANT's `admin_users` table (see the tenant migration
 * 2025_10_08_005505_create_theme_settings_table). Central `superadmin_users` ids and
 * tenant `admin_users` ids are independent sequences, so the write either
 *   - landed on an unrelated tenant admin that happened to share the id (silent
 *     mis-attribution), or
 *   - violated the FK (SQLSTATE 23000 / 1452) when no admin_users row had that id,
 *     which selectMenuVariant() swallowed into a misleading "Could not access tenant
 *     database" flash, silently discarding the operator's variant choice.
 *
 * The fix: the six TenantDetail methods that write tenant ThemeSetting rows
 * (selectMenuVariant, selectLogoRatio, toggleMarqueeEnabled, toggleCtaHidden,
 * toggleBusinessHoursEnabled, saveBusinessHours) now record `updated_by => null`.
 * The column means "which TENANT ADMIN last changed this row"; a superadmin is not
 * a tenant admin, so null is the honest value — and the column is already nullable,
 * so no tenant migration was needed. This matches the convention already documented
 * in Superadmin\Tenants\TenantColors. test_superadmin_write_records_null_updated_by
 * below pins it so the superadmin id is not "helpfully" restored later.
 *
 * Note: the two REMAINING `auth('superadmin')->id()` uses in TenantDetail
 * (saveLegalDocument, custom pages) are CORRECT and untouched — they write the
 * CENTRAL tables `tenant_legal_documents` / `tenant_custom_pages`, whose migrations
 * document those columns as `superadmin_users.id`.
 */
class TenantDetailMenuVariantTest extends TestCase
{
    use CreatesTenant;
    use RefreshDatabase;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Theme::clear();

        URL::defaults(['centraldomain' => config('tenancy.central_domains')[0] ?? 'localhost']);

        $this->tenant = $this->createTestTenant('acme');

        $this->actingAs(SuperadminUser::create([
            'name' => 'Sup',
            'email' => 'sup@example.test',
            'password' => bcrypt('secret'),
            'is_active' => true,
        ]), 'superadmin');

        // Writes made inside $tenant->run() are NOT rolled back between tests:
        // RefreshTwoDatabases::connectionsToTransact() wraps the default + central
        // connections, but tenancy reconnects the tenant connection inside run(),
        // so those writes commit for real and survive into the next test. Clear the
        // key these tests own so each starts from "no variant chosen". (Before the
        // updated_by fix this was invisible — the writes were failing, so nothing
        // leaked; test_unknown_menu_variant_is_rejected_and_not_persisted was green
        // for the wrong reason.)
        $this->tenant->run(
            fn () => ThemeSetting::query()->where('key', 'theme.navbar_variant')->delete()
        );
    }

    private function storedVariant(): ?string
    {
        return $this->tenant->run(
            fn () => ThemeSetting::query()->where('key', 'theme.navbar_variant')->value('value_string')
        );
    }

    public function test_select_menu_variant_persists_navbar_variant_to_tenant_db(): void
    {
        Livewire::test(TenantDetail::class, ['tenant' => $this->tenant])
            ->call('selectMenuVariant', 'centered')
            ->assertSet('menuVariant', 'centered');

        $this->assertSame('centered', $this->storedVariant());
    }

    public function test_select_menu_variant_persists_compact_navbar_variant(): void
    {
        Livewire::test(TenantDetail::class, ['tenant' => $this->tenant])
            ->call('selectMenuVariant', 'compact')
            ->assertSet('menuVariant', 'compact');

        $this->assertSame('compact', $this->storedVariant());
    }

    /**
     * Pins the updated_by fix: a superadmin is not a tenant admin, so the tenant
     * theme write must record null rather than the central superadmin_users id
     * (which would either mis-attribute the change or trip the admin_users FK).
     */
    public function test_superadmin_write_records_null_updated_by(): void
    {
        Livewire::test(TenantDetail::class, ['tenant' => $this->tenant])
            ->call('selectMenuVariant', 'centered');

        $row = $this->tenant->run(
            fn () => ThemeSetting::query()->where('key', 'theme.navbar_variant')->first()
        );

        $this->assertNotNull($row, 'the superadmin write must reach the tenant db');
        $this->assertNull(
            $row->updated_by,
            'a superadmin has no tenant admin_users row, so updated_by must stay null'
        );
    }

    /**
     * Replaces test_invalid_navbar_variant_fails_validation: the variant allow-list
     * moved from ThemeSettingsForm's validate() rules to selectMenuVariant()'s
     * config('menu_variants') check. Guard returns before any tenant write.
     */
    public function test_unknown_menu_variant_is_rejected_and_not_persisted(): void
    {
        Livewire::test(TenantDetail::class, ['tenant' => $this->tenant])
            ->call('selectMenuVariant', 'superhero')
            ->assertSet('menuVariant', 'classic');

        $this->assertNull($this->storedVariant(), 'an unknown variant must never reach the tenant db');
    }
}
