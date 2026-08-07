<?php

use App\Support\IdCards\RolpaliContactFieldRemoval;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * Stop printing the phone number ("सम्पर्क नं" / Contact No) on Rolpali Sewa
 * Samaj's institutional-portrait-v2 member ID card.
 *
 * institutional-portrait-v2 is ALSO the live default preset for at least one
 * OTHER tenant (NCDA) carrying the exact same contact_no/column:phone
 * slot-map entry (confirmed 2026-07-15 via a read-only production DB check),
 * so this must NOT touch the shared SVG layout or the shared
 * TenantIdCard::defaultFieldSlotMap() code default — either would silently
 * drop NCDA's phone field too. This is a DATA-ONLY fix scoped to Rolpali's
 * own id_card_templates rows via RolpaliContactFieldRemoval, which is
 * tenant-identity gated (id/slug === 'rolpali-sewa') so it's a no-op for
 * every other tenant this migration runs against.
 *
 * Data migration only (one JSON column rewritten per matching row) — no
 * schema change, so it does NOT require regenerating
 * database/schema/tenant-schema.sql.
 *
 * Runs only inside real tenant context: tenants:migrate wraps each tenant in
 * tenancy()->initialized. The guard also makes this a no-op during the test
 * suite's central tenant-connection migrate:fresh (tenancy not initialized
 * there), so it never pollutes the shared test fixture — the removal logic is
 * exercised directly against RolpaliContactFieldRemoval in tests instead (see
 * tests/Feature/IdCards/RolpaliContactFieldRemovalTest.php).
 *
 * RESOLVED (2026-07-15, fix/idcard-hide-blank-field-rows): the static
 * "सम्पर्क नं :" label baked into
 * resources/idcards/layouts/institutional-portrait-v2/front.svg used to keep
 * rendering with nothing after the colon on Rolpali's card. The row is now
 * wrapped `<g data-field="contact_no">…</g>`, and
 * Renderer::stripBlankFieldGroups() hides the whole group whenever contact_no
 * (the only token this data migration blanks) resolves empty — no further
 * data/schema change needed here.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! tenancy()->initialized) {
            return;
        }

        if (! Schema::hasTable('id_card_templates')) {
            return;
        }

        RolpaliContactFieldRemoval::removeForTenant(tenant());
    }

    public function down(): void
    {
        if (! tenancy()->initialized) {
            return;
        }

        if (! Schema::hasTable('id_card_templates')) {
            return;
        }

        RolpaliContactFieldRemoval::restoreForTenant(tenant());
    }
};
