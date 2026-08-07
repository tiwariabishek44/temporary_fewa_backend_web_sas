<?php

use App\Models\Tenant;
use App\Support\Settings\Settings;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Repair the stale `app_settings.modules.chats` mirror on EXISTING tenants.
 *
 * ROOT CAUSE. `AppSettingsSeeder` used to seed `modules.chats => false`, while
 * `config/modules.php` declares `chats` a CORE module (`default_install: true`).
 * `Settings::moduleInstalledState()` reads the app_settings mirror FIRST and
 * short-circuits on it — before the canonical `tenant_module` pivot and before
 * the config default. So that one seeded `false` permanently disabled chat:
 *
 *   - `AdminNavBuilder` hides the whole Chats sidebar group
 *     (`if ($modules['chats'] ?? false)`), so chat is INVISIBLE in the admin
 *     panel even though superadmin shows it attached to the sector; and
 *   - `CheckModuleEnabled` 403s every `/api/v1/chats/*` route (mobile) and 404s
 *     `/admin/chats`.
 *
 * No superadmin toggle could fix it: the superadmin UI writes `module_sector` /
 * `tenant_module`, never this mirror. The seeder only runs at PROVISION time, so
 * removing the bad line fixes new tenants only — existing tenants need this data
 * migration (the documented "install-only seeder trap": a gate seeded shut stays
 * shut forever).
 *
 * RECONCILIATION — three tenant states, distinguished by the canonical
 * `tenant_module` pivot (central DB), which `ModuleStateService::setInstalled`
 * is the ONLY writer of for a real decision:
 *
 *   1. NO pivot row → nobody ever decided; the mirror row can only be the
 *      AppSettingsSeeder artifact → drop the mirror so moduleInstalledState()
 *      falls through to the manifest default (true).
 *
 *   2. LAUNDERED pivot row → a THIRD actor forged a decision from the artifact.
 *      `2026_05_08_110500_backfill_tenant_module_from_appsettings` copied every
 *      tenant's `app_settings.modules.*` INTO `tenant_module`, stamping
 *      `install_metadata = {backfilled:true, source:'app_settings'}`. The bad
 *      seed line predates that backfill (seeder 2026-04-09, backfill 2026-05-08),
 *      so any tenant already carrying `modules.chats=0` got a pivot row
 *      `chats / is_installed=0` LAUNDERED from the artifact. "Pivot present" is
 *      therefore NOT proof of a decision. But `setInstalled` writes
 *      `{version_at_install:…}` on install and `null` on uninstall — NEVER
 *      `source:'app_settings'` — so a row still bearing that stamp has never been
 *      touched by a real decision and IS the artifact. Treat it as case 1: delete
 *      the laundered pivot row (normalizing to "never decided") AND drop the
 *      mirror. Deleting the mirror ALONE is not enough — with the mirror gone,
 *      moduleInstalledState() would read this is_installed=0 pivot next and keep
 *      chat dark. This is the self-correcting half of the fix (finding 3).
 *
 *   3. GENUINE pivot row (metadata absent or `version_at_install`) → a real
 *      install/uninstall decision. Honour it: set the mirror to its value so a
 *      deliberate "chat off" STAYS off. This is what keeps the migration from
 *      being a blind "turn chat on for everyone".
 *
 * Scope: touches ONLY the `chats` module rows (mirror key `modules.chats`, pivot
 * module_key `chats`). Data migration only (no schema change) → no
 * tenant-schema.sql regen needed. Idempotent: re-running is a no-op once the
 * state is already reconciled.
 */
return new class extends Migration
{
    private const MODULE = 'chats';

    private const KEY = 'modules.chats';

    public function up(): void
    {
        // FAIL-SAFE. Outside tenant context the canonical `tenant_module` state
        // cannot be read, and without it a seeder artifact is indistinguishable
        // from a deliberate "chat off". Acting on that guess could silently
        // re-enable chat for a tenant that switched it off on purpose, so do
        // nothing. `tenants:migrate` always binds the tenant — the only path
        // where this migration is meant to act.
        if (! tenant() instanceof Tenant || ! Schema::hasTable('app_settings')) {
            return;
        }

        $pivot = $this->readChatsPivot();

        // Case 2: a pivot row laundered from the seeder artifact is NOT a real
        // decision. Delete it so the tenant returns to the "never decided" shape
        // (case 1) and resolution can fall through to the manifest default.
        if ($pivot !== null && $pivot['laundered']) {
            DB::connection('central')->table('tenant_module')
                ->where('tenant_id', tenant()->getTenantKey())
                ->where('module_key', self::MODULE)
                ->delete();
            $pivot = null;
        }

        // Effective canonical decision: a genuine pivot row wins; absence (no row,
        // or a just-removed laundered row) means "resolve to the manifest default".
        $decision = $pivot === null ? null : $pivot['installed'];

        if ($decision === null) {
            // Cases 1 & 2: drop the mirror artifact. moduleInstalledState() then
            // resolves chats via config default_install: true.
            DB::table('app_settings')->where('key', self::KEY)->delete();
        } else {
            // Case 3: honour the real decision and keep the fast mirror consistent
            // with the canonical pivot (the mirror is read first, so it must not
            // disagree). updateOrInsert covers a tenant whose mirror was somehow
            // already absent.
            DB::table('app_settings')->updateOrInsert(
                ['key' => self::KEY],
                ['value_bool' => $decision, 'updated_at' => now()],
            );
        }

        Settings::flushCache();
    }

    public function down(): void
    {
        // Intentionally a no-op. up() is a ONE-WAY data repair that ERASES the
        // stale `modules.chats=false` mirror and its laundered pivot twin — the
        // exact rows that caused the outage. Re-creating them on rollback would
        // re-disable chat fleet-wide, so this migration is deliberately
        // irreversible (mirroring BackfillTenantModuleFromAppSettings's own no-op
        // down()). The prior implementation re-inserted `modules.chats=false`
        // here, which would have re-manufactured the very bug this task kills.
    }

    /**
     * Classify the tenant's central `chats` pivot row.
     *
     * @return array{installed: bool, laundered: bool}|null null when no row
     *                                                      exists. `laundered` is true when the row's install_metadata still bears
     *                                                      the BackfillTenantModuleFromAppSettings stamp (`source:app_settings` /
     *                                                      `backfilled:true`), meaning it was forged from the seeder artifact and
     *                                                      never overwritten by a real ModuleStateService::setInstalled decision.
     */
    private function readChatsPivot(): ?array
    {
        $row = DB::connection('central')->table('tenant_module')
            ->where('tenant_id', tenant()->getTenantKey())
            ->where('module_key', self::MODULE)
            ->first(['is_installed', 'install_metadata']);

        if ($row === null) {
            return null;
        }

        $meta = $this->decodeMetadata($row->install_metadata);
        $laundered = ($meta['source'] ?? null) === 'app_settings'
            || ($meta['backfilled'] ?? false) === true;

        return ['installed' => (bool) $row->is_installed, 'laundered' => $laundered];
    }

    /**
     * `install_metadata` is a JSON column; a raw query returns a JSON string
     * (or null). Decode in PHP rather than via DB-specific JSON path operators —
     * the shared central DB is MariaDB locally and MySQL in prod.
     *
     * @return array<string, mixed>
     */
    private function decodeMetadata(mixed $raw): array
    {
        if (is_array($raw)) {
            return $raw;
        }

        if (! is_string($raw) || $raw === '') {
            return [];
        }

        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : [];
    }
};
