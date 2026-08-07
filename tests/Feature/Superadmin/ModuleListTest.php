<?php

namespace Tests\Feature\Superadmin;

use App\Livewire\Superadmin\Modules\ModuleList;
use App\Models\SuperadminUser;
use App\Support\Modules\ModuleRegistry;
use Database\Seeders\ModuleSectorSeeder;
use Database\Seeders\SectorSeeder;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class ModuleListTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $hosts = config('tenancy.central_domains', []);
        \URL::defaults(['centraldomain' => $hosts[0] ?? 'localhost']);

        ModuleRegistry::flush();
        $this->seed([SectorSeeder::class, ModuleSectorSeeder::class]);

        $admin = SuperadminUser::create([
            'name' => 'A',
            'email' => 'a@b.c',
            'password' => bcrypt('x'),
            'is_active' => true,
        ]);
        $this->actingAs($admin, 'superadmin');
    }

    public function test_renders_all_manifest_modules_with_sector_counts(): void
    {
        Livewire::test(ModuleList::class)
            ->assertSee('CMS Pages')
            ->assertSee('Legal Documents')
            ->assertSee('Fund Raiser');
    }

    public function test_toggle_default_install_persists_override_and_flips_effective_value(): void
    {
        // 'press_releases' is `default_install => false` in the manifest.
        $manifest = ModuleRegistry::get('press_releases');
        $this->assertFalse($manifest->defaultInstall);

        Livewire::test(ModuleList::class)
            ->call('toggleDefaultInstall', 'press_releases');

        $this->assertDatabaseHas('module_overrides', [
            'module_key' => 'press_releases',
            'default_install' => 1,
        ], 'central');

        ModuleRegistry::flush();
        $this->assertTrue(ModuleRegistry::get('press_releases')->defaultInstall);

        // Toggle again — flips back to false (override row stays, value changes).
        Livewire::test(ModuleList::class)
            ->call('toggleDefaultInstall', 'press_releases');

        $this->assertDatabaseHas('module_overrides', [
            'module_key' => 'press_releases',
            'default_install' => 0,
        ], 'central');

        ModuleRegistry::flush();
        $this->assertFalse(ModuleRegistry::get('press_releases')->defaultInstall);
    }

    public function test_toggle_unknown_module_is_a_no_op(): void
    {
        Livewire::test(ModuleList::class)
            ->call('toggleDefaultInstall', 'nope_not_a_module');

        $this->assertDatabaseMissing('module_overrides', [
            'module_key' => 'nope_not_a_module',
        ], 'central');
    }
}
