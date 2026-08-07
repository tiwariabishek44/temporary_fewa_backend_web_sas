<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private array $tables = ['news', 'events', 'press_releases'];

    public function up(): void
    {
        foreach ($this->tables as $table) {
            if (! Schema::hasTable($table) || Schema::hasColumn($table, 'broadcast_origin_id')) {
                continue;
            }

            Schema::table($table, function (Blueprint $t) use ($table): void {
                $t->unsignedBigInteger('broadcast_origin_id')
                    ->nullable()
                    ->after('id')
                    ->comment('Master row this record was cloned from. NULL = natively authored.');
                $t->foreign('broadcast_origin_id', "{$table}_broadcast_origin_fk")
                    ->references('id')
                    ->on($table)
                    ->nullOnDelete();
                $t->index('broadcast_origin_id', "{$table}_broadcast_origin_idx");
            });
        }
    }

    public function down(): void
    {
        foreach ($this->tables as $table) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'broadcast_origin_id')) {
                continue;
            }

            Schema::table($table, function (Blueprint $t) use ($table): void {
                $t->dropForeign("{$table}_broadcast_origin_fk");
                $t->dropIndex("{$table}_broadcast_origin_idx");
                $t->dropColumn('broadcast_origin_id');
            });
        }
    }
};
