<?php

namespace Tests\Feature\Admin\Cms;

use App\Livewire\Admin\Cms\AppSliderForm;
use App\Models\AdminUser;
use App\Models\Banner;
use App\Models\BannerSlot;
use App\Models\BannerSlotAssignment;
use App\Models\Permission;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class AppSliderFormTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_visit_create_screen_when_slot_exists(): void
    {
        $this->actingAsAdminWithPermissions(['cms.app-slider.manage']);

        DB::table('banner_slots')->where('code', 'app_home_top')->delete();

        $this->assertDatabaseMissing('banner_slots', [
            'code' => 'app_home_top',
        ]);

        $component = Livewire::test(AppSliderForm::class);

        $this->assertInstanceOf(Testable::class, $component);

        $this->assertDatabaseHas('banner_slots', [
            'code' => 'app_home_top',
            'max_items' => 5,
            'is_active' => true,
        ]);
    }

    /**
     * Regression (Sub-Orgs SP1 Phase B task 23): loading the edit form for an
     * app-slider banner with NULL valid_from/valid_to must not fatal. The old
     * `optional($banner->valid_from)?->copy()->setTimezone(...)` chain did NOT
     * short-circuit on null (optional(null) is a truthy Optional wrapper, so
     * `?->copy()` yields null and the trailing `->setTimezone()` fatals). Real
     * nullsafe on the raw Carbon-cast attribute short-circuits cleanly.
     */
    public function test_edit_load_handles_null_valid_dates_without_error(): void
    {
        $this->actingAsAdminWithPermissions(['cms.app-slider.manage']);

        // Pre-create the slot so we can attach the banner's assignment to it;
        // mount() reuses this same slot (updateOrCreate on the 'app_home_top'
        // code) rather than making a second one.
        $slot = BannerSlot::query()->updateOrCreate(
            ['code' => 'app_home_top'],
            [
                'name_en' => 'App Home Top',
                'name_ne' => 'एप होम माथि',
                'max_items' => 5,
                'is_active' => true,
            ],
        );

        $banner = Banner::factory()->create([
            'valid_from' => null,
            'valid_to' => null,
        ]);

        BannerSlotAssignment::query()->create([
            'banner_id' => $banner->id,
            'banner_slot_id' => $slot->id,
            'weight' => 100,
            'order_index' => 100,
            'is_active' => true,
        ]);

        // Drive mount() in edit mode directly (the component's public
        // ?Banner $banner property collides with the mount param name under
        // Livewire::test, so we instantiate + mount as the other suborg tests
        // do). This exercises the exact edit-load date mapping that used to
        // fatal: optional($banner->valid_from)?->copy()->setTimezone(...).
        $component = new AppSliderForm;
        $component->mount($banner->id);

        $this->assertTrue($component->isEdit);
        $this->assertNull($component->form['valid_from']);
        $this->assertNull($component->form['valid_to']);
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
                    'group' => 'content',
                ],
            );

            $admin->permissions()->syncWithoutDetaching([$permission->id]);
        }

        session()->start();

        return tap($admin, fn (AdminUser $user) => $this->actingAs($user, 'admin'));
    }
}
