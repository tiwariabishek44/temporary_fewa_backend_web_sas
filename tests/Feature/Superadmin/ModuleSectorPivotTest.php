<?php

namespace Tests\Feature\Superadmin;

use App\Livewire\Superadmin\Sectors\SectorEdit;
use App\Models\ModuleSector;
use App\Models\Sector;
use App\Models\SuperadminUser;
use App\Support\Modules\ModuleRegistry;
use Database\Seeders\ModuleSectorSeeder;
use Database\Seeders\SectorSeeder;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class ModuleSectorPivotTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $hosts = config('tenancy.central_domains', []);
        \URL::defaults(['centraldomain' => $hosts[0] ?? 'localhost']);

        ModuleRegistry::flush();
        $this->seed([SectorSeeder::class, ModuleSectorSeeder::class]);
        $admin = SuperadminUser::create(['name' => 'A', 'email' => 'a@b.c', 'password' => bcrypt('x'), 'is_active' => true]);
        $this->actingAs($admin, 'superadmin');
    }

    public function test_attach_module_to_sector(): void
    {
        $tourism = Sector::where('key', 'tourism')->first();
        Livewire::test(SectorEdit::class, ['sector' => $tourism])
            ->call('attachModule', 'legal_documents')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('module_sector', [
            'sector_id' => $tourism->id, 'module_key' => 'legal_documents',
        ], 'central');
    }

    public function test_detach_module_from_sector(): void
    {
        $coop = Sector::where('key', 'cooperative')->first();
        $this->assertDatabaseHas('module_sector', ['sector_id' => $coop->id, 'module_key' => 'legal_documents'], 'central');

        Livewire::test(SectorEdit::class, ['sector' => $coop])
            ->call('detachModule', 'legal_documents')
            ->assertHasNoErrors();

        $this->assertDatabaseMissing('module_sector', ['sector_id' => $coop->id, 'module_key' => 'legal_documents'], 'central');
    }

    public function test_set_override_default_install(): void
    {
        $coop = Sector::where('key', 'cooperative')->first();
        Livewire::test(SectorEdit::class, ['sector' => $coop])
            ->call('overrideDefaultInstall', 'legal_documents', true);

        $row = ModuleSector::where('sector_id', $coop->id)->where('module_key', 'legal_documents')->first();
        $this->assertTrue($row->override_default_install);
    }

    public function test_attach_unknown_module_rejects(): void
    {
        $coop = Sector::where('key', 'cooperative')->first();
        Livewire::test(SectorEdit::class, ['sector' => $coop])
            ->call('attachModule', 'does_not_exist')
            ->assertHasErrors(['module']);
    }
}
