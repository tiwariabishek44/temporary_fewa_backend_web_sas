<?php

namespace Tests\Feature\Admin\AdBanner;

use App\Livewire\Admin\AdBanner\AdBannerManagerPage;
use App\Models\AdBanner;
use App\Models\AdminUser;
use App\Models\File;
use App\Models\Permission;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * WEB-04 regression: the Ad Banners list must show every row.
 *
 * The bug rendered an empty paginator ("0-0 of 4") despite rows in the DB.
 * With the default statusFilter='all' and empty search, paginate() must
 * return all banners (active and inactive alike).
 */
class AdBannerManagerPageListTest extends TestCase
{
    use RefreshDatabase;

    public function test_list_returns_all_banners_with_default_filter(): void
    {
        $this->actingAsAdminWithPermissions(['ad_banner.view']);

        $this->makeBanner('Active One', true);
        $this->makeBanner('Active Two', true);
        $this->makeBanner('Inactive One', false);
        $this->makeBanner('Inactive Two', false);

        $component = Livewire::test(AdBannerManagerPage::class)->assertOk();
        $banners = $component->viewData('banners');

        $this->assertSame(4, $banners->total(), 'Paginator total must reflect all 4 banners.');
        $this->assertCount(4, $banners->items(), 'All 4 banners must appear on the first page.');
    }

    public function test_status_filter_active_returns_only_active(): void
    {
        $this->actingAsAdminWithPermissions(['ad_banner.view']);

        $this->makeBanner('Active One', true);
        $this->makeBanner('Inactive One', false);

        Livewire::test(AdBannerManagerPage::class)
            ->set('statusFilter', 'active')
            ->assertViewHas('banners', fn ($banners) => $banners->total() === 1);
    }

    /**
     * Regression (Sub-Orgs SP1 Phase B task 23): opening the edit form for a
     * banner with NULL show_from/show_until must not fatal. The old
     * `optional($banner->show_from)?->copy()->setTimezone(...)` chain did NOT
     * short-circuit on null (optional(null) returns a truthy Optional wrapper,
     * so `?->copy()` runs on the wrapper, yields null, and the trailing
     * non-nullsafe `->setTimezone()` fatals). The columns are nullable, so a
     * master admin creating a banner without dates then clicking Edit hit a
     * 500. Real nullsafe on the raw Carbon-cast attribute short-circuits.
     */
    public function test_open_edit_handles_null_show_dates_without_error(): void
    {
        $this->actingAsAdminWithPermissions(['ad_banner.view', 'ad_banner.manage']);

        $banner = AdBanner::query()->create([
            'title' => 'No Dates',
            'image_file_id' => File::factory()->create()->id,
            'redirect_url' => 'https://example.com',
            'show_from' => null,
            'show_until' => null,
            'is_active' => true,
            'target_pages' => [AdBanner::PAGE_HOME],
            'show_as_overlay' => false,
            'show_on_web' => true,
            'show_on_mobile' => true,
        ]);

        Livewire::test(AdBannerManagerPage::class)
            ->call('openEdit', $banner->id)
            ->assertHasNoErrors()
            ->assertSet('editingId', $banner->id)
            ->assertSet('showFrom', null)
            ->assertSet('showUntil', null)
            ->assertSet('showForm', true);
    }

    private function makeBanner(string $title, bool $isActive): AdBanner
    {
        return AdBanner::query()->create([
            'title' => $title,
            'image_file_id' => File::factory()->create()->id,
            'redirect_url' => 'https://example.com',
            'show_from' => now()->subDay(),
            'show_until' => now()->addMonth(),
            'is_active' => $isActive,
            'target_pages' => [AdBanner::PAGE_HOME],
            'show_as_overlay' => false,
            'show_on_web' => true,
            'show_on_mobile' => true,
        ]);
    }

    private function actingAsAdminWithPermissions(array $permissions): AdminUser
    {
        $admin = AdminUser::factory()->create();

        foreach ($permissions as $permissionName) {
            $permission = Permission::query()->firstOrCreate(
                ['name' => $permissionName],
                [
                    'display_name' => ucfirst(str_replace(['.', '_'], ' ', $permissionName)),
                    'group' => 'ad_banner',
                ],
            );

            $admin->permissions()->syncWithoutDetaching([$permission->id]);
        }

        session()->start();
        $this->actingAs($admin, 'admin');

        return $admin;
    }
}
