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

/**
 * A tenant-locked module (`only_tenants`) must never become attachable to a
 * sector — that stray `module_sector` pivot row is exactly what would leak the
 * module into every tenant in the sector. SectorEdit::toggleModule() refuses
 * new attaches for locked modules while still allowing an existing (stray) row
 * to be detached for cleanup.
 *
 * (Note: the older ModuleSectorPivotTest targets removed attachModule/
 * detachModule/overrideDefaultInstall methods and is stale; SectorEdit now
 * exposes a single toggleModule() action, which is what this suite exercises.)
 */
class SectorEditLockedModuleTest extends TestCase
{
    use RefreshDatabase;

    private Sector $sector;

    protected function setUp(): void
    {
        parent::setUp();

        $hosts = config('tenancy.central_domains', []);
        \URL::defaults(['centraldomain' => $hosts[0] ?? 'localhost']);

        ModuleRegistry::flush();
        $this->seed([SectorSeeder::class, ModuleSectorSeeder::class]);

        $this->sector = Sector::where('key', 'cooperative')->firstOrFail();

        $admin = SuperadminUser::create(['name' => 'A', 'email' => 'a@b.c', 'password' => bcrypt('x'), 'is_active' => true]);
        $this->actingAs($admin, 'superadmin');
    }

    public function test_toggle_does_not_attach_locked_ncda_business_directory_and_errors(): void
    {
        Livewire::test(SectorEdit::class, ['sector' => $this->sector])
            ->call('toggleModule', 'ncda_business_directory')
            ->assertHasErrors(['module']);

        $this->assertDatabaseMissing('module_sector', [
            'sector_id' => $this->sector->id,
            'module_key' => 'ncda_business_directory',
        ], 'central');
    }

    public function test_toggle_does_not_attach_locked_availability_networks_and_errors(): void
    {
        Livewire::test(SectorEdit::class, ['sector' => $this->sector])
            ->call('toggleModule', 'availability_networks')
            ->assertHasErrors(['module']);

        $this->assertDatabaseMissing('module_sector', [
            'sector_id' => $this->sector->id,
            'module_key' => 'availability_networks',
        ], 'central');
    }

    public function test_toggle_does_not_attach_locked_medicines_and_errors(): void
    {
        Livewire::test(SectorEdit::class, ['sector' => $this->sector])
            ->call('toggleModule', 'medicines')
            ->assertHasErrors(['module']);

        $this->assertDatabaseMissing('module_sector', [
            'sector_id' => $this->sector->id,
            'module_key' => 'medicines',
        ], 'central');
    }

    /**
     * Positive control — a normal (unlocked) module still attaches, proving the
     * guard is specific to locked modules and did not break the happy path.
     */
    public function test_toggle_still_attaches_a_normal_module(): void
    {
        // Pick any real, unlocked module that is not already in this sector.
        $normalKey = ModuleRegistry::all()
            ->first(fn ($m) => $m->onlyTenants === []
                && ! ModuleSector::where('sector_id', $this->sector->id)->where('module_key', $m->key)->exists())
            ->key;

        Livewire::test(SectorEdit::class, ['sector' => $this->sector])
            ->call('toggleModule', $normalKey)
            ->assertHasNoErrors();

        $this->assertDatabaseHas('module_sector', [
            'sector_id' => $this->sector->id,
            'module_key' => $normalKey,
        ], 'central');
    }

    /**
     * Cleanup path — a pre-existing stray pivot row for a locked module can
     * still be DETACHED (toggle removes it) so superadmins can repair old data.
     */
    public function test_toggle_detaches_a_pre_existing_stray_locked_row(): void
    {
        ModuleSector::create([
            'sector_id' => $this->sector->id,
            'module_key' => 'availability_networks',
            'sort_order' => 999,
        ]);

        Livewire::test(SectorEdit::class, ['sector' => $this->sector])
            ->call('toggleModule', 'availability_networks')
            ->assertHasNoErrors();

        $this->assertDatabaseMissing('module_sector', [
            'sector_id' => $this->sector->id,
            'module_key' => 'availability_networks',
        ], 'central');
    }

    /**
     * The detach path above is only useful if the UI can reach it. A locked
     * module with NO pivot row renders as a disabled checkbox (nothing to
     * detach, attaching is refused) — so it must carry no wire:click.
     */
    public function test_locked_module_without_a_pivot_row_renders_no_toggle_action(): void
    {
        Livewire::test(SectorEdit::class, ['sector' => $this->sector])
            ->assertDontSeeHtml("toggleModule('medicines')")
            ->assertDontSeeHtml("toggleModule('availability_networks')");
    }

    /**
     * ...but a locked module that DOES have a stray pivot row must stay
     * clickable, otherwise toggleModule()'s deliberately-preserved detach path
     * is unreachable from the superadmin UI (checkbox rendered checked AND
     * disabled = stray data no one can clean up).
     */
    public function test_locked_module_with_a_stray_pivot_row_renders_the_detach_action(): void
    {
        ModuleSector::create([
            'sector_id' => $this->sector->id,
            'module_key' => 'medicines',
            'sort_order' => 999,
        ]);

        Livewire::test(SectorEdit::class, ['sector' => $this->sector])
            ->assertSeeHtml("toggleModule('medicines')")
            // Still locked → the other locked modules stay non-clickable.
            ->assertDontSeeHtml("toggleModule('availability_networks')");
    }

    /** The stray row is detachable for medicines too, not just availability_networks. */
    public function test_toggle_detaches_a_stray_medicines_row(): void
    {
        ModuleSector::create([
            'sector_id' => $this->sector->id,
            'module_key' => 'medicines',
            'sort_order' => 999,
        ]);

        Livewire::test(SectorEdit::class, ['sector' => $this->sector])
            ->call('toggleModule', 'medicines')
            ->assertHasNoErrors();

        $this->assertDatabaseMissing('module_sector', [
            'sector_id' => $this->sector->id,
            'module_key' => 'medicines',
        ], 'central');
    }
}
