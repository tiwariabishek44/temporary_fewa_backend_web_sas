<?php

namespace Tests\Feature\Admin\Availability;

use App\Livewire\Admin\Availability\AvailabilityNetworksPage;
use App\Models\AdminUser;
use App\Models\AvailabilityNetwork;
use App\Models\Permission;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class AvailabilityNetworksPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    public function test_view_permission_required_to_mount(): void
    {
        $admin = AdminUser::factory()->create();
        session()->start();
        $this->actingAs($admin, 'admin');

        Livewire::test(AvailabilityNetworksPage::class)->assertStatus(403);
    }

    public function test_new_network_entry_links_to_create_form_without_making_a_draft(): void
    {
        $this->makeAdmin('availability.manage');

        // The "+ New network" control is a plain link to the clean create form
        // now (the old createBlank anti-pattern INSERTed an "Untitled Network"
        // draft on click). Mounting the list must render that link and must NOT
        // create any row.
        Livewire::test(AvailabilityNetworksPage::class)
            ->assertSee(route('admin.availability.networks.create'), false);

        $this->assertSame(0, AvailabilityNetwork::query()->count());
    }

    public function test_toggle_publish_flips_status(): void
    {
        $this->makeAdmin('availability.manage');
        $network = AvailabilityNetwork::factory()->create(['status' => 'draft']);

        Livewire::test(AvailabilityNetworksPage::class)->call('togglePublish', $network->id);

        $this->assertSame('published', $network->fresh()->status);
    }

    public function test_delete_soft_deletes_network(): void
    {
        $this->makeAdmin('availability.manage');
        $network = AvailabilityNetwork::factory()->create();

        Livewire::test(AvailabilityNetworksPage::class)->call('delete', $network->id);

        $this->assertSoftDeleted('availability_networks', ['id' => $network->id]);
    }

    private function makeAdmin(string $permission): AdminUser
    {
        $admin = AdminUser::factory()->create();
        $perm = Permission::query()->firstOrCreate(
            ['name' => $permission],
            ['display_name' => $permission, 'group' => 'availability'],
        );
        // View is implied by manage in the UI; grant both so mount() passes.
        $view = Permission::query()->firstOrCreate(
            ['name' => 'availability.view'],
            ['display_name' => 'View', 'group' => 'availability'],
        );
        $admin->permissions()->syncWithoutDetaching([$perm->id, $view->id]);
        session()->start();
        $this->actingAs($admin, 'admin');

        return $admin;
    }
}
