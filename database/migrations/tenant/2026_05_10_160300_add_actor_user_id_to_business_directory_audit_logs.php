<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Members can now act on their own listings (submit, edit, resubmit). The
 * audit log gains a nullable `actor_user_id` column so member-initiated
 * actions are attributable separately from admin actions.
 *
 * Either `actor_admin_id` or `actor_user_id` is populated per row (never
 * both); auto-approve writes a row with neither set and `meta_json.auto = true`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('business_directory_audit_logs', function (Blueprint $table) {
            $table->foreignId('actor_user_id')->nullable()->after('actor_admin_id')
                ->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('business_directory_audit_logs', function (Blueprint $table) {
            $table->dropForeign(['actor_user_id']);
            $table->dropColumn('actor_user_id');
        });
    }
};
