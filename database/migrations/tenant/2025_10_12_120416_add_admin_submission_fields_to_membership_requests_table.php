<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('membership_requests', function (Blueprint $table): void {
            if (! Schema::hasColumn('membership_requests', 'submitted_via')) {
                $table->enum('submitted_via', ['self_service', 'admin_manual', 'admin_import'])
                    ->default('self_service')
                    ->after('status');
            }

            if (! Schema::hasColumn('membership_requests', 'created_by_admin_id')) {
                $table->foreignId('created_by_admin_id')
                    ->nullable()
                    ->after('submitted_via')
                    ->constrained('admin_users')
                    ->nullOnDelete();
            }

            if (! Schema::hasColumn('membership_requests', 'auto_verified_at')) {
                $table->timestamp('auto_verified_at')->nullable()->after('reviewed_at');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('membership_requests', function (Blueprint $table): void {
            if (Schema::hasColumn('membership_requests', 'created_by_admin_id')) {
                $table->dropConstrainedForeignId('created_by_admin_id');
            }

            if (Schema::hasColumn('membership_requests', 'submitted_via')) {
                $table->dropColumn('submitted_via');
            }

            if (Schema::hasColumn('membership_requests', 'auto_verified_at')) {
                $table->dropColumn('auto_verified_at');
            }
        });
    }
};
