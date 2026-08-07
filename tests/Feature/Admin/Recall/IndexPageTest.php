<?php

namespace Tests\Feature\Admin\Recall;

use App\Livewire\Admin\Recall\Index;
use App\Models\AdminUser;
use App\Models\AppSetting;
use App\Models\Permission;
use App\Models\RecallNotice;
use App\Support\Settings\Settings;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases;
use Tests\TestCase;

class IndexPageTest extends TestCase
{
    use RefreshTwoDatabases;

    protected function setUp(): void
    {
        parent::setUp();

        // Ensure the Settings cache is cold so AppSetting reads are fresh.
        Settings::flushCache();
    }

    protected function tearDown(): void
    {
        Settings::flushCache();
        parent::tearDown();
    }

    // -----------------------------------------------------------------------
    // Helpers
    // -----------------------------------------------------------------------

    /**
     * The recall_reporting module is "enabled" by default when no AppSetting
     * row exists (Settings::isModuleEnabled defaults to true). This helper
     * just ensures the cache is flushed so any prior test's settings writes
     * don't bleed through.
     */
    private function installRecallModule(): void
    {
        // Remove any AppSetting row that disables the module, then flush cache.
        AppSetting::where('key', 'modules.recall_reporting')->delete();
        Settings::flushCache();
    }

    /**
     * Explicitly disable the module by creating an AppSetting row and
     * flushing the cache so CheckModuleEnabled sees the new value.
     */
    private function disableRecallModule(): void
    {
        AppSetting::updateOrCreate(
            ['key' => 'modules.recall_reporting'],
            ['value_bool' => false],
        );
        Settings::flushCache();
    }

    /**
     * @param list<string> $permissions
     */
    private function adminWith(array $permissions): AdminUser
    {
        $admin = AdminUser::factory()->create();

        foreach ($permissions as $name) {
            $perm = Permission::firstOrCreate(
                ['name' => $name],
                ['display_name' => ucfirst(str_replace('.', ' ', $name)), 'group' => 'recall'],
            );
            $admin->permissions()->syncWithoutDetaching([$perm->id]);
        }

        session()->start();
        $this->actingAs($admin, 'admin');

        return $admin;
    }

    // -----------------------------------------------------------------------
    // Tests
    // -----------------------------------------------------------------------

    public function test_lists_recalls_for_admin_with_view_permission(): void
    {
        $this->installRecallModule();
        $admin = $this->adminWith(['recall.notices.view']);
        RecallNotice::factory()->count(3)->create(['title_en' => 'Test recall row']);

        Livewire::actingAs($admin, 'admin')
            ->test(Index::class)
            ->assertSee('Test recall row');
    }

    public function test_filter_by_status(): void
    {
        $this->installRecallModule();
        $admin = $this->adminWith(['recall.notices.view']);
        RecallNotice::factory()->count(2)->create(['status' => 'draft', 'title_en' => 'DRAFT-ROW']);
        RecallNotice::factory()->published()->count(1)->create(['title_en' => 'PUBLISHED-ROW']);

        Livewire::actingAs($admin, 'admin')
            ->test(Index::class)
            ->set('filterStatus', 'published')
            ->assertSee('PUBLISHED-ROW')
            ->assertDontSee('DRAFT-ROW');
    }

    public function test_route_404s_when_module_not_installed(): void
    {
        $this->disableRecallModule();
        $admin = $this->adminWith(['recall.notices.view']);

        $this->actingAs($admin, 'admin')
            ->get('/admin/recalls')
            ->assertNotFound();
    }
}
