<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('notifications') && ! Schema::hasColumn('notifications', 'data')) {
            Schema::table('notifications', function (Blueprint $table): void {
                // Structured metadata payload (e.g. loan/installment ids for deep linking).
                $table->json('data')->nullable()->after('link');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('notifications') && Schema::hasColumn('notifications', 'data')) {
            Schema::table('notifications', function (Blueprint $table): void {
                $table->dropColumn('data');
            });
        }
    }
};
