<?php

namespace Tests\Feature\Superadmin;

use App\Livewire\Superadmin\Tenants\TenantIdCard;
use App\Models\IdCardIssue;
use App\Models\IdCardTemplate;
use App\Models\SuperadminUser;
use App\Models\Tenant;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * Superadmin per-tenant ID-card management (T4).
 *
 * Uses the shared lak_101 tenant DB via RefreshTwoDatabases + CreatesTenant so
 * `$tenant->run()` executes against the migrated id_card_* tables (mirrors
 * RegistrationFieldCalendarTest). id_card writes made via the tenant connection
 * live OUTSIDE the test transaction, so each test cleans the tables first and
 * tearDown wipes them to prevent leaking across the run.
 */
class TenantIdCardTest extends TestCase
{
    use CreatesTenant;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        URL::defaults(['centraldomain' => config('tenancy.central_domains')[0] ?? 'localhost']);
        Event::fake([TenantCreated::class, TenantDeleted::class]);

        $admin = SuperadminUser::create([
            'name' => 'Sup',
            'email' => 'sup+idcard+'.uniqid().'@fewaoms.test',
            'password' => bcrypt('x'),
            'is_active' => true,
        ]);
        $this->actingAs($admin, 'superadmin');
    }

    protected function tearDown(): void
    {
        $tenant = $this->createTestTenant('idcard-teardown');
        $this->wipeTemplates($tenant);

        parent::tearDown();
    }

    /** Wipe id_card tables in the shared tenant DB so tests start clean. */
    private function wipeTemplates(Tenant $tenant): void
    {
        $tenant->run(function (): void {
            IdCardIssue::query()->delete();
            IdCardTemplate::query()->delete();
        });
    }

    public function test_renders_tab_for_tenant_with_no_template(): void
    {
        $tenant = $this->createTestTenant('idcard-render');
        $this->wipeTemplates($tenant);

        Livewire::test(TenantIdCard::class, ['tenant' => $tenant])
            ->call('loadIdCardTab')
            ->assertOk()
            ->assertSet('loaded', true)
            ->assertSet('hasTemplate', false);
    }

    public function test_seed_default_creates_a_default_template(): void
    {
        $tenant = $this->createTestTenant('idcard-seed');
        $this->wipeTemplates($tenant);

        Livewire::test(TenantIdCard::class, ['tenant' => $tenant])
            ->call('loadIdCardTab')
            ->assertSet('hasTemplate', false)
            ->call('seedDefault')
            ->assertSet('hasTemplate', true);

        [$count, $defaultCount, $presetKey] = $tenant->run(fn (): array => [
            IdCardTemplate::query()->count(),
            IdCardTemplate::query()->where('is_default', true)->count(),
            (string) IdCardTemplate::query()->where('is_default', true)->value('preset_key'),
        ]);

        $this->assertSame(1, $count, 'seeding must create exactly one template');
        $this->assertSame(1, $defaultCount, 'exactly one default after seeding');
        $this->assertSame('vertical-standard', $presetKey);
    }

    public function test_reassign_mints_a_new_default_version_and_demotes_the_old(): void
    {
        $tenant = $this->createTestTenant('idcard-reassign');
        $this->wipeTemplates($tenant);

        // Seed the initial default (v1).
        Livewire::test(TenantIdCard::class, ['tenant' => $tenant])
            ->call('loadIdCardTab')
            ->call('seedDefault');

        $v1Id = $tenant->run(fn () => (int) IdCardTemplate::query()->where('is_default', true)->value('id'));

        // Reassign branding — must MINT A NEW ROW and flip the default (D2).
        Livewire::test(TenantIdCard::class, ['tenant' => $tenant])
            ->call('loadIdCardTab')
            ->set('name', 'Rebranded Card')
            ->set('primaryColor', '#0A0B0C')
            ->set('secondaryColor', '#0D0E0F')
            ->set('accentColor', '#101112')
            ->call('assignDesign')
            ->assertHasNoErrors()
            ->assertSet('currentName', 'Rebranded Card');

        [$total, $defaultCount, $newDefaultId, $v1StillDefault, $v1Untouched] = $tenant->run(fn (): array => [
            IdCardTemplate::query()->count(),
            IdCardTemplate::query()->where('is_default', true)->count(),
            (int) IdCardTemplate::query()->where('is_default', true)->value('id'),
            (bool) IdCardTemplate::query()->where('id', $v1Id)->value('is_default'),
            IdCardTemplate::query()->where('id', $v1Id)->exists(),
        ]);

        $this->assertSame(2, $total, 'reassigning must add a new immutable version, not mutate the old');
        $this->assertSame(1, $defaultCount, 'exactly one default after reassignment');
        $this->assertNotSame($v1Id, $newDefaultId, 'the new version must be a different row');
        $this->assertFalse($v1StillDefault, 'the old version must be demoted');
        $this->assertTrue($v1Untouched, 'the old row must still exist (immutable, not deleted)');

        $newPrimary = $tenant->run(fn () => IdCardTemplate::query()->where('id', $newDefaultId)->value('primary_color'));
        $this->assertSame('#0A0B0C', $newPrimary);
    }

    public function test_institutional_portrait_v2_is_a_selectable_preset(): void
    {
        $tenant = $this->createTestTenant('idcard-selectable');
        $this->wipeTemplates($tenant);

        Livewire::test(TenantIdCard::class, ['tenant' => $tenant])
            ->call('loadIdCardTab')
            ->assertSet('loaded', true)
            ->assertSeeHtml('institutional-portrait-v2');

        $this->assertArrayHasKey(
            'institutional-portrait-v2',
            app(\App\Services\IdCards\TemplateService::class)->getSelectablePresets(),
        );
    }

    public function test_assign_institutional_portrait_v2_persists_slot_map_colours_and_layout(): void
    {
        $tenant = $this->createTestTenant('idcard-v2-assign');
        $this->wipeTemplates($tenant);

        $fieldsJson = json_encode(TenantIdCard::defaultFieldSlotMap(), JSON_UNESCAPED_UNICODE);

        Livewire::test(TenantIdCard::class, ['tenant' => $tenant])
            ->call('loadIdCardTab')
            ->set('presetKey', 'institutional-portrait-v2')
            ->set('name', 'Rolpali Institutional Card')
            ->set('primaryColor', '#16265F')
            ->set('secondaryColor', '#F0C221')
            ->set('accentColor', '#C01A24')
            ->set('fieldsJson', $fieldsJson)
            ->call('assignDesign')
            ->assertHasNoErrors()
            ->assertSet('currentPresetKey', 'institutional-portrait-v2')
            ->assertSet('currentLayoutKey', 'institutional-portrait-v2');

        [$layoutKey, $primary, $secondary, $accent, $options] = $tenant->run(fn (): array => [
            (string) IdCardTemplate::query()->where('is_default', true)->value('layout_key'),
            (string) IdCardTemplate::query()->where('is_default', true)->value('primary_color'),
            (string) IdCardTemplate::query()->where('is_default', true)->value('secondary_color'),
            (string) IdCardTemplate::query()->where('is_default', true)->value('accent_color'),
            IdCardTemplate::query()->where('is_default', true)->value('options_json'),
        ]);

        $this->assertSame('institutional-portrait-v2', $layoutKey, 'layout_key must not be coerced (preset is registered)');
        $this->assertSame('#16265F', $primary);
        $this->assertSame('#F0C221', $secondary);
        $this->assertSame('#C01A24', $accent);

        $decoded = is_array($options) ? $options : json_decode((string) $options, true);
        $this->assertIsArray($decoded['fields'] ?? null, 'options_json.fields must persist');
        $this->assertSame('position', $decoded['fields'][0]['token']);
        $this->assertSame('custom:position', $decoded['fields'][0]['source']);
        // The three org-level literals survive the round-trip.
        $tokens = array_column($decoded['fields'], 'token');
        $this->assertContains('estd', $tokens);
        $this->assertContains('reg_no_primary', $tokens);
        $this->assertContains('citizenship_no', $tokens);
    }

    public function test_invalid_slot_map_json_is_rejected(): void
    {
        $tenant = $this->createTestTenant('idcard-v2-badjson');
        $this->wipeTemplates($tenant);

        Livewire::test(TenantIdCard::class, ['tenant' => $tenant])
            ->call('loadIdCardTab')
            ->set('presetKey', 'institutional-portrait-v2')
            ->set('name', 'Broken Map')
            ->set('fieldsJson', '{ not valid json')
            ->call('assignDesign')
            ->assertHasErrors('fieldsJson');

        $count = $tenant->run(fn () => IdCardTemplate::query()->count());
        $this->assertSame(0, $count, 'no template must be minted when the slot map is invalid');
    }

    /**
     * The president/approver name UI (options_json['president_name']) — the
     * missing WRITER for the token Renderer::substitute() already reads
     * (options_json FIRST, then Settings::get('org.president_name') as a
     * fallback the superadmin form deliberately never touches).
     */
    public function test_assign_persists_president_name_into_options_json(): void
    {
        $tenant = $this->createTestTenant('idcard-president-name');
        $this->wipeTemplates($tenant);

        Livewire::test(TenantIdCard::class, ['tenant' => $tenant])
            ->call('loadIdCardTab')
            ->set('presetKey', 'institutional-portrait-v2')
            ->set('name', 'Rolpali Institutional Card')
            ->set('presidentName', 'Ram Bahadur Thapa')
            ->call('assignDesign')
            ->assertHasNoErrors()
            ->assertSet('currentPresidentName', 'Ram Bahadur Thapa');

        $options = $tenant->run(fn () => IdCardTemplate::query()->where('is_default', true)->value('options_json'));
        $decoded = is_array($options) ? $options : json_decode((string) $options, true);

        $this->assertSame('Ram Bahadur Thapa', $decoded['president_name'] ?? null);
    }

    /**
     * Reassigning again with the name field cleared must EXPLICITLY drop
     * options_json['president_name'] from the new immutable version (not just
     * leave it stale/carried-forward) — mirrors the "blank map" behaviour of
     * the field-slot editor.
     */
    public function test_clearing_president_name_removes_it_from_the_new_version(): void
    {
        $tenant = $this->createTestTenant('idcard-president-name-clear');
        $this->wipeTemplates($tenant);

        Livewire::test(TenantIdCard::class, ['tenant' => $tenant])
            ->call('loadIdCardTab')
            ->set('presetKey', 'institutional-portrait-v2')
            ->set('name', 'Rolpali Institutional Card')
            ->set('presidentName', 'Ram Bahadur Thapa')
            ->call('assignDesign')
            ->assertHasNoErrors();

        Livewire::test(TenantIdCard::class, ['tenant' => $tenant])
            ->call('loadIdCardTab')
            ->assertSet('presidentName', 'Ram Bahadur Thapa')
            ->set('presidentName', '')
            ->call('assignDesign')
            ->assertHasNoErrors()
            ->assertSet('currentPresidentName', '');

        [$total, $options] = $tenant->run(fn (): array => [
            IdCardTemplate::query()->count(),
            IdCardTemplate::query()->where('is_default', true)->value('options_json'),
        ]);

        $decoded = is_array($options) ? $options : json_decode((string) $options, true);

        $this->assertSame(2, $total, 'clearing the name must still mint a new immutable version');
        $this->assertArrayNotHasKey('president_name', $decoded ?? [], 'blank name must be dropped, not persisted as an empty string');
    }

    public function test_president_name_over_max_length_is_rejected(): void
    {
        $tenant = $this->createTestTenant('idcard-president-name-toolong');
        $this->wipeTemplates($tenant);

        Livewire::test(TenantIdCard::class, ['tenant' => $tenant])
            ->call('loadIdCardTab')
            ->set('presetKey', 'institutional-portrait-v2')
            ->set('name', 'Whatever')
            ->set('presidentName', str_repeat('a', 151))
            ->call('assignDesign')
            ->assertHasErrors('presidentName');

        $count = $tenant->run(fn () => IdCardTemplate::query()->count());
        $this->assertSame(0, $count, 'no template must be minted when the president name fails validation');
    }
}
