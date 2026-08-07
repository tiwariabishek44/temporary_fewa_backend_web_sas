<?php

use App\Models\AppSetting;
use App\Support\Home\GuestCtaDefault;
use App\Support\Settings\Settings;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * Ship the public-home guest CTA box ON for Rolpali out of the box.
 *
 * The GLOBAL default is OFF (the view reads Settings::get(SETTING_KEY, false)
 * and the admin toggle defaults false). This DATA migration turns it ON for
 * exactly ONE tenant — Rolpali — by writing the AppSetting into that tenant's
 * own app_settings table. Every other tenant is a no-op (GuestCtaDefault gates
 * on tenant identity BEFORE it writes), so the flag can never be enabled
 * fleet-wide from here.
 *
 * Data migration only (one AppSetting row) — no schema change, so it does NOT
 * require regenerating database/schema/tenant-schema.sql.
 *
 * Runs only inside real tenant context: tenants:migrate wraps each tenant in
 * tenancy()->initialized. The guard also makes this a no-op during the test
 * suite's central tenant-connection migrate:fresh (tenancy not initialized
 * there), so it never pollutes the shared test fixture — the seeding logic is
 * exercised directly against GuestCtaDefault in tests instead.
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

        GuestCtaDefault::seedForTenant(tenant());
    }

    public function down(): void
    {
        if (! tenancy()->initialized || ! Schema::hasTable('app_settings')) {
            return;
        }

        // Reverse only what this migration seeded: the Rolpali row, and only
        // while it still holds the exact seeded value (true). Any other tenant,
        // or an admin who has since toggled it OFF, is left untouched.
        if (! GuestCtaDefault::isRolpali(tenant())) {
            return;
        }

        AppSetting::query()
            ->where('key', GuestCtaDefault::SETTING_KEY)
            ->where('value_bool', true)
            ->delete();

        Settings::flushCache();
    }
};
