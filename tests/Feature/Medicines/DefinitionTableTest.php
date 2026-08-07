<?php

namespace Tests\Feature\Medicines;

use App\Livewire\Admin\Medicines\DefinitionTable;
use App\Models\AdminUser;
use App\Models\AppSetting;
use App\Models\Definition;
use App\Models\Permission;
use App\Models\TenantModule;
use App\Support\Settings\Settings;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\InitializesNcdaTenant;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Medicines → Definitions (Wave 1A) — the admin glossary editor.
 *
 * The glossary was IMPORT-ONLY before this component: DIMS seeded 16 English
 * terms and NCDA had no way to write the Nepali the public page falls back away
 * from. These tests pin the two things that make the form trustworthy rather
 * than merely present:
 *
 *   1. A whitespace-only Nepali box does not become a "real" translation. This
 *      is the one that matters. `trim()` would let U+00A0 through, the page
 *      would render a blank-looking heading, and the "translated" badge would
 *      say the term WAS translated. Every such value must land as blank.
 *   2. There is no delete. A deleted term orphans the public page's inbound
 *      /medicines/definitions links, so deactivate replaces it — and deactivate
 *      must actually reach the reader, or it is a toggle nothing consults.
 */
class DefinitionTableTest extends TestCase
{
    use InitializesNcdaTenant, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
        ]);

        Cache::flush();
        Settings::flushCache();

        $this->initializeNcdaTenant();

        // `medicines` is tenant-locked (only_tenants=['ncda']), so both
        // authorities must say installed or the HTTP cases 404 at the module
        // gate before they ever reach the permission gate.
        TenantModule::create([
            'tenant_id' => tenant()->id,
            'module_key' => 'medicines',
            'is_installed' => true,
        ]);
        AppSetting::query()->updateOrCreate(['key' => 'modules.medicines'], ['value_bool' => true]);
        Settings::flushCache();
    }

    // -------------------------------------------------------------------------
    // 1. Unicode blanks — the critical case
    // -------------------------------------------------------------------------

    /**
     * A Nepali body of nothing but invisible characters is an EMPTY TEXTAREA, not
     * a translation. `trim()` strips ASCII whitespace only, so each of these
     * would survive it and be stored as genuine Nepali: the public page would
     * render a heading that looks blank, and isTranslatedInto('ne') would return
     * true — the badge would lie.
     *
     * U+00A0 is not exotic. It is what a paste from Word or a browser produces.
     */
    #[DataProvider('unicodeBlankProvider')]
    public function test_a_whitespace_only_nepali_translation_is_stored_as_blank(string $blank, string $label): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        $term = $this->seedTerm('Company', 'A firm that makes medicines.');

        Livewire::test(DefinitionTable::class)
            ->call('editTerm', $term->id)
            ->set('explanationNe', $blank)
            ->set('nameNe', $blank)
            ->call('save')
            ->assertHasNoErrors();

        $term->refresh();

        $this->assertNull(
            $term->translations('explanation')['ne'] ?? null,
            $label.' was stored as a REAL Nepali translation — the public page would render a blank-looking body.',
        );
        $this->assertNull(
            $term->translations('name')['ne'] ?? null,
            $label.' was stored as a REAL Nepali term name.',
        );

        $this->assertFalse(
            $term->isTranslatedInto('ne'),
            'THE BADGE LIES: isTranslatedInto(ne) is true for a term whose Nepali is only '.$label.'.',
        );

        // The reader must see English, never a blank.
        $this->assertSame('Company', $term->localizedName('ne'));
        $this->assertSame('A firm that makes medicines.', $term->localizedExplanation('ne'));
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function unicodeBlankProvider(): array
    {
        return [
            'U+00A0 non-breaking space' => ["\u{00A0}", 'U+00A0'],
            'U+200B zero-width space' => ["\u{200B}", 'U+200B'],
            'U+3000 ideographic space' => ["\u{3000}", 'U+3000'],
            'ASCII spaces' => ['   ', 'ASCII whitespace'],
            'mixed invisibles' => ["\u{00A0} \u{200B}\u{3000}", 'a mix of invisible characters'],
            'empty string' => ['', 'an empty string'],
        ];
    }

    // -------------------------------------------------------------------------
    // 2. A real translation round-trips and the badge flips
    // -------------------------------------------------------------------------

    public function test_a_real_nepali_translation_round_trips_and_the_badge_flips(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        $term = $this->seedTerm('Company', 'A firm that makes medicines.');

        $this->assertFalse($term->isTranslatedInto('ne'), 'Precondition: the term seeds English-only.');

        Livewire::test(DefinitionTable::class)
            ->call('editTerm', $term->id)
            ->set('nameNe', 'कम्पनी')
            ->set('explanationNe', 'औषधि बनाउने संस्था।')
            ->call('save')
            ->assertHasNoErrors();

        $term->refresh();

        $this->assertSame('कम्पनी', $term->translations('name')['ne']);
        $this->assertSame('औषधि बनाउने संस्था।', $term->translations('explanation')['ne']);
        $this->assertSame('कम्पनी', $term->localizedName('ne'));

        // English is untouched — the JSON base merges, never replaces.
        $this->assertSame('Company', $term->translations('name')['en']);
        $this->assertSame('Company', $term->localizedName('en'));

        $this->assertTrue(
            $term->isTranslatedInto('ne'),
            'The badge must flip to translated once real Nepali exists for every English-populated field.',
        );
    }

    public function test_editing_an_untranslated_term_does_not_prefill_nepali_with_english(): void
    {
        // The trap: localizedName() falls back to English, so a form that read
        // through it would pre-fill the Nepali box with English and the first
        // save would store English AS the Nepali translation — the badge would
        // then read "translated" over English prose, permanently.
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        $term = $this->seedTerm('Company', 'A firm that makes medicines.');

        Livewire::test(DefinitionTable::class)
            ->call('editTerm', $term->id)
            ->assertSet('nameNe', '')
            ->assertSet('explanationNe', '')
            ->assertSet('nameEn', 'Company');
    }

    public function test_english_fallback_renders_when_nepali_is_absent(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        $term = $this->seedTerm('Dose', 'How much to take.');

        $this->assertSame('Dose', $term->localizedName('ne'));
        $this->assertSame('How much to take.', $term->localizedExplanation('ne'));
    }

    // -------------------------------------------------------------------------
    // 3. Add / edit
    // -------------------------------------------------------------------------

    public function test_an_admin_can_add_a_term(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        Livewire::test(DefinitionTable::class)
            ->call('addTerm')
            ->set('group', Definition::GROUP_OTHER_WORDS)
            ->set('nameEn', 'Formulary')
            ->set('nameNe', 'सूची')
            ->set('explanationEn', 'The list of medicines a body approves.')
            ->call('save')
            ->assertHasNoErrors();

        $term = Definition::query()->where('name_en', 'Formulary')->firstOrFail();

        $this->assertSame(Definition::GROUP_OTHER_WORDS, $term->group);
        $this->assertSame('सूची', $term->translations('name')['ne']);
        $this->assertTrue($term->is_active, 'A new term must be visible by default.');
    }

    public function test_adding_a_term_without_english_is_refused(): void
    {
        // `name_en`/`explanation_en` are NOT NULL at the DB level. Validation
        // turns what would be a RuntimeException from the trait's save-time
        // guard into a field error the admin can act on.
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        Livewire::test(DefinitionTable::class)
            ->call('addTerm')
            ->set('nameEn', '')
            ->set('explanationEn', '')
            ->set('nameNe', 'सूची')
            ->call('save')
            ->assertHasErrors(['nameEn', 'explanationEn']);

        $this->assertDatabaseCount('definitions', 0);
    }

    public function test_an_admin_can_edit_a_terms_english_body(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        $term = $this->seedTerm('Company', 'Old text.');

        Livewire::test(DefinitionTable::class)
            ->call('editTerm', $term->id)
            ->set('explanationEn', 'New text.')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('New text.', $term->refresh()->translations('explanation')['en']);
    }

    // -------------------------------------------------------------------------
    // 4. Deactivate replaces delete — and must reach the reader
    // -------------------------------------------------------------------------

    public function test_there_is_no_delete_affordance(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        $term = $this->seedTerm('Company', 'A firm that makes medicines.');

        $html = Livewire::test(DefinitionTable::class)->html();

        $this->assertStringNotContainsString('wire:click="delete', $html);
        $this->assertStringNotContainsString('deleteTerm', $html);

        // The method must not merely be hidden from the view — it must not exist.
        $this->assertFalse(
            method_exists(DefinitionTable::class, 'delete'),
            'DefinitionTable must have NO delete() method — a deleted term orphans the public glossary links.',
        );
        $this->assertFalse(method_exists(DefinitionTable::class, 'deleteTerm'));

        $this->assertDatabaseHas('definitions', ['id' => $term->id]);
    }

    public function test_deactivating_a_term_hides_it_from_the_public_glossary(): void
    {
        // The whole point of deactivate. If Definition::grouped() ignored
        // is_active, this button would write a column no reader consults — the
        // setting would look applied and change nothing.
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        $term = $this->seedTerm('Company', 'A firm that makes medicines.');

        $this->assertTrue(
            Definition::grouped()[Definition::GROUP_OTHER_WORDS]->contains('id', $term->id),
            'Precondition: an active term is on the public glossary.',
        );

        Livewire::test(DefinitionTable::class)->call('toggleActive', $term->id);

        $this->assertFalse($term->refresh()->is_active);

        $this->assertFalse(
            Definition::grouped()[Definition::GROUP_OTHER_WORDS]->contains('id', $term->id),
            'A deactivated term is still on the public glossary — deactivate is a no-op.',
        );

        // …and the row survives, so it is recoverable. That is the difference
        // between deactivate and delete.
        $this->assertDatabaseHas('definitions', ['id' => $term->id]);
    }

    public function test_a_deactivated_term_can_be_reactivated(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        $term = $this->seedTerm('Company', 'A firm that makes medicines.');

        Livewire::test(DefinitionTable::class)
            ->call('toggleActive', $term->id)
            ->call('toggleActive', $term->id);

        $this->assertTrue($term->refresh()->is_active);
        $this->assertTrue(Definition::grouped()[Definition::GROUP_OTHER_WORDS]->contains('id', $term->id));
    }

    public function test_the_admin_table_still_shows_a_deactivated_term(): void
    {
        // An admin must be able to see and re-activate what they hid. Only the
        // public read filters on is_active.
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        $term = $this->seedTerm('Company', 'A firm that makes medicines.');
        $term->forceFill(['is_active' => false])->save();

        Livewire::test(DefinitionTable::class)
            ->assertSeeHtml('data-med-definition-row="'.$term->id.'"')
            ->assertSeeHtml('data-med-definition-hidden="'.$term->id.'"');
    }

    // -------------------------------------------------------------------------
    // 5. Reorder — order is meaning in the `ladder` group
    // -------------------------------------------------------------------------

    public function test_an_admin_can_reorder_terms_within_a_group(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        $first = $this->seedTerm('System', 'Level 1.', Definition::GROUP_LADDER, 0);
        $second = $this->seedTerm('Subsystem', 'Level 2.', Definition::GROUP_LADDER, 1);

        Livewire::test(DefinitionTable::class)->call('moveUp', $second->id);

        $this->assertSame(
            ['Subsystem', 'System'],
            Definition::query()->byGroup(Definition::GROUP_LADDER)->ordered()->pluck('name_en')->all(),
        );

        Livewire::test(DefinitionTable::class)->call('moveDown', $second->id);

        $this->assertSame(
            ['System', 'Subsystem'],
            Definition::query()->byGroup(Definition::GROUP_LADDER)->ordered()->pluck('name_en')->all(),
        );

        $this->assertSame($first->id, Definition::query()->byGroup(Definition::GROUP_LADDER)->ordered()->first()->id);
    }

    public function test_reordering_the_top_term_upwards_is_a_no_op(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        $first = $this->seedTerm('System', 'Level 1.', Definition::GROUP_LADDER, 0);
        $this->seedTerm('Subsystem', 'Level 2.', Definition::GROUP_LADDER, 1);

        Livewire::test(DefinitionTable::class)->call('moveUp', $first->id);

        $this->assertSame(
            ['System', 'Subsystem'],
            Definition::query()->byGroup(Definition::GROUP_LADDER)->ordered()->pluck('name_en')->all(),
        );
    }

    public function test_reordering_never_moves_a_term_out_of_its_group(): void
    {
        // The ladder teaches System → … → Brand. A term that jumped its group
        // would teach the hierarchy wrong.
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        $ladder = $this->seedTerm('System', 'Level 1.', Definition::GROUP_LADDER, 0);
        $other = $this->seedTerm('Company', 'A firm.', Definition::GROUP_OTHER_WORDS, 0);

        Livewire::test(DefinitionTable::class)->call('moveDown', $ladder->id);

        $this->assertSame(Definition::GROUP_LADDER, $ladder->refresh()->group);
        $this->assertSame(Definition::GROUP_OTHER_WORDS, $other->refresh()->group);
    }

    // -------------------------------------------------------------------------
    // 6. The component guards itself
    // -------------------------------------------------------------------------

    /**
     * abort() does NOT throw inside Livewire::test() — its RequestBroker renders
     * the HttpException into a response instead of rethrowing, so an
     * authorization test written through the Livewire harness passes even with
     * the guard entirely absent. Driving the BARE component is the only shape
     * that observes the abort.
     */
    public function test_the_component_refuses_an_admin_without_the_manage_permission(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.settings']);

        $this->assertMountAborts403('ESCALATION: DefinitionTable mounted for a settings-only admin.');
    }

    public function test_the_component_refuses_an_admin_with_no_permissions(): void
    {
        $this->actingAsAdminWithPermissions([]);

        $this->assertMountAborts403('ESCALATION: DefinitionTable mounted for an admin with no permissions.');
    }

    public function test_the_component_refuses_an_unauthenticated_caller(): void
    {
        $this->assertGuest('admin');

        $this->assertMountAborts403('ESCALATION: DefinitionTable mounted for an unauthenticated caller.');
    }

    /** POSITIVE CONTROL — without it the denials above could pass for the wrong reason. */
    public function test_the_component_mounts_for_a_manage_admin(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        (new DefinitionTable)->mount();

        $this->assertTrue(true, 'DefinitionTable mounted for a medicines.manage admin.');
    }

    public function test_a_write_is_refused_for_an_admin_without_the_permission(): void
    {
        // mount() runs once per component lifetime; every subsequent action is
        // its own request. A permission revoked mid-session must bite on the
        // next click, not at the next full page load.
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        $term = $this->seedTerm('Company', 'A firm that makes medicines.');

        $component = Livewire::test(DefinitionTable::class);

        $this->actingAsAdminWithPermissions(['medicines.settings']);

        $component->call('toggleActive', $term->id);

        $this->assertTrue(
            $term->refresh()->is_active,
            'ESCALATION: a settings-only admin deactivated a glossary term.',
        );
    }

    // -------------------------------------------------------------------------
    // 7. The route host serves the tab
    // -------------------------------------------------------------------------

    /**
     * Livewire::test() never runs route middleware and renders no layout, so only
     * an HTTP test can prove the `{tab?}` regex admits `definitions`. Without the
     * regex extension this 404s.
     */
    public function test_the_route_host_serves_the_definitions_tab(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        $this->get('/admin/medicines/definitions')
            ->assertOk()
            ->assertSee('data-med-panel="admin.medicines.definition-table"', false)
            ->assertSee('data-med-tab="definitions"', false);
    }

    public function test_the_module_root_lands_on_definitions(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        $this->get('/admin/medicines')
            ->assertOk()
            ->assertSee('data-med-panel="admin.medicines.definition-table"', false);
    }

    // -------------------------------------------------------------------------

    private function seedTerm(
        string $name,
        string $explanation,
        string $group = Definition::GROUP_OTHER_WORDS,
        int $sortOrder = 0,
    ): Definition {
        // Write through the suffix surface, which HasTranslatableJson routes into
        // the JSON base. Writing the bare `name` would encode the string as a
        // JSON scalar and the NOT NULL generated column would reject the row.
        return Definition::query()->create([
            'group' => $group,
            'name_en' => $name,
            'explanation_en' => $explanation,
            'sort_order' => $sortOrder,
        ]);
    }

    private function assertMountAborts403(string $message): void
    {
        try {
            (new DefinitionTable)->mount();

            // fail() throws an AssertionFailedError, not an HttpException, so a
            // component that fails to abort cannot be swallowed by the catch.
            $this->fail($message);
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode(), $message);
        }
    }

    /**
     * @param  list<string>  $permissions
     */
    private function actingAsAdminWithPermissions(array $permissions): AdminUser
    {
        $admin = AdminUser::factory()->create();

        foreach ($permissions as $permissionName) {
            $permission = Permission::query()->firstOrCreate(
                ['name' => $permissionName],
                [
                    'display_name' => ucfirst(str_replace(['.', '_'], ' ', $permissionName)),
                    'group' => 'medicines',
                ],
            );

            $admin->permissions()->syncWithoutDetaching([$permission->id]);
        }

        session()->start();
        $this->actingAs($admin, 'admin');

        return $admin;
    }
}
