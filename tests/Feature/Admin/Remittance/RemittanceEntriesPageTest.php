<?php

namespace Tests\Feature\Admin\Remittance;

use App\Livewire\Admin\Remittance\RemittanceEntriesPage;
use App\Models\AdminUser;
use App\Models\Permission;
use App\Models\RemittanceEntry;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class RemittanceEntriesPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    public function test_admin_with_manage_sees_add_button(): void
    {
        $admin = $this->makeAdmin(['remittance.view', 'remittance.manage']);

        Livewire::actingAs($admin, 'admin')
            ->test(RemittanceEntriesPage::class)
            ->assertSee(__('remittance.add_provider'));
    }

    public function test_admin_without_manage_does_not_see_add_button(): void
    {
        $admin = $this->makeAdmin(['remittance.view']);

        Livewire::actingAs($admin, 'admin')
            ->test(RemittanceEntriesPage::class)
            ->assertDontSee(__('remittance.add_provider'));
    }

    public function test_manage_admin_can_delete_an_entry(): void
    {
        $admin = $this->makeAdmin(['remittance.view', 'remittance.manage']);
        $entry = RemittanceEntry::factory()->create(['custom_fields' => ['name_en' => 'Doomed Provider']]);

        Livewire::actingAs($admin, 'admin')
            ->test(RemittanceEntriesPage::class)
            ->call('delete', $entry->id);

        $this->assertModelMissing($entry);
    }

    public function test_entry_logo_is_rendered_in_the_list(): void
    {
        $admin = $this->makeAdmin(['remittance.view', 'remittance.manage']);
        RemittanceEntry::factory()->create([
            'custom_fields' => ['name_en' => 'Logo Provider', 'logo' => 'remittance/logo-provider.png'],
        ]);

        Livewire::actingAs($admin, 'admin')
            ->test(RemittanceEntriesPage::class)
            ->assertSeeHtml('remittance/logo-provider.png');
    }

    public function test_view_only_admin_cannot_delete(): void
    {
        $admin = $this->makeAdmin(['remittance.view']);
        $entry = RemittanceEntry::factory()->create();

        Livewire::actingAs($admin, 'admin')
            ->test(RemittanceEntriesPage::class)
            ->call('delete', $entry->id)
            ->assertStatus(403);

        $this->assertModelExists($entry);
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

        session()->start();
        $this->actingAs($admin, 'admin');

        return $admin;
    }
}
