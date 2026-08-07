<?php

namespace Tests\Feature\Admin\ProductListings;

use App\Livewire\Admin\ProductListings\Settings;
use App\Models\AdminUser;
use App\Models\Permission;
use App\Services\ProductListings\ProductListingSettings;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

class SettingsTest extends TestCase
{
    use RefreshDatabase;
    use CreatesTenant;

    public function test_admin_can_toggle_auto_approve(): void
    {
        $admin = AdminUser::factory()->create();
        $permission = Permission::query()->firstOrCreate(['name' => 'product_listings.settings.manage'], ['display_name' => 'x', 'group' => 'product_listings']);
        $admin->permissions()->syncWithoutDetaching([$permission->id]);
        session()->start();
        $this->actingAs($admin, 'admin');

        Livewire::test(Settings::class)->set('autoApprove', true)->set('publicEnabled', false)->call('save')->assertHasNoErrors();

        $this->assertTrue(ProductListingSettings::isAutoApprove());
        $this->assertFalse(ProductListingSettings::isPublicEnabled());
    }
}
