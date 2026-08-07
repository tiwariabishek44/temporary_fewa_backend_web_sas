<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            if (! Schema::hasColumn('users', 'pan_number_en')) {
                $table->string('pan_number_en', 32)->nullable()->after('store_lng')->index();
            }

            if (! Schema::hasColumn('users', 'pan_number_ne')) {
                $table->string('pan_number_ne', 32)->nullable()->after('pan_number_en');
            }
        });

        Schema::table('membership_requests', function (Blueprint $table): void {
            if (! Schema::hasColumn('membership_requests', 'pan_number_en')) {
                $table->string('pan_number_en', 32)->nullable()->after('email')->index();
            }

            if (! Schema::hasColumn('membership_requests', 'pan_number_ne')) {
                $table->string('pan_number_ne', 32)->nullable()->after('pan_number_en');
            }
        });
    }

    public function down(): void
    {
        Schema::table('membership_requests', function (Blueprint $table): void {
            if (Schema::hasColumn('membership_requests', 'pan_number_ne')) {
                $table->dropColumn('pan_number_ne');
            }

            if (Schema::hasColumn('membership_requests', 'pan_number_en')) {
                $table->dropIndex(['pan_number_en']);
                $table->dropColumn('pan_number_en');
            }
        });

        Schema::table('users', function (Blueprint $table): void {
            if (Schema::hasColumn('users', 'pan_number_ne')) {
                $table->dropColumn('pan_number_ne');
            }

            if (Schema::hasColumn('users', 'pan_number_en')) {
                $table->dropIndex(['pan_number_en']);
                $table->dropColumn('pan_number_en');
            }
        });
    }
};
