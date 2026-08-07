<?php

namespace Tests\Feature\Admin\Availability;

use App\Livewire\Admin\Availability\AvailabilityNetworksPage;
use App\Models\AdminUser;
use App\Models\AvailabilityNetwork;
use App\Models\AvailabilityNetworkField;
use App\Models\AvailabilitySubmission;
use App\Models\Permission;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class AvailabilityNetworkDuplicateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    public function test_duplicate_clones_network_and_fields_but_not_submissions(): void
    {
        $admin = AdminUser::factory()->create();
        foreach (['availability.view', 'availability.manage'] as $name) {
            $p = Permission::query()->firstOrCreate(['name' => $name], ['display_name' => $name, 'group' => 'availability']);
            $admin->permissions()->syncWithoutDetaching([$p->id]);
        }
        session()->start();
        $this->actingAs($admin, 'admin');

        $network = AvailabilityNetwork::factory()->create(['slug' => 'rabies-vaccine', 'title_en' => 'Rabies Vaccine', 'status' => 'published']);
        AvailabilityNetworkField::factory()->count(3)->create(['network_id' => $network->id]);
        AvailabilitySubmission::factory()->create(['network_id' => $network->id]);

        Livewire::test(AvailabilityNetworksPage::class)->call('duplicate', $network->id);

        $copy = AvailabilityNetwork::query()->where('id', '!=', $network->id)->latest('id')->first();
        $this->assertNotNull($copy);
        $this->assertNotSame($network->slug, $copy->slug);
        $this->assertSame('draft', $copy->status);
        $this->assertSame(3, $copy->fields()->count());
        $this->assertSame(0, $copy->submissions()->count());
    }
}
