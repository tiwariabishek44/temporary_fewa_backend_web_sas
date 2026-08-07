<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Account-deletion columns (Play Policy 2024 compliance).
 *
 * deletion_requested_at — when the user hit "Delete my account"; starts the
 *                         grace window. Null = no request pending.
 * deletion_reason       — free-text reason captured at request time, kept
 *                         for support/audit (not shown back to the user).
 * deleted_at            — Eloquent SoftDeletes marker; set by the
 *                         ExecuteAccountDeletion job after grace expires.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('deletion_requested_at')->nullable()->after('updated_at');
            $table->string('deletion_reason', 500)->nullable()->after('deletion_requested_at');
            $table->softDeletes();
            $table->index('deletion_requested_at', 'users_deletion_requested_idx');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex('users_deletion_requested_idx');
            $table->dropSoftDeletes();
            $table->dropColumn(['deletion_requested_at', 'deletion_reason']);
        });
    }
};
