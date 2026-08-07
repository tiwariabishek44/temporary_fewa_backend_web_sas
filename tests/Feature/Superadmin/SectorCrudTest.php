<?php

namespace Tests\Feature\Superadmin;

use App\Livewire\Superadmin\Sectors\SectorEdit;
use App\Livewire\Superadmin\Sectors\SectorList;
use App\Models\ModuleSector;
use App\Models\Sector;
use App\Models\SuperadminUser;
use Database\Seeders\SectorSeeder;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class SectorCrudTest extends TestCase
{
    use RefreshDatabase;

    private SuperadminUser $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $hosts = config('tenancy.central_domains', []);
        \URL::defaults(['centraldomain' => $hosts[0] ?? 'localhost']);

        $this->seed(SectorSeeder::class);
        $this->admin = SuperadminUser::create([
            'name' => 'A', 'email' => 'a@b.c', 'password' => bcrypt('x'), 'is_active' => true,
        ]);
        $this->actingAs($this->admin, 'superadmin');
    }

    public function test_list_renders_seeded_sectors(): void
    {
        Livewire::test(SectorList::class)
            ->assertSee('Cooperative')
            ->assertSee('Tourism')
            ->assertSee('NGO');
    }

    public function test_create_persists_a_new_sector(): void
    {
        Livewire::test(SectorList::class)
            ->set('newKey', 'automotive')
            ->set('newName', 'Automotive Federation')
            ->call('createSector')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('sectors', ['key' => 'automotive', 'name' => 'Automotive Federation'], 'central');
    }

    public function test_create_validates_unique_key(): void
    {
        Livewire::test(SectorList::class)
            ->set('newKey', 'cooperative')
            ->set('newName', 'Dup')
            ->call('createSector')
            ->assertHasErrors(['newKey']);
    }

    public function test_edit_updates_metadata(): void
    {
        $coop = Sector::where('key', 'cooperative')->first();

        Livewire::test(SectorEdit::class, ['sector' => $coop])
            ->set('name', 'Cooperatives (Renamed)')
            ->set('description', 'New description')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('Cooperatives (Renamed)', $coop->fresh()->name);
        $this->assertSame('New description', $coop->fresh()->description);
    }

    public function test_soft_disable_via_is_active(): void
    {
        $coop = Sector::where('key', 'cooperative')->first();

        Livewire::test(SectorEdit::class, ['sector' => $coop])
            ->set('is_active', false)
            ->call('save');

        $this->assertFalse($coop->fresh()->is_active);
    }

    public function test_toggle_module_attaches_then_detaches(): void
    {
        $coop = Sector::where('key', 'cooperative')->first();

        ModuleSector::where('sector_id', $coop->id)->delete();

        Livewire::test(SectorEdit::class, ['sector' => $coop])
            ->call('toggleModule', 'members');

        $this->assertDatabaseHas('module_sector', [
            'sector_id' => $coop->id,
            'module_key' => 'members',
        ], 'central');

        Livewire::test(SectorEdit::class, ['sector' => $coop])
            ->call('toggleModule', 'members');

        $this->assertDatabaseMissing('module_sector', [
            'sector_id' => $coop->id,
            'module_key' => 'members',
        ], 'central');
    }

    public function test_create_persists_icon_picked_in_form(): void
    {
        Livewire::test(SectorList::class)
            ->set('newKey', 'automotive')
            ->set('newName', 'Automotive Federation')
            ->set('newIcon', 'wrench')
            ->call('createSector')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('sectors', [
            'key' => 'automotive',
            'icon' => 'wrench',
        ], 'central');
    }
}
