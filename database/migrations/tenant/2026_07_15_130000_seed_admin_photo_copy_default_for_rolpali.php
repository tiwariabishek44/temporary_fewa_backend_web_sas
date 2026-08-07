<?php

use App\Models\AppSetting;
use App\Support\Membership\AdminPhotoCopySetting;
use App\Support\Settings\Settings;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * Ship the admin-manual-add applicant-photo copy ON for Rolpali out of the box.
 *
 * The GLOBAL default is OFF (AdminOnboardService::onboard() reads
 * AdminPhotoCopySetting::isEnabled(), which wraps Settings::getBool(
 * AdminPhotoCopySetting::SETTING_KEY, false)) — every other tenant keeps
 * today's behaviour (no copy on admin-create) until a superadmin opts them
 * in. This DATA migration turns it ON for exactly ONE tenant — Rolpali — by
 * writing the AppSetting into that tenant's own app_settings table,
 * mirroring 2026_07_14_170000_seed_home_guest_cta_default_for_rolpali exactly
 * (same isRolpali() identity gate, same seed-once semantics).
 *
 * Data migration only (one AppSetting row) — no schema change, so it does NOT
 * require regenerating database/schema/tenant-schema.sql.
 *
 * Runs only inside real tenant context: tenants:migrate wraps each tenant in
 * tenancy()->initialized. The guard also makes this a no-op during the test
 * suite's central tenant-connection migrate:fresh (tenancy not initialized
 * there), so it never pollutes the shared test fixture — the seeding logic is
 * exercised directly against AdminPhotoCopySetting in tests instead.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! tenancy()->initialized) {
            return;
        }

        if (! Schema::hasTable('app_settings')) {
            return;
        }

        AdminPhotoCopySetting::seedForTenant(tenant());
    }

    public function down(): void
    {
        if (! tenancy()->initialized || ! Schema::hasTable('app_settings')) {
            return;
        }

        // Reverse only what this migration seeded: the Rolpali row, and only
        // while it still holds the exact seeded value (true). Any other
        // tenant, or an admin who has since toggled it OFF, is left untouched.
        if (! AdminPhotoCopySetting::isRolpali(tenant())) {
            return;
        }

        AppSetting::query()
            ->where('key', AdminPhotoCopySetting::SETTING_KEY)
            ->where('value_bool', true)
            ->delete();

        Settings::flushCache();
    }
};
