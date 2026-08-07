<?php

namespace Tests\Feature\Admin\Availability;

use App\Livewire\Admin\Availability\AvailabilityNetworkForm;
use App\Models\AdminUser;
use App\Models\AvailabilityNetwork;
use App\Models\Permission;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class AvailabilityNetworkFormTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    public function test_create_saves_network_with_unique_slug(): void
    {
        $this->makeAdmin();

        Livewire::test(AvailabilityNetworkForm::class)
            ->set('title_en', 'Rabies Vaccine')
            ->set('status', 'draft')
            ->set('business_source', 'business_listings')
            ->call('save')
            ->assertHasNoErrors();

        $network = AvailabilityNetwork::firstWhere('title_en', 'Rabies Vaccine');
        $this->assertNotNull($network);
        $this->assertSame('rabies-vaccine', $network->slug);
    }

    public function test_edit_regenerates_slug_when_title_changes(): void
    {
        // Renaming a network now re-derives its slug from the new title_en. This
        // reverses the earlier "slug frozen on edit" behavior: a network created
        // as "Untitled Network" otherwise stayed at /availability/untitled-network
        // forever, with no slug field in the UI to fix it. Tradeoff (accepted): a
        // rename changes the public URL and 404s the old one.
        $this->makeAdmin();
        $network = AvailabilityNetwork::factory()->create(['slug' => 'rabies-vaccine', 'title_en' => 'Rabies Vaccine']);

        Livewire::test(AvailabilityNetworkForm::class, ['network' => $network])
            ->set('title_en', 'Rabies Vaccine (2026)')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('rabies-vaccine-2026', $network->fresh()->slug);
        $this->assertSame('Rabies Vaccine (2026)', $network->fresh()->title_en);
    }

    public function test_edit_without_title_change_keeps_slug(): void
    {
        // Editing only status/description (title_en unchanged) must NOT churn the
        // public URL — the slug is regenerated solely on a title change.
        $this->makeAdmin();
        $network = AvailabilityNetwork::factory()->create([
            'slug' => 'rabies-vaccine',
            'title_en' => 'Rabies Vaccine',
            'status' => 'draft',
        ]);

        Livewire::test(AvailabilityNetworkForm::class, ['network' => $network])
            ->set('status', 'published')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('rabies-vaccine', $network->fresh()->slug);
        $this->assertSame('published', $network->fresh()->status);
    }

    public function test_rename_avoids_collision_with_another_network(): void
    {
        // A rename whose slug would collide with a DIFFERENT network gets the
        // incrementing -N suffix (uniqueSlug), while still excluding the row's own
        // id so it never collides with itself.
        $this->makeAdmin();
        AvailabilityNetwork::factory()->create(['slug' => 'insulin', 'title_en' => 'Insulin']);
        $network = AvailabilityNetwork::factory()->create(['slug' => 'paracetamol', 'title_en' => 'Paracetamol']);

        Livewire::test(AvailabilityNetworkForm::class, ['network' => $network])
            ->set('title_en', 'Insulin')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('insulin-2', $network->fresh()->slug);
    }

    public function test_title_en_is_required(): void
    {
        $this->makeAdmin();

        Livewire::test(AvailabilityNetworkForm::class)
            ->set('title_en', '')
            ->call('save')
            ->assertHasErrors(['title_en']);
    }

    public function test_save_redirects_to_networks_index(): void
    {
        $this->makeAdmin();

        Livewire::test(AvailabilityNetworkForm::class)
            ->set('title_en', 'Insulin')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('admin.availability.index'));
    }

    public function test_save_and_new_persists_then_resets_to_blank_create_state(): void
    {
        $this->makeAdmin();

        // saveAndNew() must persist AND clear networkId + the field buffers so a
        // follow-up save creates a NEW row rather than updating the first one.
        $component = Livewire::test(AvailabilityNetworkForm::class)
            ->set('title_en', 'First Network')
            ->set('status', 'published')
            ->call('saveAndNew')
            ->assertHasNoErrors()
            ->assertSet('networkId', null)
            ->assertSet('title_en', '')
            ->assertSet('status', 'draft')
            ->assertSet('business_source', 'business_listings');

        $component
            ->set('title_en', 'Second Network')
            ->call('saveAndNew')
            ->assertHasNoErrors();

        $this->assertSame(2, AvailabilityNetwork::query()->count());
        $this->assertNotNull(AvailabilityNetwork::firstWhere('title_en', 'First Network'));
        $this->assertNotNull(AvailabilityNetwork::firstWhere('title_en', 'Second Network'));
    }

    public function test_delete_soft_deletes_and_redirects(): void
    {
        $this->makeAdmin();
        $network = AvailabilityNetwork::factory()->create();

        Livewire::test(AvailabilityNetworkForm::class, ['network' => $network])
            ->call('delete')
            ->assertRedirect(route('admin.availability.index'));

        $this->assertSoftDeleted('availability_networks', ['id' => $network->id]);
    }

    private function makeAdmin(): void
    {
        $admin = AdminUser::factory()->create();
        foreach (['availability.view', 'availability.manage'] as $name) {
            $p = Permission::query()->firstOrCreate(['name' => $name], ['display_name' => $name, 'group' => 'availability']);
            $admin->permissions()->syncWithoutDetaching([$p->id]);
        }
        session()->start();
        $this->actingAs($admin, 'admin');
    }
}
