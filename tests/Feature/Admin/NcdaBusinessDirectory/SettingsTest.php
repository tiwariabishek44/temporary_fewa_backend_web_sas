<?php

namespace Tests\Feature\Admin\NcdaBusinessDirectory;

use App\Livewire\Admin\NcdaBusinessDirectory\Settings;
use App\Models\AdminUser;
use App\Models\AppSetting;
use App\Models\Permission;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * Admin tenant settings page for the NCDA business directory fork.
 * Verifies that mounting reads from the
 * `app_settings.ncda_business_directory.value_json` store, that save()
 * round-trips the four toggles, and that the location-depth field is
 * constrained to province|district|local_level.
 */
class SettingsTest extends TestCase
{
    use CreatesTenant;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    public function test_mount_loads_defaults_when_no_setting_row_exists(): void
    {
        $this->actingAsAdminWithPermissions(['ncda_business_directory.settings.manage']);

        Livewire::test(Settings::class)
            ->assertSet('gpsEnabled', false)
            ->assertSet('autoApprove', false)
            ->assertSet('publicEnabled', true)
            ->assertSet('locationDepth', 'district')
            ->assertSet('registrationEligibility', 'both');
    }

    public function test_mount_loads_persisted_values(): void
    {
        AppSetting::updateValue('ncda_business_directory', [
            'value_json' => [
                'gps_enabled' => true,
                'auto_approve' => true,
                'public_enabled' => false,
                'location_required_depth' => 'local_level',
                'registration_eligibility' => 'members',
            ],
        ]);

        $this->actingAsAdminWithPermissions(['ncda_business_directory.settings.manage']);

        Livewire::test(Settings::class)
            ->assertSet('gpsEnabled', true)
            ->assertSet('autoApprove', true)
            ->assertSet('publicEnabled', false)
            ->assertSet('locationDepth', 'local_level')
            ->assertSet('registrationEligibility', 'members');
    }

    public function test_save_persists_all_settings_to_value_json(): void
    {
        $this->actingAsAdminWithPermissions(['ncda_business_directory.settings.manage']);

        Livewire::test(Settings::class)
            ->set('gpsEnabled', true)
            ->set('autoApprove', true)
            ->set('publicEnabled', false)
            ->set('locationDepth', 'province')
            ->call('save')
            ->assertHasNoErrors();

        $row = AppSetting::query()->where('key', 'ncda_business_directory')->firstOrFail();
        $payload = (array) $row->value_json;

        $this->assertTrue($payload['gps_enabled']);
        $this->assertTrue($payload['auto_approve']);
        $this->assertFalse($payload['public_enabled']);
        $this->assertSame('province', $payload['location_required_depth']);
        $this->assertSame('both', $payload['registration_eligibility']);
    }

    public function test_save_rejects_invalid_location_depth(): void
    {
        $this->actingAsAdminWithPermissions(['ncda_business_directory.settings.manage']);

        Livewire::test(Settings::class)
            ->set('locationDepth', 'country') // not in allowed set
            ->call('save')
            ->assertHasErrors(['locationDepth' => 'in']);

        $this->assertDatabaseMissing('app_settings', ['key' => 'ncda_business_directory']);
    }

    public function test_mount_defaults_registration_eligibility_to_both(): void
    {
        $this->actingAsAdminWithPermissions(['ncda_business_directory.settings.manage']);

        Livewire::test(Settings::class)
            ->assertSet('registrationEligibility', 'both');
    }

    public function test_mount_loads_persisted_registration_eligibility(): void
    {
        AppSetting::updateValue('ncda_business_directory', [
            'value_json' => ['registration_eligibility' => 'members'],
        ]);

        $this->actingAsAdminWithPermissions(['ncda_business_directory.settings.manage']);

        Livewire::test(Settings::class)
            ->assertSet('registrationEligibility', 'members');
    }

    public function test_save_persists_registration_eligibility(): void
    {
        $this->actingAsAdminWithPermissions(['ncda_business_directory.settings.manage']);

        Livewire::test(Settings::class)
            ->set('registrationEligibility', 'members')
            ->call('save')
            ->assertHasNoErrors();

        $row = AppSetting::query()->where('key', 'ncda_business_directory')->firstOrFail();
        $this->assertSame('members', ((array) $row->value_json)['registration_eligibility']);
    }

    public function test_save_rejects_invalid_registration_eligibility(): void
    {
        $this->actingAsAdminWithPermissions(['ncda_business_directory.settings.manage']);

        Livewire::test(Settings::class)
            ->set('registrationEligibility', 'staff') // not in allowed set
            ->call('save')
            ->assertHasErrors(['registrationEligibility' => 'in']);

        $this->assertDatabaseMissing('app_settings', ['key' => 'ncda_business_directory']);
    }

    public function test_admin_without_permission_cannot_open_settings(): void
    {
        $admin = AdminUser::factory()->create();
        session()->start();
        $this->actingAs($admin, 'admin');

        $component = new Settings;

        try {
            $component->mount();
            $this->fail('Expected mount() to abort with 403.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    public function test_admin_without_permission_cannot_save(): void
    {
        $admin = AdminUser::factory()->create();
        session()->start();
        $this->actingAs($admin, 'admin');

        $component = new Settings;
        $component->locationDepth = 'district';

        try {
            $component->save();
            $this->fail('Expected save() to abort with 403.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        $this->assertDatabaseMissing('app_settings', ['key' => 'ncda_business_directory']);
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
                    'display_name' => ucfirst(str_replace('.', ' ', $permissionName)),
                    'group' => 'ncda_business_directory',
                ],
            );

            $admin->permissions()->syncWithoutDetaching([$permission->id]);
        }

        session()->start();
        $this->actingAs($admin, 'admin');

        return $admin;
    }
}
