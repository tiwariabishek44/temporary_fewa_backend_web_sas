<?php

namespace Tests\Feature\IdCards;

use App\Livewire\Superadmin\Tenants\TenantIdCard;
use App\Models\IdCardIssue;
use App\Models\IdCardTemplate;
use App\Models\Member;
use App\Models\MembershipRequest;
use App\Models\MembershipType;
use App\Models\RegistrationField;
use App\Models\SuperadminUser;
use App\Models\Tenant;
use App\Models\User;
use App\Services\IdCards\IssueService;
use App\Services\IdCards\Renderer;
use App\Services\IdCards\Rendering\IdCardRendererDriver;
use Illuminate\Contracts\Filesystem\Factory as FilesystemFactory;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * End-to-end proof for the superadmin field-slot PICKER
 * (App\Livewire\Superadmin\Tenants\TenantIdCard::$rowFieldChoices): a
 * superadmin configuring a tenant's institutional-portrait-v2 card THROUGH
 * THE PICKER — never touching the raw JSON textarea — results in a REAL
 * member's rendered card actually showing both permanent and temporary
 * address. This is the concrete, motivating gap this task exists to close:
 * "temp address is collected from applicants but doesn't show up on the ID
 * card." The proof runs config -> persisted options_json -> the REAL
 * IssueService::createDraft()/applyFieldSlotMap() -> the REAL Renderer -> SVG
 * output (never a Livewire fragment for the render step — see CLAUDE.md's
 * Livewire full-page testing note).
 *
 * Also covers:
 *   - the picker offering this tenant's own RegistrationField custom fields
 *     (including permanent_address/temporary_address) as pickable options,
 *     even when deactivated on the intake form (see the second test);
 *   - the 3-fixed (name/issue date/end date) + up-to-6-configurable = 9 max
 *     rule, enforced server-side even against a hand-tampered fieldsJson;
 *   - a SEPARATE (NCDA-shaped) template's options_json and rendered output
 *     are byte-for-byte unaffected by this tenant's picker save.
 *
 * Every DB read/write below runs inside an explicit $tenant->run() (matching
 * how TenantIdCard/IssueService themselves operate): stancl/tenancy's
 * DatabaseTenancyBootstrapper repoints the 'mysql' connection while a run()
 * cycle is active, and once ANY run() cycle has happened in a test (even one
 * triggered internally by the Livewire component), the ambient default
 * connection outside run() can no longer be trusted to be the tenant test DB.
 */
class TenantFieldPickerAddressRenderTest extends TestCase
{
    use CreatesTenant;
    use RefreshDatabase;

    /** @var object{svgs: array<int,string>} */
    private object $spy;

    protected function setUp(): void
    {
        parent::setUp();

        URL::defaults(['centraldomain' => config('tenancy.central_domains')[0] ?? 'localhost']);
        Event::fake([TenantCreated::class, TenantDeleted::class]);

        $admin = SuperadminUser::create([
            'name' => 'Sup',
            'email' => 'sup+fieldpicker+'.uniqid().'@fewaoms.test',
            'password' => bcrypt('x'),
            'is_active' => true,
        ]);
        $this->actingAs($admin, 'superadmin');

        $this->spy = new class implements IdCardRendererDriver
        {
            /** @var array<int,string> */
            public array $svgs = [];

            public function render(string $svg, array $options = []): string
            {
                $this->svgs[] = $svg;

                return "\x89PNG\r\n\x1a\n";
            }
        };

        config([
            'settings.defaults.org.name_en' => 'Rolpali Sewa Samaj',
            'settings.defaults.org.name_ne' => 'रोल्पाली सेवा समाज',
        ]);
    }

    protected function tearDown(): void
    {
        $tenant = $this->createTestTenant('fieldpicker-teardown');
        $this->wipeSharedTables($tenant);

        parent::tearDown();
    }

    /** The tenant test DB is a SHARED physical database across this whole run — wipe before/after each test. */
    private function wipeSharedTables(Tenant $tenant): void
    {
        $tenant->run(function (): void {
            IdCardIssue::query()->delete();
            IdCardTemplate::query()->delete();
            RegistrationField::query()->delete();
        });
    }

    private function renderer(): Renderer
    {
        return new Renderer($this->spy, app(FilesystemFactory::class));
    }

    /**
     * A real member with a real registration answer for BOTH address kinds,
     * stored exactly where AddressService::dualWriteLegacy() writes them (the
     * denormalized custom_field_values JSON on the member's latest request) —
     * i.e. exactly what IssueService::resolveCustomField() reads. Returns the
     * member's id only — every subsequent read/render must happen inside its
     * OWN $tenant->run() call (see class docblock).
     */
    private function makeMemberWithAddresses(Tenant $tenant, string $name, string $permanent, string $temporary): int
    {
        return $tenant->run(function () use ($name, $permanent, $temporary): int {
            $type = MembershipType::factory()->create();

            $user = User::factory()->create([
                'name' => $name,
                'is_member' => true,
                'is_active' => true,
            ]);

            $member = Member::factory()
                ->for($user)
                ->for($type, 'membershipType')
                ->create([
                    'is_active' => true,
                    'is_public' => true,
                    'suspended_at' => null,
                ]);

            MembershipRequest::factory()->create([
                'user_id' => $user->id,
                'membership_type_id' => $type->id,
                'submitted_at' => now(),
                'custom_field_values' => [
                    'permanent_address' => $permanent,
                    'temporary_address' => $temporary,
                ],
            ]);

            return $member->id;
        });
    }

    /**
     * Issue + render a member's card in ONE tenant-scoped call, returning the
     * front SVG. $name is passed explicitly (rather than re-derived from the
     * member) since it is already known to the caller and avoids yet another
     * cross-connection relation load.
     */
    private function issueAndRenderFront(Tenant $tenant, IdCardTemplate $template, int $memberId, string $name): string
    {
        return $tenant->run(function () use ($template, $memberId, $name): string {
            $issue = app(IssueService::class)->createDraft(
                template: $template,
                payload: ['name' => $name],
                actor: null,
                recipientType: 'member',
                recipientId: $memberId,
            );

            // render() pushes [front, back] (when has_back) onto the spy for
            // EACH call — take the front from THIS call, i.e. the
            // second-to-last entry, not the very last (that's the back).
            $this->renderer()->render($template, $issue, $issue->payload_json);
            $frontIndex = count($this->spy->svgs) - ($template->has_back ? 2 : 1);

            return $this->spy->svgs[$frontIndex];
        });
    }

    // ── Main proof: picker -> persisted -> rendered card shows both addresses ──

    public function test_picker_configured_addresses_render_on_a_real_members_card(): void
    {
        Storage::fake('private');

        $tenant = $this->createTestTenant('fieldpicker-rolpali');
        $this->wipeSharedTables($tenant);

        $memberId = $this->makeMemberWithAddresses(
            $tenant,
            'Naul Bahadur Gharti Magar',
            'रोल्पा, लुम्बिनी प्रदेश',
            'काठमाडौं, बागमती प्रदेश'
        );

        // The tenant's OWN registration fields — mirrors the real post-PR#289
        // shape: permanent_address/temporary_address exist as custom fields.
        $tenant->run(function (): void {
            RegistrationField::create([
                'code' => 'permanent_address', 'field_type' => 'text',
                'label_en' => 'Permanent Address', 'label_ne' => 'स्थायी ठेगाना',
                'is_active' => true, 'order_index' => 1,
            ]);
            RegistrationField::create([
                'code' => 'temporary_address', 'field_type' => 'text',
                'label_en' => 'Temporary Address', 'label_ne' => 'अस्थायी ठेगाना',
                'is_active' => true, 'order_index' => 2,
            ]);
        });

        $component = Livewire::test(TenantIdCard::class, ['tenant' => $tenant])
            ->call('loadIdCardTab')
            ->assertSet('hasTemplate', false);

        // The picker's catalog must OFFER this tenant's own custom fields —
        // proving "shows the tenant's available fields to choose from" — before
        // we ever touch a dropdown.
        $catalog = $component->get('rowFieldCatalog');
        $this->assertArrayHasKey('custom:permanent_address', $catalog);
        $this->assertArrayHasKey('custom:temporary_address', $catalog);

        // Switch to the slot-map preset, then use the PICKER (not the raw JSON
        // textarea) to select both address fields into two row slots. The
        // picker prefills all 6 slots from the sensible cross-tenant default
        // (defaultFieldSlotMap()) so a brand-new tenant starts from a usable
        // map — this operator explicitly clears the other 4 slots to leave
        // ONLY the two address rows configured, exactly as a real superadmin
        // using the dropdowns (not the raw JSON) would.
        $component->set('presetKey', 'institutional-portrait-v2')
            ->set('rowFieldChoices.1', 'custom:permanent_address')
            ->set('rowFieldChoices.2', 'custom:temporary_address')
            ->set('rowFieldChoices.3', '')
            ->set('rowFieldChoices.4', '')
            ->set('rowFieldChoices.5', '')
            ->set('rowFieldChoices.6', '')
            ->set('name', 'Rolpali Institutional Card')
            ->call('assignDesign')
            ->assertHasNoErrors();

        // Persisted exactly through the existing options_json['fields'] shape.
        $fields = $tenant->run(fn () => IdCardTemplate::query()->where('is_default', true)->value('options_json'));
        $fields = is_string($fields) ? json_decode($fields, true) : $fields;
        $tokens = array_column($fields['fields'] ?? [], 'token');
        $this->assertContains('permanent_address', $tokens);
        $this->assertContains('temporary_address', $tokens);

        // Now drive the REAL production rendering pipeline for this member.
        $template = $tenant->run(fn () => IdCardTemplate::query()->where('is_default', true)->first());
        $front = $this->issueAndRenderFront($tenant, $template, $memberId, 'Naul Bahadur Gharti Magar');

        // THE proof: both real address values are on the rendered card, each
        // with its OWN label (not a hardcoded generic one) — genuinely dynamic.
        $this->assertStringContainsString('रोल्पा, लुम्बिनी प्रदेश', $front, 'permanent address value must render');
        $this->assertStringContainsString('काठमाडौं, बागमती प्रदेश', $front, 'temporary address value must render');
        $this->assertStringContainsString('स्थायी ठेगाना', $front, "permanent address's OWN label must render");
        $this->assertStringContainsString('अस्थायी ठेगाना', $front, "temporary address's OWN label must render");
        $this->assertStringContainsString('Naul Bahadur Gharti Magar', $front, 'the fixed name field always renders');
    }

    /**
     * The picker must still surface permanent_address/temporary_address even
     * when they are DEACTIVATED on the intake form (is_active=false) — the
     * real-world state once a tenant migrates address capture to the newer
     * structured Address model. AddressService::dualWriteLegacy() keeps this
     * legacy custom-field slot populated regardless of is_active, and
     * IssueService::resolveCustomField() never checks is_active either.
     */
    public function test_picker_still_offers_and_renders_a_deactivated_address_field(): void
    {
        Storage::fake('private');

        $tenant = $this->createTestTenant('fieldpicker-deactivated');
        $this->wipeSharedTables($tenant);

        $memberId = $this->makeMemberWithAddresses($tenant, 'Sita Kumari Thapa', '', 'चितवन, बागमती प्रदेश');

        $tenant->run(function (): void {
            RegistrationField::create([
                'code' => 'temporary_address', 'field_type' => 'text',
                'label_en' => 'Temporary Address', 'label_ne' => 'अस्थायी ठेगाना',
                'is_active' => false, 'order_index' => 1,
            ]);
        });

        $component = Livewire::test(TenantIdCard::class, ['tenant' => $tenant])
            ->call('loadIdCardTab');

        $catalog = $component->get('rowFieldCatalog');
        $this->assertArrayHasKey('custom:temporary_address', $catalog, 'a deactivated field must still be offered by the picker');
        $this->assertStringContainsString('not on intake form', $catalog['custom:temporary_address']['label_en']);

        $component->set('presetKey', 'institutional-portrait-v2')
            ->set('rowFieldChoices.1', 'custom:temporary_address')
            ->set('rowFieldChoices.2', '')
            ->set('rowFieldChoices.3', '')
            ->set('rowFieldChoices.4', '')
            ->set('rowFieldChoices.5', '')
            ->set('rowFieldChoices.6', '')
            ->set('name', 'Card')
            ->call('assignDesign')
            ->assertHasNoErrors();

        $template = $tenant->run(fn () => IdCardTemplate::query()->where('is_default', true)->first());
        $front = $this->issueAndRenderFront($tenant, $template, $memberId, 'Sita Kumari Thapa');

        $this->assertStringContainsString('चितवन, बागमती प्रदेश', $front, "a deactivated field's stored answer must still render on the card");
    }

    // ── Enforcement: 3 fixed + up to 6 configurable = 9 max ─────────────────

    public function test_assign_design_rejects_more_than_six_configurable_fields_even_when_hand_tampered(): void
    {
        $tenant = $this->createTestTenant('fieldpicker-cap');
        $this->wipeSharedTables($tenant);

        $sevenLabelledFields = [];
        for ($i = 1; $i <= 7; $i++) {
            $sevenLabelledFields[] = ['token' => "extra_{$i}", 'source' => "text:value{$i}", 'label_ne' => "लेबल {$i}"];
        }

        Livewire::test(TenantIdCard::class, ['tenant' => $tenant])
            ->call('loadIdCardTab')
            ->set('presetKey', 'institutional-portrait-v2')
            ->set('name', 'Overloaded Card')
            // Bypasses the picker entirely (as a hand-edited advanced JSON
            // textarea submission would) to prove server-side enforcement, not
            // merely "the picker UI only has 6 dropdowns".
            ->set('fieldsJson', json_encode($sevenLabelledFields, JSON_UNESCAPED_UNICODE))
            ->call('assignDesign')
            ->assertHasErrors('fieldsJson');

        // Nothing must have been persisted — the tenant still has no template.
        $exists = $tenant->run(fn () => IdCardTemplate::query()->exists());
        $this->assertFalse($exists, 'a rejected save must not mint a new template version');
    }

    public function test_picker_has_no_control_to_remove_the_three_fixed_fields(): void
    {
        Storage::fake('private');

        $tenant = $this->createTestTenant('fieldpicker-fixed');
        $this->wipeSharedTables($tenant);

        $memberId = $this->makeMemberWithAddresses($tenant, 'Always Shown Member', '', '');

        $component = Livewire::test(TenantIdCard::class, ['tenant' => $tenant])
            ->call('loadIdCardTab')
            ->set('presetKey', 'institutional-portrait-v2');

        // rowFieldChoices structurally has exactly 6 slots — name/issue date/
        // end date are simply never keys in it, so there is nothing to
        // deselect. This is a structural assertion on the component's own
        // contract, not just documentation.
        $choices = $component->get('rowFieldChoices');
        $this->assertCount(6, $choices);
        // PHP normalizes numeric string array keys ('1', '2', …) to ints — this
        // is still the exact same 6 slots, keyed 1..6, that wire:model="rowFieldChoices.N" binds to.
        $this->assertSame([1, 2, 3, 4, 5, 6], array_keys($choices));

        // Leave every row slot empty and save — a card with a completely empty
        // field-slot map must still show the three fixed fields, proving they
        // never depend on this map at all.
        $component
            ->set('rowFieldChoices.1', '')
            ->set('rowFieldChoices.2', '')
            ->set('rowFieldChoices.3', '')
            ->set('rowFieldChoices.4', '')
            ->set('rowFieldChoices.5', '')
            ->set('rowFieldChoices.6', '')
            ->set('name', 'Bare Card')
            ->call('assignDesign')
            ->assertHasNoErrors();

        $template = $tenant->run(fn () => IdCardTemplate::query()->where('is_default', true)->first());
        $front = $this->issueAndRenderFront($tenant, $template, $memberId, 'Always Shown Member');

        $this->assertStringContainsString('Always Shown Member', $front, 'the fixed name field renders regardless of the field-slot map');
        $this->assertStringContainsString('जारी मिति', $front, 'the fixed issue-date row renders regardless of the field-slot map');
        $this->assertStringContainsString('समाप्त मिति', $front, 'the fixed end-date row renders regardless of the field-slot map');
    }

    // ── Cross-tenant safety: an NCDA-shaped template is unaffected ──────────

    public function test_a_separate_templates_options_json_and_render_are_unaffected_by_this_tenants_picker_save(): void
    {
        Storage::fake('private');

        $tenant = $this->createTestTenant('fieldpicker-ncda-check');
        $this->wipeSharedTables($tenant);

        // An NCDA-shaped template: its OWN distinct field map, created BEFORE
        // and independently of anything the picker does below. Not flagged
        // is_default so assignDesignForTenant()'s setDefault() (which demotes
        // whatever IS currently default) cannot touch it either.
        $ncdaFields = [
            ['token' => 'position', 'source' => 'custom:position', 'label_ne' => 'पद'],
            ['token' => 'citizenship_no', 'source' => 'custom:citizenship_number', 'label_ne' => 'ना.प्र.नं'],
        ];

        [$ncdaTemplateId, $ncdaMemberId, $ncdaOptionsBefore] = $tenant->run(function () use ($ncdaFields): array {
            $ncdaTemplate = IdCardTemplate::factory()->create([
                'preset_key' => 'institutional-portrait-v2',
                'layout_key' => 'institutional-portrait-v2',
                'has_back' => true,
                'is_default' => false,
                'options_json' => ['fields' => $ncdaFields],
            ]);

            $ncdaUser = User::factory()->create(['name' => 'NCDA Member']);
            $ncdaMember = Member::factory()->for($ncdaUser)->create(['is_active' => true, 'is_public' => true]);

            MembershipRequest::factory()->create([
                'user_id' => $ncdaUser->id,
                'submitted_at' => now(),
                'custom_field_values' => ['position' => 'सचिव', 'citizenship_number' => '11-22-33445'],
            ]);

            return [$ncdaTemplate->id, $ncdaMember->id, $ncdaTemplate->options_json];
        });

        // Configure THIS tenant's DEFAULT card through the picker (mints a new
        // default row, demoting only whatever was already the default — never
        // the NCDA-shaped row above, which was never flagged default).
        $tenant->run(fn () => RegistrationField::create([
            'code' => 'permanent_address', 'field_type' => 'text',
            'label_en' => 'Permanent Address', 'label_ne' => 'स्थायी ठेगाना',
            'is_active' => true, 'order_index' => 1,
        ]));

        Livewire::test(TenantIdCard::class, ['tenant' => $tenant])
            ->call('loadIdCardTab')
            ->set('presetKey', 'institutional-portrait-v2')
            ->set('rowFieldChoices.1', 'custom:permanent_address')
            ->set('rowFieldChoices.2', '')
            ->set('rowFieldChoices.3', '')
            ->set('rowFieldChoices.4', '')
            ->set('rowFieldChoices.5', '')
            ->set('rowFieldChoices.6', '')
            ->set('name', 'This Tenant Card')
            ->call('assignDesign')
            ->assertHasNoErrors();

        // The NCDA-shaped row's options_json is byte-for-byte unchanged, and it
        // never became the default.
        [$ncdaOptionsAfter, $ncdaIsDefault] = $tenant->run(function () use ($ncdaTemplateId): array {
            $fresh = IdCardTemplate::query()->findOrFail($ncdaTemplateId);

            return [$fresh->options_json, (bool) $fresh->is_default];
        });
        $this->assertSame($ncdaOptionsBefore, $ncdaOptionsAfter, "another template's options_json must never change from this tenant's picker save");
        $this->assertFalse($ncdaIsDefault, 'the NCDA-shaped row was never default and must not become so');

        // Rendering directly off the NCDA-shaped row (not the new default)
        // shows ITS OWN fields/values — never the newly-configured address.
        $ncdaTemplate = $tenant->run(fn () => IdCardTemplate::query()->findOrFail($ncdaTemplateId));
        $ncdaFront = $this->issueAndRenderFront($tenant, $ncdaTemplate, $ncdaMemberId, 'NCDA Member');

        $this->assertStringContainsString('सचिव', $ncdaFront, "the NCDA-shaped row's own position value must render");
        $this->assertStringContainsString('11-22-33445', $ncdaFront, "the NCDA-shaped row's own citizenship value must render");
        $this->assertStringNotContainsString('स्थायी ठेगाना', $ncdaFront, "this tenant's newly-picked permanent-address label must NOT leak onto the NCDA-shaped card");
    }
}
