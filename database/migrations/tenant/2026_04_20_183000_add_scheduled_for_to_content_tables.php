<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 2.14 — scheduled publish for News / Events / PressReleases.
 *
 * `notices` already has `scheduled_for`; the other content types grow the
 * same column so admins can "save as scheduled" and a cron-backed job
 * flips publish_status to "published" at the right time. The job itself
 * lives in app/Console/Commands.
 */
return new class extends Migration
{
    private array $tables = ['news', 'events', 'press_releases'];

    public function up(): void
    {
        foreach ($this->tables as $table) {
            if (Schema::hasTable($table) && ! Schema::hasColumn($table, 'scheduled_for')) {
                Schema::table($table, function (Blueprint $t): void {
                    $t->timestamp('scheduled_for')->nullable()->after('published_at');
                    $t->index('scheduled_for', "{$t->getTable()}_scheduled_for_idx");
                });
            }
        }
    }

    public function down(): void
    {
        foreach ($this->tables as $table) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, 'scheduled_for')) {
                Schema::table($table, function (Blueprint $t) use ($table): void {
                    $t->dropIndex("{$table}_scheduled_for_idx");
                    $t->dropColumn('scheduled_for');
                });
            }
        }
    }
};
