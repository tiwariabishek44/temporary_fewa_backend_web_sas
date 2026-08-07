<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notification_reads', function (Blueprint $table): void {
            if (! Schema::hasColumn('notification_reads', 'dismissed_at')) {
                $table->timestamp('dismissed_at')->nullable()->after('read_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('notification_reads', function (Blueprint $table): void {
            if (Schema::hasColumn('notification_reads', 'dismissed_at')) {
                $table->dropColumn('dismissed_at');
            }
        });
    }
};
