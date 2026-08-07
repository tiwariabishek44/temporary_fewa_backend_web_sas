<?php

namespace Tests\Feature\Admin\Settings;

use App\Livewire\Admin\Settings\SettingsPage;
use App\Models\AdminUser;
use App\Models\AppSetting;
use App\Models\Permission;
use App\Support\Settings\Settings;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * SettingsPage module-tab gate — the `/admin/settings/business-directory` LEAK.
 *
 * The route (`/admin/settings/{tab?}`, routes/tenant-web.php) carries ONLY
 * `admin.permission:settings.manage` — no `module:` middleware. The Blade tab
 * STRIP hid module tabs for tenants without the module, but the RENDER ARMS in
 * settings-page.blade.php were never module-guarded, so an admin could still
 * reach a disabled module's settings UI by typing the URL. That is exactly what
 * NCDA hits the moment the legacy `business_directory` module is uninstalled:
 * hidden tab, live page. `chat` had the identical hole.
 *
 * THREE entry paths must all be closed, which is why the guard is enforced in
 * the component (once) rather than per Blade branch:
 *
 *   1. mount()   — full-page hit on `/admin/settings/business-directory` → 404,
 *                  the same answer `module:` middleware gives everywhere else.
 *   2. render()  — `#[Url]` hydrates $activeTab STRAIGHT from the query string,
 *                  and a Livewire update payload carries the previous value.
 *                  NEITHER goes through mount() or setTab(), so render() must
 *                  re-normalise. This is the actual leak; do not skip it.
 *   3. setTab()  — the wire:click action refuses a disabled module's tab.
 *
 * No tenant is bound: with no tenant, Settings::isModuleEnabled() falls back to
 * the manifest (`business_directory.default_install = false` → DISABLED;
 * `chats.default_install = true` → ENABLED), and the `app_settings.modules.*`
 * mirror is the top authority for both. That gives clean on/off control over
 * each module without the DatabaseTenancyBootstrapper reconnect.
 */
class SettingsPageModuleTabGateTest extends TestCase
{
    use RefreshDatabase;

    /** Module tab (business_directory) — OFF by default in the manifest. */
    private const MODULE_TAB = 'business-directory';

    /** Second module tab (chats) — proves TAB_MODULES is a map, not a special case. */
    private const CHAT_TAB = 'chat';

    protected function setUp(): void
    {
        parent::setUp();
        Settings::flushCache();
    }

    private function setModuleInstalled(string $moduleKey, bool $installed): void
    {
        // `app_settings.modules.{key}` is the fast mirror and the FIRST authority
        // in Settings::moduleInstalledState().
        AppSetting::updateValue("modules.{$moduleKey}", ['value_bool' => $installed]);
        Settings::flushCache();
    }

    /** @param list<string> $permissions */
    private function actingAsAdminWithPermissions(array $permissions): AdminUser
    {
        $admin = AdminUser::factory()->create();

        foreach ($permissions as $permissionName) {
            $permission = Permission::query()->firstOrCreate(
                ['name' => $permissionName],
                [
                    'display_name' => ucfirst(str_replace(['.', '_'], ' ', $permissionName)),
                    'group' => explode('.', $permissionName, 2)[0] ?? 'settings',
                ],
            );

            $admin->permissions()->syncWithoutDetaching([$permission->id]);
        }

        session()->start();
        $this->actingAs($admin, 'admin');

        return $admin;
    }

    /** The settings admin, with the child arms' own permissions so a 403 can't masquerade as a pass. */
    private function actingAsSettingsAdmin(): AdminUser
    {
        return $this->actingAsAdminWithPermissions([
            'settings.manage',
            'business_directory.settings.manage',
        ]);
    }

    // ---------------------------------------------------------------- mount()
    //
    // mount() is exercised by calling it DIRECTLY, not via Livewire::test(...,
    // ['tab' => ...]). The `#[Url(as: 'tab')]` property shares the name `tab`
    // with mount()'s positional `$tab`, so Livewire::test binds that key to the
    // URL property (the render() path) and mount() receives null — it never hits
    // the abort. The real route (`/admin/settings/{tab?}`) passes the {tab} route
    // segment to mount() as its argument, which is precisely what a direct
    // mount('business-directory') call reproduces. (The render()-path leak — the
    // `#[Url]` hydration — is covered separately below via withQueryParams.)

    public function test_mount_404s_for_a_module_tab_whose_module_is_disabled(): void
    {
        $this->actingAsSettingsAdmin();
        // Explicit OFF via the fast mirror (first authority in moduleInstalledState),
        // so this is order-independent — never reliant on the absence of a row.
        $this->setModuleInstalled('business_directory', false);

        $this->assertFalse(
            Settings::isModuleEnabled('business_directory'),
            'guard: business_directory must be OFF for this to test the gate',
        );

        $this->expectException(NotFoundHttpException::class);

        (new SettingsPage)->mount(self::MODULE_TAB);
    }

    public function test_mount_serves_the_module_tab_when_the_module_is_enabled(): void
    {
        $this->actingAsSettingsAdmin();
        $this->setModuleInstalled('business_directory', true);

        $this->assertTrue(
            Settings::isModuleEnabled('business_directory'),
            'guard: business_directory must be ON for this to prove the tab still works',
        );

        $component = new SettingsPage;
        $component->mount(self::MODULE_TAB);

        $this->assertSame(self::MODULE_TAB, $component->activeTab);
    }

    public function test_mount_404s_for_the_chat_tab_when_the_chats_module_is_disabled(): void
    {
        $this->actingAsSettingsAdmin();

        // chats is default_install=true, so it must be explicitly turned OFF.
        $this->setModuleInstalled('chats', false);
        $this->assertFalse(Settings::isModuleEnabled('chats'), 'guard: chats must be OFF');

        $this->expectException(NotFoundHttpException::class);

        (new SettingsPage)->mount(self::CHAT_TAB);
    }

    public function test_mount_serves_the_chat_tab_when_the_chats_module_is_enabled(): void
    {
        $this->actingAsSettingsAdmin();

        $this->assertTrue(Settings::isModuleEnabled('chats'), 'guard: chats is default-installed, so it is ON');

        $component = new SettingsPage;
        $component->mount(self::CHAT_TAB);

        $this->assertSame(self::CHAT_TAB, $component->activeTab);
    }

    // --------------------------------------------------------------- render()

    /**
     * THE LEAK. `#[Url(as: 'tab')]` hydrates $activeTab directly from the query
     * string — it never passes through mount(). Only the render()-time
     * normalisation stops the disabled module's Blade arm from firing.
     */
    public function test_disabled_module_tab_injected_via_the_url_query_string_is_normalised_to_general(): void
    {
        $this->actingAsSettingsAdmin();
        $this->setModuleInstalled('business_directory', false);
        $this->assertFalse(Settings::isModuleEnabled('business_directory'), 'guard: module must be OFF');

        Livewire::withQueryParams(['tab' => self::MODULE_TAB])
            ->test(SettingsPage::class)
            ->assertSet('activeTab', 'general');
    }

    /**
     * The other render()-only path: a Livewire update payload carries the
     * previous property value straight into the component, bypassing both
     * mount() and setTab().
     */
    public function test_disabled_module_tab_injected_via_an_update_payload_is_normalised_to_general(): void
    {
        $this->actingAsSettingsAdmin();
        $this->setModuleInstalled('business_directory', false);
        $this->assertFalse(Settings::isModuleEnabled('business_directory'), 'guard: module must be OFF');

        Livewire::test(SettingsPage::class)
            ->set('activeTab', self::MODULE_TAB)
            ->assertSet('activeTab', 'general');
    }

    /**
     * The same query-string value must SURVIVE when the module is on — the
     * normalisation must gate on the module, not blanket-reset every deep link.
     */
    public function test_url_query_string_tab_survives_when_the_module_is_enabled(): void
    {
        $this->actingAsSettingsAdmin();
        $this->setModuleInstalled('business_directory', true);

        Livewire::withQueryParams(['tab' => self::MODULE_TAB])
            ->test(SettingsPage::class)
            ->assertSet('activeTab', self::MODULE_TAB);
    }

    // --------------------------------------------------------------- setTab()

    public function test_set_tab_refuses_a_disabled_modules_tab(): void
    {
        $this->actingAsSettingsAdmin();
        $this->setModuleInstalled('business_directory', false);
        $this->assertFalse(Settings::isModuleEnabled('business_directory'), 'guard: module must be OFF');

        Livewire::test(SettingsPage::class)
            ->assertSet('activeTab', 'general')
            ->call('setTab', self::MODULE_TAB)
            ->assertSet('activeTab', 'general');
    }

    public function test_set_tab_accepts_the_module_tab_once_the_module_is_enabled(): void
    {
        $this->actingAsSettingsAdmin();
        $this->setModuleInstalled('business_directory', true);

        Livewire::test(SettingsPage::class)
            ->call('setTab', self::MODULE_TAB)
            ->assertSet('activeTab', self::MODULE_TAB);
    }

    // ------------------------------------------------------- non-module tabs

    /**
     * Non-module tabs must be completely unaffected by the gate — including
     * `renewal-anchor`, which the Blade tab strip and render arms both had but
     * ALLOWED_TABS was missing, so setTab('renewal-anchor') silently no-op'd and
     * the tab was unclickable. Listing it is part of this change.
     */
    public function test_non_module_tabs_are_unaffected(): void
    {
        $this->actingAsSettingsAdmin();

        Livewire::test(SettingsPage::class, ['tab' => 'general'])
            ->assertSet('activeTab', 'general');

        Livewire::test(SettingsPage::class, ['tab' => 'renewal-anchor'])
            ->assertSet('activeTab', 'renewal-anchor');
    }

    public function test_renewal_anchor_tab_is_clickable(): void
    {
        $this->actingAsSettingsAdmin();

        Livewire::test(SettingsPage::class)
            ->call('setTab', 'renewal-anchor')
            ->assertSet('activeTab', 'renewal-anchor');
    }

    /**
     * An UNKNOWN tab keeps the historical behaviour — quietly fall back to the
     * default tab, NOT a 404. The route regex still allows a couple of tab names
     * this component never had (e.g. `documents`), and those must not start
     * 404ing.
     */
    public function test_unknown_tab_falls_back_to_general_without_404ing(): void
    {
        $this->actingAsSettingsAdmin();

        Livewire::test(SettingsPage::class, ['tab' => 'documents'])
            ->assertSet('activeTab', 'general');
    }
}
