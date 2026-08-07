<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('impersonation_logs', function (Blueprint $table) {
            $table->string('token', 80)->nullable()->unique()->after('user_agent');
            $table->timestamp('expires_at')->nullable()->after('token');
            $table->timestamp('consumed_at')->nullable()->after('expires_at');
            $table->unsignedBigInteger('target_admin_user_id')->nullable()->after('consumed_at');
            $table->string('return_url', 500)->nullable()->after('target_admin_user_id');

            // Original migration only set `created_at`; Eloquent timestamps need
            // both. Add `updated_at` and softDeletes for the model.
            $table->timestamp('updated_at')->nullable()->after('created_at');
            $table->softDeletes();
        });

        // started_at is NOT NULL in the original migration; allow null so we can
        // create the row when the token is issued and stamp started_at on consume.
        Schema::table('impersonation_logs', function (Blueprint $table) {
            $table->timestamp('started_at')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('impersonation_logs', function (Blueprint $table) {
            $table->dropSoftDeletes();
            $table->dropColumn(['token', 'expires_at', 'consumed_at', 'target_admin_user_id', 'return_url', 'updated_at']);
        });

        Schema::table('impersonation_logs', function (Blueprint $table) {
            $table->timestamp('started_at')->nullable(false)->change();
        });
    }
};
