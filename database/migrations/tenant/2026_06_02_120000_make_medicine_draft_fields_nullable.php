<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Quick-add draft support: allow a Medicine to be created with only name +
 * company, completing the rest later on the detail/edit form. The four "other"
 * columns become nullable. company_id and name stay NOT NULL (collected in the
 * quick-add modal).
 *
 * strength is a plain string column → simple ->change().
 * generic_id / form_id / pack_size_id are constrained foreign keys → the FK
 * must be dropped before the column can be altered to nullable, then re-added
 * (still restrictOnDelete) so a NULL is permitted but a present value still
 * references an existing row.
 */
return new class extends Migration
{
    public function up(): void
    {
        // strength: no FK, alter directly.
        Schema::table('medicines', function (Blueprint $table) {
            $table->string('strength', 100)->nullable()->change();
        });

        // FK columns: drop FK, make nullable, re-add FK.
        Schema::table('medicines', function (Blueprint $table) {
            $table->dropForeign(['generic_id']);
            $table->dropForeign(['form_id']);
            $table->dropForeign(['pack_size_id']);
        });

        Schema::table('medicines', function (Blueprint $table) {
            $table->foreignId('generic_id')->nullable()->change();
            $table->foreignId('form_id')->nullable()->change();
            $table->foreignId('pack_size_id')->nullable()->change();
        });

        Schema::table('medicines', function (Blueprint $table) {
            $table->foreign('generic_id')->references('id')->on('generics')->restrictOnDelete();
            $table->foreign('form_id')->references('id')->on('medicine_forms')->restrictOnDelete();
            $table->foreign('pack_size_id')->references('id')->on('pack_sizes')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        // Rollback restores NOT NULL on the draft columns, but incomplete drafts
        // hold NULL FKs with no valid default to backfill — so they must be
        // discarded before the constraints can be re-added.
        // NOTE: this rollback is DESTRUCTIVE — it deletes any incomplete (draft)
        // medicine. Completed/active medicines are untouched.
        \Illuminate\Support\Facades\DB::table('medicines')
            ->where(function ($q) {
                $q->whereNull('strength')
                    ->orWhereNull('generic_id')
                    ->orWhereNull('form_id')
                    ->orWhereNull('pack_size_id');
            })
            ->delete();

        Schema::table('medicines', function (Blueprint $table) {
            $table->dropForeign(['generic_id']);
            $table->dropForeign(['form_id']);
            $table->dropForeign(['pack_size_id']);
        });

        Schema::table('medicines', function (Blueprint $table) {
            $table->string('strength', 100)->nullable(false)->change();
            $table->foreignId('generic_id')->nullable(false)->change();
            $table->foreignId('form_id')->nullable(false)->change();
            $table->foreignId('pack_size_id')->nullable(false)->change();
        });

        Schema::table('medicines', function (Blueprint $table) {
            $table->foreign('generic_id')->references('id')->on('generics')->restrictOnDelete();
            $table->foreign('form_id')->references('id')->on('medicine_forms')->restrictOnDelete();
            $table->foreign('pack_size_id')->references('id')->on('pack_sizes')->restrictOnDelete();
        });
    }
};
