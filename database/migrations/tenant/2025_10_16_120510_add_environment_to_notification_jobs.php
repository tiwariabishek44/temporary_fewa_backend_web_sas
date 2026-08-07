<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notification_jobs', function (Blueprint $table): void {
            if (! Schema::hasColumn('notification_jobs', 'environment')) {
                $table->string('environment', 32)
                    ->default('production')
                    ->after('queued_by');
                $table->index('environment');
            }

            if (! Schema::hasColumn('notification_jobs', 'log_context')) {
                $table->json('log_context')->nullable()->after('provider_response');
            }
        });
    }

    public function down(): void
    {
        Schema::table('notification_jobs', function (Blueprint $table): void {
            if (Schema::hasColumn('notification_jobs', 'log_context')) {
                $table->dropColumn('log_context');
            }

            if (Schema::hasColumn('notification_jobs', 'environment')) {
                $table->dropIndex(['environment']);
                $table->dropColumn('environment');
            }
        });
    }
};
