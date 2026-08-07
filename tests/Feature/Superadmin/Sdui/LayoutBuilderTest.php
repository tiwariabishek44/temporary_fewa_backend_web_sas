<?php

namespace Tests\Feature\Superadmin\Sdui;

use App\Livewire\Superadmin\Sdui\LayoutBuilder;
use App\Models\SduiLayout;
use App\Models\SduiLayoutNav;
use App\Models\SduiLayoutSection;
use App\Models\SuperadminUser;
use Database\Seeders\SduiFederationLayoutSeeder;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class LayoutBuilderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $hosts = config('tenancy.central_domains', []);
        \URL::defaults(['centraldomain' => $hosts[0] ?? 'localhost']);

        $this->seed([SduiFederationLayoutSeeder::class]);

        $admin = SuperadminUser::create([
            'name'      => 'Test Admin',
            'email'     => 'sdui-test@example.com',
            'password'  => bcrypt('password'),
            'is_active' => true,
        ]);
        $this->actingAs($admin, 'superadmin');
    }

    // ── 1. List mode ──────────────────────────────────────────────────────

    public function test_page_renders_and_lists_federation_layout(): void
    {
        Livewire::test(LayoutBuilder::class)
            ->assertOk()
            ->assertSee('federation')
            ->assertSee('Federation');
    }

    // ── 2. select() loads nav + sections ─────────────────────────────────

    public function test_select_loads_nav_and_sections(): void
    {
        $component = Livewire::test(LayoutBuilder::class)
            ->call('select', 'federation');

        $component->assertSet('selectedKey', 'federation');

        $nav = $component->get('nav');
        $this->assertSame(['home', 'training', 'business', 'about', 'you'], $nav);

        $sections = $component->get('sections');
        $this->assertCount(6, $sections);
    }

    // ── 3. Nav manipulation ───────────────────────────────────────────────

    public function test_add_nav_appends_new_tab(): void
    {
        $component = Livewire::test(LayoutBuilder::class)
            ->call('select', 'federation');

        // Remove 'training' and 'business' to make room (nav is 5, max 5)
        // Actually federation has 5; we need to remove one first to add events
        $component->call('removeNav', 1); // remove 'training' → 4 tabs

        $nav = $component->get('nav');
        $this->assertNotContains('training', $nav);

        $component->call('addNav', 'events');
        $nav = $component->get('nav');
        $this->assertContains('events', $nav);
        $this->assertSame('events', end($nav));
    }

    public function test_add_nav_ignores_duplicate(): void
    {
        $component = Livewire::test(LayoutBuilder::class)
            ->call('select', 'federation');

        $countBefore = count($component->get('nav'));
        $component->call('addNav', 'home'); // already present
        $this->assertCount($countBefore, $component->get('nav'));
    }

    public function test_move_nav_reorders_tabs(): void
    {
        $component = Livewire::test(LayoutBuilder::class)
            ->call('select', 'federation');

        // nav = [home, training, business, about, you]
        // Move index 1 (training) up — should have no effect (home is first)
        // Move index 2 (business) up → should swap with training
        $component->call('moveNav', 2, -1);
        $nav = $component->get('nav');
        $this->assertSame('business', $nav[1]);
        $this->assertSame('training', $nav[2]);
    }

    public function test_move_nav_at_boundary_is_no_op(): void
    {
        $component = Livewire::test(LayoutBuilder::class)
            ->call('select', 'federation');

        $navBefore = $component->get('nav');
        $component->call('moveNav', 0, -1); // at top, move up — no-op
        $this->assertSame($navBefore, $component->get('nav'));
    }

    public function test_remove_nav_removes_tab(): void
    {
        $component = Livewire::test(LayoutBuilder::class)
            ->call('select', 'federation');

        $component->call('removeNav', 1); // remove 'training'
        $nav = $component->get('nav');
        $this->assertNotContains('training', $nav);
        $this->assertCount(4, $nav);
    }

    // ── 4. save() persists valid layout ──────────────────────────────────

    public function test_save_persists_valid_edited_layout(): void
    {
        $component = Livewire::test(LayoutBuilder::class)
            ->call('select', 'federation');

        // Remove 'business' (index 2), add 'events' at end → still 5 tabs with home+you
        $component->call('removeNav', 2); // nav: home, training, about, you
        $component->call('addNav', 'events'); // nav: home, training, about, you, events

        $layout = SduiLayout::where('key', 'federation')->first();
        $versionBefore = $layout->version;

        $component->call('save');

        // No save errors
        $component->assertHasNoErrors('save');

        // DB nav rows match
        $storedNav = SduiLayoutNav::where('layout_id', $layout->id)->orderBy('position')->pluck('tab_id')->all();
        $this->assertSame(['home', 'training', 'about', 'you', 'events'], $storedNav);

        // Version bumped
        $layout->refresh();
        $this->assertSame($versionBefore + 1, $layout->version);
    }

    // ── 5. save() rejects invalid nav ────────────────────────────────────

    public function test_save_is_rejected_when_home_removed(): void
    {
        $component = Livewire::test(LayoutBuilder::class)
            ->call('select', 'federation');

        // Remove 'home' (index 0)
        $component->call('removeNav', 0);

        $layout = SduiLayout::where('key', 'federation')->first();
        $navCountBefore = $layout->navItems()->count();

        $component->call('save');

        // Error reported via Livewire error bag
        $component->assertHasErrors('save');

        // DB unchanged
        $this->assertSame($navCountBefore, $layout->navItems()->count());
    }

    public function test_save_is_rejected_when_tab_count_exceeds_5(): void
    {
        // Seed a layout with only 3 tabs so we can add more
        $layout = SduiLayout::where('key', 'federation')->first();
        $layout->navItems()->delete();
        SduiLayoutNav::insert([
            ['layout_id' => $layout->id, 'position' => 0, 'tab_id' => 'home',   'label' => 'Home',    'created_at' => now(), 'updated_at' => now()],
            ['layout_id' => $layout->id, 'position' => 1, 'tab_id' => 'about',  'label' => 'About',   'created_at' => now(), 'updated_at' => now()],
            ['layout_id' => $layout->id, 'position' => 2, 'tab_id' => 'you',    'label' => 'You',     'created_at' => now(), 'updated_at' => now()],
        ]);

        $component = Livewire::test(LayoutBuilder::class)
            ->call('select', 'federation');

        // Add 3 more → total 6
        $component->call('addNav', 'events');
        $component->call('addNav', 'training');
        $component->call('addNav', 'loans');

        $navCountBefore = $layout->navItems()->count();

        $component->call('save');

        // Error reported via Livewire error bag
        $component->assertHasErrors('save');

        // DB unchanged (still the 3 rows we seeded)
        $this->assertSame($navCountBefore, $layout->navItems()->count());
    }

    public function test_save_is_rejected_when_duplicate_tab_present(): void
    {
        $component = Livewire::test(LayoutBuilder::class)
            ->call('select', 'federation');

        // Force a duplicate by directly setting the nav array
        // (addNav guards against it, so we go via setProperty)
        $component->set('nav', ['home', 'training', 'home', 'about', 'you']);

        $layout = SduiLayout::where('key', 'federation')->first();
        $navCountBefore = $layout->navItems()->count();

        $component->call('save');

        // Error reported via Livewire error bag
        $component->assertHasErrors('save');

        $this->assertSame($navCountBefore, $layout->navItems()->count());
    }

    // ── 6. save() rejects invalid section widget / config ────────────────

    public function test_save_rejected_when_section_widget_tag_unknown(): void
    {
        $component = Livewire::test(LayoutBuilder::class)
            ->call('select', 'federation');

        $layout = SduiLayout::where('key', 'federation')->first();
        $navCountBefore     = $layout->navItems()->count();
        $sectionCountBefore = $layout->sections()->count();

        // Force an unknown widget tag directly via set (bypasses addWidget guard)
        $component->set('sections', [['widget' => 'not_a_real_widget', 'config' => '{}']]);

        $component->call('save');

        $component->assertHasErrors('save');

        $this->assertSame($navCountBefore, $layout->navItems()->count());
        $this->assertSame($sectionCountBefore, $layout->sections()->count());
    }

    public function test_save_rejected_when_section_config_invalid_json(): void
    {
        $component = Livewire::test(LayoutBuilder::class)
            ->call('select', 'federation');

        $layout = SduiLayout::where('key', 'federation')->first();
        $navCountBefore     = $layout->navItems()->count();
        $sectionCountBefore = $layout->sections()->count();

        // Get a real widget tag so only config is bad
        $sections = $component->get('sections');
        $validTag = $sections[0]['widget'] ?? 'info_card';

        $component->set('sections', [['widget' => $validTag, 'config' => '{bad']]);

        $component->call('save');

        $component->assertHasErrors('save');

        $this->assertSame($navCountBefore, $layout->navItems()->count());
        $this->assertSame($sectionCountBefore, $layout->sections()->count());
    }

    // ── 7. addWidget + save persists new section ──────────────────────────

    public function test_add_widget_and_save_persists_new_section(): void
    {
        $component = Livewire::test(LayoutBuilder::class)
            ->call('select', 'federation');

        $sectionsBefore = $component->get('sections');
        $countBefore = count($sectionsBefore);

        $component->call('addWidget', 'info_card');

        $sections = $component->get('sections');
        $this->assertCount($countBefore + 1, $sections);
        $this->assertSame('info_card', end($sections)['widget']);

        // A new widget is seeded with a blank config from the manifest, so its
        // required admin fields must be filled before it can be saved.
        $component->set("sections.{$countBefore}.config.title", 'About the Federation');

        $layout = SduiLayout::where('key', 'federation')->first();
        $component->call('save');

        $component->assertHasNoErrors('save');

        $storedSections = SduiLayoutSection::where('layout_id', $layout->id)
            ->orderBy('position')
            ->get();

        $this->assertCount($countBefore + 1, $storedSections);
        $this->assertSame('info_card', $storedSections->last()->widget_tag);
        $this->assertSame('About the Federation', $storedSections->last()->config['title']);
    }

    public function test_a_widget_cannot_be_saved_without_its_required_admin_fields(): void
    {
        $component = Livewire::test(LayoutBuilder::class)->call('select', 'federation');
        $before = count($component->get('sections'));

        // info_card requires `title`, and blankConfig leaves it null.
        $component->call('addWidget', 'info_card')->call('save')->assertHasErrors('save');

        $layout = SduiLayout::where('key', 'federation')->first();
        $this->assertCount($before, SduiLayoutSection::where('layout_id', $layout->id)->get());
    }

    public function test_a_widget_never_asks_an_admin_for_a_field_the_server_fills(): void
    {
        // content_rail.items is `required: true` and filled by the composer from
        // the news feed. membership_card's identity comes from the authenticated
        // member. Neither may block a save, and neither is seeded into the config.
        $component = Livewire::test(LayoutBuilder::class)->call('select', 'federation');

        $component->call('addWidget', 'membership_card');
        $sections = $component->get('sections');
        $added = end($sections);

        $this->assertSame('membership_card', $added['widget']);
        $this->assertArrayNotHasKey('member_name', $added['config']);
        $this->assertArrayNotHasKey('member_code', $added['config']);
        // `renew_label` is chrome the app localises — filled_by: app. The form
        // must not ask for it either, so the blank config never seeds it.
        $this->assertArrayNotHasKey('renew_label', $added['config']);
        $this->assertArrayHasKey('renew_action', $added['config']);

        // Saves clean: it has no required admin fields at all.
        $component->call('save')->assertHasNoErrors('save');
    }
}
