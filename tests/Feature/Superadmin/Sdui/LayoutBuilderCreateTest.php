<?php

namespace Tests\Feature\Superadmin\Sdui;

use App\Livewire\Superadmin\Sdui\LayoutBuilder;
use App\Models\SduiLayout;
use App\Models\SuperadminUser;
use App\Models\Tenant;
use Database\Seeders\SduiFederationLayoutSeeder;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Creating a layout.
 *
 * The builder was edit-only: `save()` did `where('key', …)->firstOrFail()`, so a
 * layout had to already exist in the database. There was no "New" button and no
 * `create()` method, which is why only `federation` was ever seeded and a fresh
 * install showed an un-actionable empty table. Creating a layout meant a
 * developer writing a seeder — for a screen whose entire purpose is letting a
 * non-engineer compose one.
 */
class LayoutBuilderCreateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $hosts = config('tenancy.central_domains', []);
        \URL::defaults(['centraldomain' => $hosts[0] ?? 'localhost']);

        $this->seed([SduiFederationLayoutSeeder::class]);

        $admin = SuperadminUser::create([
            'name' => 'Test Admin',
            'email' => 'sdui-create-test@example.com',
            'password' => bcrypt('password'),
            'is_active' => true,
        ]);
        $this->actingAs($admin, 'superadmin');
    }

    public function test_a_new_layout_starts_as_a_draft_with_a_nav_that_meets_the_floor(): void
    {
        Livewire::test(LayoutBuilder::class)
            ->call('startCreate')
            ->set('newName', 'Sports Club')
            ->call('createLayout')
            ->assertHasNoErrors()
            ->assertSet('selectedKey', 'sports_club');

        $layout = SduiLayout::where('key', 'sports_club')->firstOrFail();

        $this->assertSame('Sports Club', $layout->name);
        // Draft: it cannot be assigned to a tenant until an admin publishes it.
        $this->assertSame('draft', $layout->status);

        // A brand-new layout must already satisfy the floor, or the admin's first
        // save() would fail on a layout they had not yet touched.
        $nav = $layout->navItems()->orderBy('position')->pluck('tab_id')->all();
        $this->assertContains('home', $nav);
        $this->assertContains('you', $nav);
        $this->assertGreaterThanOrEqual(3, count($nav));
        $this->assertLessThanOrEqual(5, count($nav));
    }

    public function test_a_blank_name_is_rejected(): void
    {
        Livewire::test(LayoutBuilder::class)
            ->call('startCreate')
            ->set('newName', '   ')
            ->call('createLayout')
            ->assertHasErrors('newName');

        $this->assertSame(1, SduiLayout::count());
    }

    public function test_a_name_with_no_usable_characters_is_rejected(): void
    {
        Livewire::test(LayoutBuilder::class)
            ->call('startCreate')
            ->set('newName', '!!!')
            ->call('createLayout')
            ->assertHasErrors('newName');
    }

    public function test_a_duplicate_key_is_rejected(): void
    {
        Livewire::test(LayoutBuilder::class)
            ->call('startCreate')
            ->set('newName', 'Federation')
            ->call('createLayout')
            ->assertHasErrors('newName');

        $this->assertSame(1, SduiLayout::where('key', 'federation')->count());
    }

    public function test_cloning_copies_nav_and_sections_as_a_new_draft(): void
    {
        Livewire::test(LayoutBuilder::class)
            ->call('cloneLayout', 'federation')
            ->assertSet('selectedKey', 'federation_copy');

        $original = SduiLayout::with(['navItems', 'sections'])->where('key', 'federation')->firstOrFail();
        $copy = SduiLayout::with(['navItems', 'sections'])->where('key', 'federation_copy')->firstOrFail();

        $this->assertSame('draft', $copy->status);
        $this->assertSame($original->navItems->count(), $copy->navItems->count());
        $this->assertSame($original->sections->count(), $copy->sections->count());
        $this->assertSame(
            $original->navItems->pluck('tab_id')->all(),
            $copy->navItems->pluck('tab_id')->all(),
        );
    }

    public function test_publishing_toggles_status_both_ways(): void
    {
        $component = Livewire::test(LayoutBuilder::class);

        $component->call('togglePublished', 'federation');
        $this->assertSame('draft', SduiLayout::where('key', 'federation')->value('status'));

        $component->call('togglePublished', 'federation');
        $this->assertSame('published', SduiLayout::where('key', 'federation')->value('status'));
    }

    public function test_a_layout_a_tenant_still_uses_cannot_be_deleted(): void
    {
        // Drop one that a tenant points at and that tenant's app dies with
        // 404 sdui_layout_not_found — the same class of failure as the unseeded
        // `generic` key. The backend is the only thing that knows what is in use.
        $tenant = Tenant::create([
            'id' => 't-uses-federation',
            'name' => 'Uses Federation',
            'slug' => 'uses-federation',
            'admin_email' => 'a@example.com',
            'admin_name' => 'Admin',
            'status' => 'active',
        ]);
        $tenant->platform_settings = ['sdui' => ['layout_key' => 'federation']];
        $tenant->save();

        Livewire::test(LayoutBuilder::class)
            ->call('deleteLayout', 'federation')
            ->assertHasErrors('delete');

        $this->assertTrue(SduiLayout::where('key', 'federation')->exists());
    }

    public function test_an_unused_layout_can_be_deleted(): void
    {
        Livewire::test(LayoutBuilder::class)
            ->call('startCreate')
            ->set('newName', 'Throwaway')
            ->call('createLayout')
            ->call('deleteLayout', 'throwaway')
            ->assertHasNoErrors()
            ->assertSet('selectedKey', null);

        $this->assertFalse(SduiLayout::where('key', 'throwaway')->exists());
    }
}
