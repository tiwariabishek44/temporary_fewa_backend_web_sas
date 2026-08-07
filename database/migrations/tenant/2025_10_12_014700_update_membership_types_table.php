<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('membership_types', function (Blueprint $table): void {
            if (Schema::hasColumn('membership_types', 'code')) {
                $table->renameColumn('code', 'code_numeric');
            }

            if (! Schema::hasColumn('membership_types', 'default_renewal_charge')) {
                $table->decimal('default_renewal_charge', 12, 2)->default(0)->after('name_ne');
            }

            if (! Schema::hasColumn('membership_types', 'order_index')) {
                $table->unsignedInteger('order_index')->default(100)->after('default_renewal_charge');
            }

            if (! Schema::hasColumn('membership_types', 'description_en')) {
                $table->text('description_en')->nullable()->after('order_index');
            }

            if (! Schema::hasColumn('membership_types', 'description_ne')) {
                $table->text('description_ne')->nullable()->after('description_en');
            }
        });
    }

    public function down(): void
    {
        Schema::table('membership_types', function (Blueprint $table): void {
            if (Schema::hasColumn('membership_types', 'description_ne')) {
                $table->dropColumn('description_ne');
            }

            if (Schema::hasColumn('membership_types', 'description_en')) {
                $table->dropColumn('description_en');
            }

            if (Schema::hasColumn('membership_types', 'order_index')) {
                $table->dropColumn('order_index');
            }

            if (Schema::hasColumn('membership_types', 'default_renewal_charge')) {
                $table->dropColumn('default_renewal_charge');
            }

            if (Schema::hasColumn('membership_types', 'code_numeric')) {
                $table->renameColumn('code_numeric', 'code');
            }
        });
    }
};
