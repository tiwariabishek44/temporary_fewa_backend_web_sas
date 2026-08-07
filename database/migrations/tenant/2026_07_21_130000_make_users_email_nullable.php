<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Admin member-create: make EMAIL OPTIONAL.
 *
 * `users.email` was created NOT NULL + UNIQUE (see
 * 0001_01_01_000000_create_users_table). Admin-created members may now have no
 * email, so the column is relaxed to NULLABLE while the UNIQUE index is KEPT.
 *
 * Why nullable (not just "allow blanks"): MySQL treats multiple '' as EQUAL in a
 * unique index but multiple NULL as DISTINCT. Storing '' for every email-less
 * member would collide on the second one; storing a real NULL never does. The
 * writer (AdminOnboardService via MemberCreate) normalizes blank → null so this
 * column receives NULL, not ''.
 *
 * Native `->change()` (Laravel 12, no doctrine/dbal — dbal is not installed) emits
 * `ALTER TABLE users MODIFY email VARCHAR(255) NULL`. MODIFY only alters the
 * column's type/nullability; the separate `users_email_unique` index is untouched,
 * so uniqueness of NON-NULL emails is still enforced after this migration.
 *
 * Email is NOT load-bearing for auth — phone login exists and phone stays
 * required + unique — so a null email never blocks login.
 *
 * RED-TIER: this is a tenant migration; on deploy it runs across EVERY tenant DB.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            // Keep the existing unique index; only relax NOT NULL → NULL.
            $table->string('email')->nullable()->change();
        });
    }

    public function down(): void
    {
        // Restoring NOT NULL: any members created with a NULL email while the
        // column was nullable must be backfilled FIRST. A shared '' would violate
        // the unique index (MySQL: multiple '' are equal), so each NULL row gets a
        // DISTINCT id-based placeholder — mirroring AnonymizeUserAction's freed-
        // email tombstone convention — keeping the unique NOT NULL restore safe.
        DB::table('users')
            ->whereNull('email')
            ->update(['email' => DB::raw("CONCAT('no-email+', id, '@placeholder.local')")]);

        Schema::table('users', function (Blueprint $table): void {
            $table->string('email')->nullable(false)->change();
        });
    }
};
