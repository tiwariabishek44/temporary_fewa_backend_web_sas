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
        Schema::table('members', function (Blueprint $table): void {
            if (! Schema::hasColumn('members', 'account_source')) {
                $table->enum('account_source', ['self_service', 'admin_manual', 'admin_import'])
                    ->default('self_service')
                    ->after('member_code');
            }

            if (! Schema::hasColumn('members', 'created_by_admin_id')) {
                $table->foreignId('created_by_admin_id')
                    ->nullable()
                    ->after('account_source')
                    ->constrained('admin_users')
                    ->nullOnDelete();
            }

            if (! Schema::hasColumn('members', 'is_active')) {
                $table->boolean('is_active')->default(true)->after('created_by_admin_id');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('members', function (Blueprint $table): void {
            if (Schema::hasColumn('members', 'created_by_admin_id')) {
                $table->dropConstrainedForeignId('created_by_admin_id');
            }

            if (Schema::hasColumn('members', 'account_source')) {
                $table->dropColumn('account_source');
            }
        });
    }
};
