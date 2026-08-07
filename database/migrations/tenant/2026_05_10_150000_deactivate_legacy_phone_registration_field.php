<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Deactivate the legacy seeded `phone` registration field for existing tenants.
 *
 * Phone is collected exactly once now: at the OTP step on the user-facing
 * profile completion flow, and as a hardcoded input on the admin Create Member
 * form. Keeping a duplicate dynamic `phone` field caused double-prompting.
 *
 * The manifest at config/registration_schema.php no longer seeds this field
 * on fresh installs; this migration cleans up tenants that ran the older
 * seeder. Custom phone fields with a different code are unaffected.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('registration_fields')
            ->where('code', 'phone')
            ->update(['is_active' => false]);
    }

    public function down(): void
    {
        DB::table('registration_fields')
            ->where('code', 'phone')
            ->update(['is_active' => true]);
    }
};
