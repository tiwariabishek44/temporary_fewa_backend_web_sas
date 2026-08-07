<?php

namespace Tests\Feature\Admin\EmergencyContacts;

use App\Livewire\Admin\EmergencyContacts\Index;
use App\Models\AdminUser;
use App\Models\EmergencyContact;
use App\Models\Permission;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * WEB-01 regression: /admin/emergency-contacts must render without a 500.
 *
 * The bug was the component defaulting to a missing components.layouts.app
 * Blade layout. render() must explicitly use ->layout('layouts.dashboard').
 */
class EmergencyContactsIndexTest extends TestCase
{
    use RefreshDatabase;

    public function test_index_renders_with_dashboard_layout(): void
    {
        $this->actingAsAdminWithPermissions(['emergency_contacts.view']);

        EmergencyContact::query()->create([
            'title_en' => 'Police',
            'title_ne' => 'प्रहरी',
            'phone' => '100',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        Livewire::test(Index::class)
            ->assertOk()
            ->assertSee('Police');
    }

    private function actingAsAdminWithPermissions(array $permissions): AdminUser
    {
        $admin = AdminUser::factory()->create();

        foreach ($permissions as $permissionName) {
            $permission = Permission::query()->firstOrCreate(
                ['name' => $permissionName],
                [
                    'display_name' => ucfirst(str_replace(['.', '_'], ' ', $permissionName)),
                    'group' => 'emergency_contacts',
                ],
            );

            $admin->permissions()->syncWithoutDetaching([$permission->id]);
        }

        session()->start();
        $this->actingAs($admin, 'admin');

        return $admin;
    }
}
