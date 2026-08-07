<?php

namespace Tests\Feature\Admin\Chat;

use App\Models\AppSetting;
use App\Models\TenantModule;
use App\Support\Settings\Settings;
use Illuminate\Database\Migrations\Migration;
use Tests\Concerns\InitializesNcdaTenant;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * The data migration that repairs EXISTING tenants.
 *
 * Removing the bad line from AppSettingsSeeder only helps tenants provisioned
 * from now on — the classic install-only seeder trap. Every tenant already
 * carrying `app_settings.modules.chats = false` (the local `ncda` pharma tenant
 * among them) keeps chat dark forever until this migration reconciles the stale
 * mirror against the canonical `tenant_module` pivot.
 *
 * A tenant must be BOUND for any of this: the migration reads the central
 * `tenant_module` pivot keyed by tenant id, and no-ops without one.
 */
class ChatModuleMirrorBackfillTest extends TestCase
{
    use InitializesNcdaTenant;
    use RefreshDatabase;

    private function migration(): Migration
    {
        return require database_path('migrations/tenant/2026_07_14_100000_reconcile_chats_module_mirror.php');
    }

    private function chatsMirror(): ?bool
    {
        $row = AppSetting::query()->where('key', 'modules.chats')->first();

        return $row === null ? null : (bool) $row->value_bool;
    }

    private function chatsPivotExists(): bool
    {
        return TenantModule::query()
            ->where('tenant_id', tenant()->getTenantKey())
            ->where('module_key', 'chats')
            ->exists();
    }

    /**
     * The exact production state on `ncda`: a mirror row seeded false, and no
     * `tenant_module` row — because nobody ever made an install decision; the
     * seeder just wrote it. The migration must drop the artifact so the manifest
     * default (default_install: true) takes over and chat comes back.
     */
    public function test_it_clears_the_seeded_artifact_and_re_enables_chat(): void
    {
        $this->initializeNcdaTenant();

        AppSetting::updateValue('modules.chats', ['value_bool' => false]);
        Settings::flushCache();

        $this->assertFalse(Settings::isModuleEnabled('chats'), 'precondition: chat is dark');

        $this->migration()->up();
        Settings::flushCache();

        $this->assertNull($this->chatsMirror(), 'the stale mirror row must be gone');
        $this->assertTrue(Settings::isModuleEnabled('chats'), 'chat must resolve from the manifest again');
    }

    /**
     * THE GUARD RAIL. This must not be a blind "turn chat on for everyone". A
     * tenant that GENUINELY uninstalled chat has a `tenant_module` row written by
     * ModuleStateService::setInstalled — which stamps `install_metadata = null`
     * on uninstall, NEVER `source:app_settings`. That absence of the laundering
     * stamp is what marks it a real decision, so it must survive untouched. (This
     * is the distinction finding 3 turns on: a "pivot present" row is only
     * authoritative when it is NOT a backfilled artifact.)
     */
    public function test_it_respects_a_deliberate_uninstall(): void
    {
        $this->initializeNcdaTenant();

        TenantModule::updateOrCreate(
            ['tenant_id' => tenant()->getTenantKey(), 'module_key' => 'chats'],
            ['is_installed' => false, 'install_metadata' => null],
        );

        AppSetting::updateValue('modules.chats', ['value_bool' => false]);
        Settings::flushCache();

        $this->migration()->up();
        Settings::flushCache();

        $this->assertTrue($this->chatsPivotExists(), 'a genuine decision row must not be deleted');
        $this->assertFalse($this->chatsMirror(), 'a deliberate uninstall must stay uninstalled');
        $this->assertFalse(Settings::isModuleEnabled('chats'));
    }

    /**
     * THE FINDING-3 CASE. `BackfillTenantModuleFromAppSettings` (2026-05-08)
     * forged a pivot row from the seeder artifact, stamping
     * `install_metadata = {backfilled:true, source:'app_settings'}`. A naive
     * "pivot present ⇒ deliberate uninstall" reading would leave chat dark for
     * every tenant provisioned in the 2026-04-09→2026-05-08 window. The migration
     * must recognise the laundering stamp, DELETE the forged pivot row, and
     * restore chat from the manifest — self-correcting, no manual prod query.
     */
    public function test_it_restores_a_laundered_uninstall(): void
    {
        $this->initializeNcdaTenant();

        TenantModule::updateOrCreate(
            ['tenant_id' => tenant()->getTenantKey(), 'module_key' => 'chats'],
            ['is_installed' => false, 'install_metadata' => ['backfilled' => true, 'source' => 'app_settings']],
        );

        AppSetting::updateValue('modules.chats', ['value_bool' => false]);
        Settings::flushCache();

        $this->assertFalse(Settings::isModuleEnabled('chats'), 'precondition: laundered row keeps chat dark');

        $this->migration()->up();
        Settings::flushCache();

        $this->assertFalse($this->chatsPivotExists(), 'the laundered pivot row must be removed');
        $this->assertNull($this->chatsMirror(), 'the stale mirror row must be gone');
        $this->assertTrue(Settings::isModuleEnabled('chats'), 'chat must resolve from the manifest again');
    }

    /**
     * A deliberate INSTALL (setInstalled stamps `version_at_install`) is honoured
     * and mirrored faithfully — the pivot is the authority.
     */
    public function test_it_mirrors_a_deliberate_install(): void
    {
        $this->initializeNcdaTenant();

        TenantModule::updateOrCreate(
            ['tenant_id' => tenant()->getTenantKey(), 'module_key' => 'chats'],
            ['is_installed' => true, 'install_metadata' => ['version_at_install' => '1.0']],
        );

        AppSetting::updateValue('modules.chats', ['value_bool' => false]);
        Settings::flushCache();

        $this->migration()->up();
        Settings::flushCache();

        $this->assertTrue($this->chatsPivotExists());
        $this->assertTrue($this->chatsMirror());
        $this->assertTrue(Settings::isModuleEnabled('chats'));
    }

    /** Idempotent: a tenant with no mirror row is left exactly as it is. */
    public function test_it_is_a_no_op_when_there_is_no_mirror_row(): void
    {
        $this->initializeNcdaTenant();

        AppSetting::query()->where('key', 'modules.chats')->delete();
        Settings::flushCache();

        $this->migration()->up();

        $this->assertNull($this->chatsMirror());
        $this->assertTrue(Settings::isModuleEnabled('chats'));
    }

    /**
     * FINDING 7. down() must never re-manufacture the bug. On a tenant that up()
     * repaired (mirror gone, no pivot), a rollback must NOT re-insert
     * `modules.chats=false` — doing so would re-disable chat fleet-wide.
     */
    public function test_down_does_not_re_create_the_seeded_artifact(): void
    {
        $this->initializeNcdaTenant();

        AppSetting::updateValue('modules.chats', ['value_bool' => false]);
        Settings::flushCache();

        $this->migration()->up();
        Settings::flushCache();
        $this->assertNull($this->chatsMirror(), 'precondition: up() cleared the mirror');

        $this->migration()->down();
        Settings::flushCache();

        $this->assertNull($this->chatsMirror(), 'down() must not resurrect modules.chats=false');
        $this->assertTrue(Settings::isModuleEnabled('chats'), 'chat must stay enabled after a rollback');
    }
}
