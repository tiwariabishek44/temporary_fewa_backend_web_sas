<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('members', function (Blueprint $table): void {
            if (! Schema::hasColumn('members', 'current_pricing_plan_id')) {
                $table->foreignId('current_pricing_plan_id')
                    ->nullable()
                    ->after('membership_type_id')
                    ->constrained('pricing_plans')
                    ->nullOnDelete();
            }

            if (! Schema::hasColumn('members', 'suspended_at')) {
                $table->timestamp('suspended_at')->nullable()->after('is_active');
            }

            if (! Schema::hasColumn('members', 'suspension_reason')) {
                $table->string('suspension_reason', 255)->nullable()->after('suspended_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('members', function (Blueprint $table): void {
            if (Schema::hasColumn('members', 'current_pricing_plan_id')) {
                $table->dropConstrainedForeignId('current_pricing_plan_id');
            }

            if (Schema::hasColumn('members', 'suspended_at')) {
                $table->dropColumn('suspended_at');
            }

            if (Schema::hasColumn('members', 'suspension_reason')) {
                $table->dropColumn('suspension_reason');
            }
        });
    }
};
