<?php

use App\Support\Membership\AdminPhotoBackfill;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Backfill members.profile_photo_file_id for Rolpali's EXISTING admin-created
 * members whose applicant photo was captured at admin-manual-add time but
 * never copied onto the member profile — AdminOnboardService::onboard() did
 * not run the copy-photo step before this fix shipped (see ProfilePhotoCopier
 * + AdminPhotoCopySetting, and the sibling seed migration
 * 2026_07_15_130000_seed_admin_photo_copy_default_for_rolpali).
 *
 * Confirmed via a read-only production DB check (2026-07-15): Rolpali has a
 * `file` RegistrationField (code `applicant_photo`, options.maps_to=
 * profile_photo, applies to membership types [1,2,3,4]) and exactly 3
 * admin-manual members (ids 4, 5, 9) with a captured photo answer and a null
 * profile_photo_file_id, each referencing a distinct, unclaimed, null-owner
 * (admin-uploaded) files row.
 *
 * Scoped to Rolpali only — see AdminPhotoBackfill::backfillForTenant(), which
 * gates on the same isRolpali() identity as every other Rolpali-only fix.
 * Fails closed on any ambiguity (see that class's docblock) and never
 * overwrites a non-null profile_photo_file_id.
 *
 * Data migration only (existing column) — no schema change, so it does NOT
 * require regenerating database/schema/tenant-schema.sql.
 *
 * Runs only inside real tenant context: tenants:migrate wraps each tenant in
 * tenancy()->initialized. The guard also makes this a no-op during the test
 * suite's central tenant-connection migrate:fresh, so it never pollutes the
 * shared test fixture — the backfill logic is exercised directly against
 * AdminPhotoBackfill in tests instead.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! tenancy()->initialized) {
            return;
        }

        if (! Schema::hasTable('members') || ! Schema::hasTable('membership_requests') || ! Schema::hasTable('files')) {
            return;
        }

        $changed = AdminPhotoBackfill::backfillForTenant(tenant());

        if ($changed > 0) {
            Log::info('AdminPhotoBackfill: copied applicant photo onto profile_photo_file_id for existing admin-created members', [
                'tenant' => tenant()?->getTenantKey(),
                'members_changed' => $changed,
            ]);
        }
    }

    public function down(): void
    {
        // Intentionally irreversible: once stamped, a member's
        // profile_photo_file_id is indistinguishable from one set through any
        // other route (a member's own /you upload, a later admin edit under
        // the new copy-on-create setting, …) — reversing it here would risk
        // wiping a legitimately-set photo. Same posture as
        // 2026_07_14_100000_backfill_owner_user_id_on_profile_photo_files::down().
    }
};
