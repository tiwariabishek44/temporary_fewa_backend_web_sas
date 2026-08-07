<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Associates module — make the associate's display name optional.
 *
 * An associate is identified by its logo; the display name is supplementary,
 * so `associates.name_en` is relaxed from NOT NULL to nullable. The associate
 * TYPE name stays required (unchanged).
 *
 * Laravel 12 supports native `->change()` (no doctrine/dbal needed).
 *
 * NOTE: down() restores the NOT NULL constraint. To keep rollback non-failing,
 * it first backfills any null name_en rows to an empty string before re-applying
 * the constraint, so the `->change()` can never throw on existing data.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('associates', function (Blueprint $table): void {
            $table->string('name_en', 160)->nullable()->change();
        });
    }

    public function down(): void
    {
        // Backfill nulls to empty string so the NOT NULL change can't throw on
        // existing null-name rows created while the column was nullable.
        DB::table('associates')->whereNull('name_en')->update(['name_en' => '']);

        Schema::table('associates', function (Blueprint $table): void {
            $table->string('name_en', 160)->nullable(false)->change();
        });
    }
};
