<?php

namespace Tests\Feature\Admin\Chat;

use App\Models\AdminUser;
use App\Models\AppSetting;
use App\Models\Permission;
use App\Models\User;
use App\Support\Settings\Settings;
use Database\Seeders\AppSettingsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Laravel\Sanctum\Sanctum;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Regression cover for the chat outage: "chat page is Forbidden" + "chat is
 * enabled in superadmin but absent from the admin panel".
 *
 * BOTH symptoms had ONE cause: `AppSettingsSeeder` seeded
 * `app_settings.modules.chats = false`, while `config/modules.php` declares
 * `chats` a core module (`default_install: true`). The app_settings mirror is
 * the FIRST authority in `Settings::moduleInstalledState()` — it short-circuits
 * before the canonical `tenant_module` pivot and before the manifest default —
 * so that one seeded row hard-disabled chat, and no superadmin sector/module
 * toggle could override it (the superadmin UI writes `module_sector` /
 * `tenant_module`, never this mirror).
 *
 * These are HTTP route tests on purpose. `Livewire::test()` renders only the
 * component fragment and NEVER runs route middleware, so it cannot see either
 * gate (`module:chats`, `admin.permission:chats.manage`) and would stay green
 * through the whole outage.
 */
class ChatModuleAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // The admin + API routes live in tenant-web.php / tenant-api.php. Without
        // this the tenancy middleware rejects the default test host before any
        // module/permission gate is reached, and every route answers 404 — which
        // would mask the very 403 this suite exists to pin.
        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
        ]);

        $this->seed(RolesAndPermissionsSeeder::class);
        Settings::flushCache();
    }

    protected function tearDown(): void
    {
        Settings::flushCache();

        parent::tearDown();
    }

    private function setChatsMirror(?bool $installed): void
    {
        if ($installed === null) {
            AppSetting::query()->where('key', 'modules.chats')->delete();
        } else {
            AppSetting::updateValue('modules.chats', ['value_bool' => $installed]);
        }

        Settings::flushCache();
    }

    /** @param list<string> $permissions */
    private function admin(array $permissions): AdminUser
    {
        $admin = AdminUser::factory()->create(['is_active' => true]);

        $admin->permissions()->attach(
            collect($permissions)
                ->map(fn (string $name) => Permission::query()->where('name', $name)->value('id'))
                ->filter()
        );

        return $admin;
    }

    /**
     * THE BUG, pinned at its source. AppSettingsSeeder must never disable a
     * module the manifest declares core — that is what took chat down. Had this
     * assertion existed, the outage could not have shipped.
     */
    public function test_app_settings_seeder_does_not_disable_the_chats_module(): void
    {
        $this->setChatsMirror(null);

        $this->seed(AppSettingsSeeder::class);
        Settings::flushCache();

        $this->assertNull(
            AppSetting::query()->where('key', 'modules.chats')->value('value_bool'),
            'AppSettingsSeeder must not seed a modules.chats mirror row: the mirror '
            .'outranks the manifest, so seeding it false hard-disables a core module.'
        );

        $this->assertTrue(
            Settings::isModuleEnabled('chats'),
            'chats is default_install=true in config/modules.php and must be enabled after a fresh seed.'
        );
    }

    /** Symptom (b): the mirror hides the whole Chats group from the admin sidebar. */
    public function test_chats_sidebar_group_is_hidden_when_the_mirror_disables_the_module(): void
    {
        $this->setChatsMirror(false);

        $this->assertFalse(Settings::enabledModules()['chats']);
        $this->assertFalse($this->navHasChats($this->admin(['admin.dashboard.view', 'chats.manage'])));
    }

    /** Symptom (b), fixed: with the mirror gone, chat surfaces in the sidebar. */
    public function test_chats_sidebar_group_is_visible_once_the_module_resolves_from_the_manifest(): void
    {
        $this->setChatsMirror(null);

        $this->assertTrue(Settings::enabledModules()['chats']);
        $this->assertTrue($this->navHasChats($this->admin(['admin.dashboard.view', 'chats.manage'])));
    }

    /** The sidebar entry is permission-gated too — nav is not a bypass. */
    public function test_chats_sidebar_group_is_hidden_from_an_admin_without_the_permission(): void
    {
        $this->setChatsMirror(null);

        $this->assertFalse($this->navHasChats($this->admin(['admin.dashboard.view'])));
    }

    /** Symptom (a): the disabled module gate closes the admin route (404, web). */
    public function test_admin_chat_route_is_closed_while_the_mirror_disables_the_module(): void
    {
        $this->setChatsMirror(false);

        $this->actingAs($this->admin(['chats.manage']), 'admin')
            ->get('/admin/chats')
            ->assertNotFound();
    }

    /** Symptom (a), fixed: a permitted admin reaches the chat page. */
    public function test_admin_chat_route_opens_for_a_permitted_admin_once_the_module_resolves(): void
    {
        $this->setChatsMirror(null);

        $this->actingAs($this->admin(['chats.manage']), 'admin')
            ->get('/admin/chats')
            ->assertOk();
    }

    /**
     * NEGATIVE CONTROL. The whole point of this fix is that reopening the module
     * gate must NOT hand chat to anyone who was not entitled to it. An active
     * admin who lacks `chats.manage` is still refused with the module fully on.
     */
    public function test_admin_without_chats_manage_is_still_denied_with_the_module_enabled(): void
    {
        $this->setChatsMirror(null);
        $this->assertTrue(Settings::isModuleEnabled('chats'));

        $this->actingAs($this->admin(['admin.dashboard.view']), 'admin')
            ->get('/admin/chats')
            ->assertForbidden();
    }

    /** Negative control, continued: the moderation queue is gated identically. */
    public function test_admin_without_chats_manage_is_denied_the_moderation_queue(): void
    {
        $this->setChatsMirror(null);

        $this->actingAs($this->admin(['admin.dashboard.view']), 'admin')
            ->get('/admin/chats/reports')
            ->assertForbidden();
    }

    /** Negative control, continued: an unauthenticated visitor never reaches chat. */
    public function test_guest_cannot_reach_the_admin_chat_page(): void
    {
        $this->setChatsMirror(null);

        $this->get('/admin/chats')->assertRedirect();
    }

    /**
     * "No errors that are not user friendly": the module gate must not leak the
     * old developer string ("The chats module is not installed.") to the mobile
     * client. It keeps the 403 — the deny decision is unchanged — but answers in
     * the canonical envelope with a stable code the app can branch on.
     */
    public function test_disabled_chat_api_returns_a_friendly_translated_error_envelope(): void
    {
        $this->setChatsMirror(false);
        Sanctum::actingAs(User::factory()->create(['is_member' => true, 'is_active' => true]));

        $response = $this->getJson('/api/v1/chats');

        $response->assertForbidden()
            ->assertJsonPath('error.code', 'module_unavailable')
            ->assertJsonPath('error.message', __('errors.module_unavailable'))
            ->assertJsonPath('error.details.module', 'chats');

        $this->assertStringNotContainsString('not installed', $response->getContent());
    }

    /**
     * The API gate is a MODULE gate, not an auth gate: an unauthenticated caller
     * must still be rejected by Sanctum before it is ever reached.
     */
    public function test_unauthenticated_chat_api_caller_is_rejected(): void
    {
        $this->setChatsMirror(null);

        $this->getJson('/api/v1/chats')->assertUnauthorized();
    }

    /**
     * Does the admin SIDEBAR actually offer a link to chat?
     *
     * Rendered over HTTP against a real admin page rather than by calling
     * AdminNavBuilder::build() directly, for two reasons: build() early-returns
     * an empty nav unless `request()->routeIs('admin.*')`, and only a real render
     * exercises the whole chain the user sees (route → layout → sidebar). This is
     * the symptom the owner reported — "chat is not in the admin panel" — so it
     * is asserted exactly as experienced.
     */
    private function navHasChats(AdminUser $admin): bool
    {
        $html = $this->actingAs($admin, 'admin')
            ->get(route('admin.dashboard', absolute: false))
            ->assertOk()
            ->getContent();

        return str_contains($html, route('admin.chats.index', absolute: false));
    }
}
