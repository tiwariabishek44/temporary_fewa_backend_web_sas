<?php

namespace Tests\Feature\Admin\Remittance;

use App\Livewire\Admin\Remittance\RemittanceHub;
use App\Models\AdminUser;
use App\Models\Permission;
use App\Models\RemittanceEntry;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class RemittanceHubTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    public function test_hub_shows_three_cards_with_counts_for_full_admin(): void
    {
        RemittanceEntry::factory()->count(2)->create();
        $admin = $this->makeAdmin(['remittance.view', 'remittance.manage', 'remittance.fields.manage']);

        Livewire::actingAs($admin, 'admin')
            ->test(RemittanceHub::class)
            ->assertSee(__('remittance.providers'))
            ->assertSee(__('remittance.page_content'))
            ->assertSee(__('remittance.custom_fields'))
            ->assertSee(route('admin.remittance.entries'))
            ->assertSee(route('admin.remittance.page'))
            ->assertSee(route('admin.remittance.fields'));
    }

    public function test_fields_card_is_not_linkable_without_fields_permission(): void
    {
        $admin = $this->makeAdmin(['remittance.view']);

        Livewire::actingAs($admin, 'admin')
            ->test(RemittanceHub::class)
            ->assertSee(__('remittance.custom_fields'))
            ->assertDontSee(route('admin.remittance.fields'));
    }

    public function test_hub_aborts_403_without_view_permission(): void
    {
        $admin = $this->makeAdmin([]); // no permissions

        Livewire::actingAs($admin, 'admin')
            ->test(RemittanceHub::class)
            ->assertStatus(403);
    }

    /** @param string[] $permissionNames */
    private function makeAdmin(array $permissionNames): AdminUser
    {
        $admin = AdminUser::factory()->create();

        foreach ($permissionNames as $permissionName) {
            $permission = Permission::query()->firstOrCreate(
                ['name' => $permissionName],
                ['display_name' => ucfirst(str_replace(['.', '_'], ' ', $permissionName)), 'group' => 'remittance'],
            );
            $admin->permissions()->syncWithoutDetaching([$permission->id]);
        }

        return $admin;
    }
}
