<?php

namespace Tests\Feature\Services\Admin;

use App\Livewire\Admin\Services\ServicesHub;
use App\Models\AdminUser;
use App\Models\Permission;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\ServiceFieldDefinition;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Services admin hub — 3-card landing behind the single Services sidebar item.
 *
 * Verifies the three cards render with the correct live counts and route links,
 * that per-card manage permissions gate the Categories / Custom Fields links,
 * and that the component aborts 403 without services.view.
 */
class ServicesHubTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    public function test_hub_renders_three_cards_with_counts_and_links(): void
    {
        $this->actingAsAdminWithPermissions([
            'services.view',
            'services.categories.manage',
            'services.fields.manage',
        ]);

        Service::factory()->count(3)->create();
        ServiceCategory::factory()->count(2)->create();
        ServiceFieldDefinition::factory()->count(4)->create();

        Livewire::test(ServicesHub::class)
            // Card 1 (the list) is reachable by any services.view holder, even
            // without services.manage — assert its link is present unconditionally.
            ->assertSeeHtml(route('admin.services.manage'))
            ->assertSeeHtml(route('admin.services.categories'))
            ->assertSeeHtml(route('admin.services.fields'))
            // Assert the FULL trans_choice count strings, not bare digits — the
            // hub view is full of inline-SVG coordinates so '3'/'2'/'4' alone
            // would pass unconditionally.
            ->assertSee(trans_choice('services.hub_count_services', 3, ['count' => 3]))
            ->assertSee(trans_choice('services.hub_count_categories', 2, ['count' => 2]))
            ->assertSee(trans_choice('services.hub_count_fields', 4, ['count' => 4]));
    }

    public function test_hub_hides_category_and_field_links_without_manage_permission(): void
    {
        // Only services.view — Categories & Custom Fields cards must not link.
        $this->actingAsAdminWithPermissions(['services.view']);

        ServiceCategory::factory()->create();
        ServiceFieldDefinition::factory()->create();

        Livewire::test(ServicesHub::class)
            // Services card (the list) is always reachable by a services.view holder.
            ->assertSeeHtml(route('admin.services.manage'))
            // Manage-gated cards render as static (non-link) tiles.
            ->assertDontSeeHtml('href="'.route('admin.services.categories').'"')
            ->assertDontSeeHtml('href="'.route('admin.services.fields').'"');
    }

    public function test_hub_aborts_403_without_view_permission(): void
    {
        $admin = AdminUser::factory()->create();
        session()->start();
        $this->actingAs($admin, 'admin');

        $component = new ServicesHub;

        try {
            $component->mount();
            $this->fail('Expected mount() to abort with 403.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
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
                    'group' => 'services',
                ],
            );

            $admin->permissions()->syncWithoutDetaching([$permission->id]);
        }

        session()->start();
        $this->actingAs($admin, 'admin');

        return $admin;
    }
}
