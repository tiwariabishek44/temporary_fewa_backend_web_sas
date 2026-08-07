<?php

namespace Tests\Feature\Admin\NcdaBusinessDirectory;

use App\Livewire\Admin\NcdaBusinessDirectory\Create;
use App\Models\AdminUser;
use App\Models\AppSetting;
use App\Models\District;
use App\Models\LocalLevel;
use App\Models\NcdaBusinessCategory;
use App\Models\NcdaBusinessDirectoryAuditLog;
use App\Models\NcdaBusinessListing;
use App\Models\NcdaBusinessListingFieldDefinition;
use App\Models\Permission;
use App\Models\Province;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

class CreateTest extends TestCase
{
    use CreatesTenant;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);

        $province = Province::create(['name_en' => 'Bagmati', 'is_active' => true]);
        $district = District::create([
            'province_id' => $province->id,
            'name_en' => 'Kathmandu',
            'is_active' => true,
        ]);
        LocalLevel::create([
            'district_id' => $district->id,
            'name_en' => 'KMC',
            'type' => 'metropolitan',
            'is_active' => true,
        ]);
    }

    public function test_moderate_permission_required_to_mount(): void
    {
        $admin = AdminUser::factory()->create();
        session()->start();
        $this->actingAs($admin, 'admin');

        $component = new Create;

        try {
            $component->mount();
            $this->fail('Expected mount() to abort with 403.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    public function test_owner_picker_excludes_users_with_existing_listing(): void
    {
        $withListing = User::factory()->create(['is_member' => true]);
        $withoutListing = User::factory()->create(['is_member' => true]);
        NcdaBusinessListing::factory()->create(['user_id' => $withListing->id]);

        $this->actingAsAdminWithPermissions(['ncda_business_directory.moderate']);

        Livewire::test(Create::class)
            ->assertViewHas('eligibleUsers', function ($users) use ($withListing, $withoutListing) {
                $ids = $users->pluck('id')->all();

                return ! in_array($withListing->id, $ids, true)
                    && in_array($withoutListing->id, $ids, true);
            });
    }

    public function test_owner_picker_lists_only_members_under_members_policy(): void
    {
        AppSetting::updateValue('ncda_business_directory', [
            'value_json' => ['registration_eligibility' => 'members'],
        ]);

        $member = User::factory()->create(['is_member' => true]);
        $nonMember = User::factory()->create(['is_member' => false]);

        $this->actingAsAdminWithPermissions(['ncda_business_directory.moderate']);

        $ids = Livewire::test(Create::class)
            ->viewData('eligibleUsers')
            ->pluck('id');

        $this->assertTrue($ids->contains($member->id));
        $this->assertFalse($ids->contains($nonMember->id));
    }

    public function test_owner_picker_lists_all_users_under_open_policy(): void
    {
        AppSetting::updateValue('ncda_business_directory', [
            'value_json' => ['registration_eligibility' => 'both'],
        ]);

        $member = User::factory()->create(['is_member' => true]);
        $nonMember = User::factory()->create(['is_member' => false]);

        $this->actingAsAdminWithPermissions(['ncda_business_directory.moderate']);

        $ids = Livewire::test(Create::class)
            ->viewData('eligibleUsers')
            ->pluck('id');

        $this->assertTrue($ids->contains($member->id));
        $this->assertTrue($ids->contains($nonMember->id));
    }

    public function test_validation_requires_district_when_depth_is_district(): void
    {
        AppSetting::updateValue('ncda_business_directory', [
            'value_json' => ['location_required_depth' => 'district', 'gps_enabled' => false, 'auto_approve' => false, 'public_enabled' => true],
        ]);
        $owner = User::factory()->create(['is_member' => true]);

        $this->actingAsAdminWithPermissions(['ncda_business_directory.moderate']);

        Livewire::test(Create::class)
            ->set('userId', $owner->id)
            ->set('business_name', 'Acme')
            ->set('phone_primary', '+9779800000010')
            ->set('province_id', Province::query()->value('id'))
            ->call('submit')
            ->assertHasErrors(['district_id']);
    }

    public function test_validation_requires_local_level_when_depth_is_local_level(): void
    {
        AppSetting::updateValue('ncda_business_directory', [
            'value_json' => ['location_required_depth' => 'local_level', 'gps_enabled' => false, 'auto_approve' => false, 'public_enabled' => true],
        ]);
        $owner = User::factory()->create(['is_member' => true]);

        $this->actingAsAdminWithPermissions(['ncda_business_directory.moderate']);

        Livewire::test(Create::class)
            ->set('userId', $owner->id)
            ->set('business_name', 'Acme')
            ->set('phone_primary', '+9779800000011')
            ->set('province_id', Province::query()->value('id'))
            ->set('district_id', District::query()->value('id'))
            ->call('submit')
            ->assertHasErrors(['local_level_id']);
    }

    public function test_gps_bounds_enforced_when_gps_enabled(): void
    {
        AppSetting::updateValue('ncda_business_directory', [
            'value_json' => ['location_required_depth' => 'district', 'gps_enabled' => true, 'auto_approve' => false, 'public_enabled' => true],
        ]);
        $owner = User::factory()->create(['is_member' => true]);

        $this->actingAsAdminWithPermissions(['ncda_business_directory.moderate']);

        Livewire::test(Create::class)
            ->set('userId', $owner->id)
            ->set('business_name', 'Acme')
            ->set('phone_primary', '+9779800000012')
            ->set('province_id', Province::query()->value('id'))
            ->set('district_id', District::query()->value('id'))
            ->set('gps_lat', '500')
            ->set('gps_lng', '85.3')
            ->call('submit')
            ->assertHasErrors(['gps_lat']);
    }

    public function test_required_eav_field_rejected_when_blank(): void
    {
        AppSetting::updateValue('ncda_business_directory', [
            'value_json' => ['location_required_depth' => 'district', 'gps_enabled' => false, 'auto_approve' => false, 'public_enabled' => true],
        ]);
        $owner = User::factory()->create(['is_member' => true]);
        $def = NcdaBusinessListingFieldDefinition::create([
            'key' => 'tax_id',
            'label_en' => 'Tax ID',
            'label_ne' => 'कर परिचय',
            'type' => NcdaBusinessListingFieldDefinition::TYPE_TEXT,
            'is_required' => true,
            'sort_order' => 1,
        ]);

        $this->actingAsAdminWithPermissions(['ncda_business_directory.moderate']);

        Livewire::test(Create::class)
            ->set('userId', $owner->id)
            ->set('business_name', 'Acme')
            ->set('phone_primary', '+9779800000013')
            ->set('province_id', Province::query()->value('id'))
            ->set('district_id', District::query()->value('id'))
            ->call('submit')
            ->assertHasErrors(['fieldValues.'.$def->id]);
    }

    public function test_successful_submit_creates_active_listing_with_admin_as_approver(): void
    {
        AppSetting::updateValue('ncda_business_directory', [
            'value_json' => ['location_required_depth' => 'district', 'gps_enabled' => false, 'auto_approve' => false, 'public_enabled' => true],
        ]);
        $owner = User::factory()->create(['is_member' => true]);
        $category = NcdaBusinessCategory::factory()->create();

        $admin = $this->actingAsAdminWithPermissions(['ncda_business_directory.moderate']);

        Livewire::test(Create::class)
            ->set('userId', $owner->id)
            ->set('category_id', $category->id)
            ->set('business_name', 'Acme Co')
            ->set('phone_primary', '+9779800000014')
            ->set('province_id', Province::query()->value('id'))
            ->set('district_id', District::query()->value('id'))
            ->set('local_level_id', LocalLevel::query()->value('id'))
            ->call('submit')
            ->assertHasNoErrors();

        $listing = NcdaBusinessListing::query()->where('user_id', $owner->id)->first();
        $this->assertNotNull($listing);
        $this->assertSame(NcdaBusinessListing::STATUS_ACTIVE, $listing->status);
        $this->assertSame($admin->id, $listing->approved_by);

        $log = NcdaBusinessDirectoryAuditLog::query()
            ->where('listing_id', $listing->id)
            ->where('action', NcdaBusinessDirectoryAuditLog::ACTION_CREATED_BY_ADMIN)
            ->first();
        $this->assertNotNull($log);
        $this->assertSame($admin->id, $log->actor_admin_id);
        $this->assertSame(['owner_user_id' => $owner->id], $log->meta_json);
    }

    public function test_cannot_create_second_listing_for_same_user(): void
    {
        AppSetting::updateValue('ncda_business_directory', [
            'value_json' => ['location_required_depth' => 'district', 'gps_enabled' => false, 'auto_approve' => false, 'public_enabled' => true],
        ]);
        $owner = User::factory()->create(['is_member' => true]);
        NcdaBusinessListing::factory()->create(['user_id' => $owner->id]);

        $this->actingAsAdminWithPermissions(['ncda_business_directory.moderate']);

        Livewire::test(Create::class)
            ->set('userId', $owner->id)
            ->set('business_name', 'Second Co')
            ->set('phone_primary', '+9779800000015')
            ->set('province_id', Province::query()->value('id'))
            ->set('district_id', District::query()->value('id'))
            ->call('submit')
            ->assertHasErrors(['userId']);
    }

    public function test_validation_requires_category(): void
    {
        AppSetting::updateValue('ncda_business_directory', [
            'value_json' => ['location_required_depth' => 'district', 'gps_enabled' => false, 'auto_approve' => false, 'public_enabled' => true],
        ]);
        $owner = User::factory()->create(['is_member' => true]);

        $this->actingAsAdminWithPermissions(['ncda_business_directory.moderate']);

        Livewire::test(Create::class)
            ->set('userId', $owner->id)
            ->set('business_name', 'Acme')
            ->set('phone_primary', '+9779800000020')
            ->set('province_id', Province::query()->value('id'))
            ->set('district_id', District::query()->value('id'))
            ->call('submit')
            ->assertHasErrors(['category_id']);
    }

    public function test_successful_submit_persists_category(): void
    {
        AppSetting::updateValue('ncda_business_directory', [
            'value_json' => ['location_required_depth' => 'district', 'gps_enabled' => false, 'auto_approve' => false, 'public_enabled' => true],
        ]);
        $owner = User::factory()->create(['is_member' => true]);
        $category = NcdaBusinessCategory::factory()->create();

        $this->actingAsAdminWithPermissions(['ncda_business_directory.moderate']);

        Livewire::test(Create::class)
            ->set('userId', $owner->id)
            ->set('category_id', $category->id)
            ->set('business_name', 'Acme Co')
            ->set('phone_primary', '+9779800000021')
            ->set('province_id', Province::query()->value('id'))
            ->set('district_id', District::query()->value('id'))
            ->set('local_level_id', LocalLevel::query()->value('id'))
            ->call('submit')
            ->assertHasNoErrors();

        $this->assertSame(
            $category->id,
            NcdaBusinessListing::query()->where('user_id', $owner->id)->value('category_id'),
        );
    }

    public function test_changing_province_clears_dependent_location_fields(): void
    {
        AppSetting::updateValue('ncda_business_directory', [
            'value_json' => ['location_required_depth' => 'local_level', 'gps_enabled' => false, 'auto_approve' => false, 'public_enabled' => true],
        ]);

        $this->actingAsAdminWithPermissions(['ncda_business_directory.moderate']);

        Livewire::test(Create::class)
            ->set('province_id', Province::query()->value('id'))
            ->set('district_id', District::query()->value('id'))
            ->set('local_level_id', LocalLevel::query()->value('id'))
            ->set('province_id', Province::query()->value('id'))
            ->assertSet('district_id', null)
            ->assertSet('local_level_id', null);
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
