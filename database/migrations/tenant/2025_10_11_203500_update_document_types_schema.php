<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('document_types', function (Blueprint $table): void {
            $table->string('code')->nullable()->after('id');
            $table->text('description_en')->nullable()->after('name_ne');
            $table->text('description_ne')->nullable()->after('description_en');
            $table->unsignedInteger('order_index')->default(0)->after('max_size_kb');
        });

        DB::table('document_types')
            ->select(['id', 'key', 'instructions_en', 'instructions_ne', 'sort_order'])
            ->orderBy('id')
            ->get()
            ->each(function ($row): void {
                DB::table('document_types')
                    ->where('id', $row->id)
                    ->update([
                        'code' => $row->key,
                        'description_en' => $row->instructions_en,
                        'description_ne' => $row->instructions_ne,
                        'order_index' => $row->sort_order ?? 0,
                    ]);
            });

        Schema::table('document_types', function (Blueprint $table): void {
            $table->dropUnique('document_types_key_unique');
        });

        Schema::table('document_types', function (Blueprint $table): void {
            $table->dropColumn(['key', 'instructions_en', 'instructions_ne', 'sort_order']);
        });

        DB::table('document_types')
            ->whereNull('code')
            ->update(['code' => DB::raw('CONCAT("doc_", id)')]);

        DB::statement('ALTER TABLE document_types MODIFY code VARCHAR(255) NOT NULL');

        Schema::table('document_types', function (Blueprint $table): void {
            $table->unique('code');
        });
    }

    public function down(): void
    {
        Schema::table('document_types', function (Blueprint $table): void {
            $table->dropUnique('document_types_code_unique');
        });

        Schema::table('document_types', function (Blueprint $table): void {
            $table->string('key')->nullable()->after('id');
            $table->text('instructions_en')->nullable()->after('name_ne');
            $table->text('instructions_ne')->nullable()->after('instructions_en');
            $table->unsignedInteger('sort_order')->default(0)->after('max_size_kb');
        });

        DB::table('document_types')
            ->select(['id', 'code', 'description_en', 'description_ne', 'order_index'])
            ->orderBy('id')
            ->get()
            ->each(function ($row): void {
                DB::table('document_types')
                    ->where('id', $row->id)
                    ->update([
                        'key' => $row->code,
                        'instructions_en' => $row->description_en,
                        'instructions_ne' => $row->description_ne,
                        'sort_order' => $row->order_index ?? 0,
                    ]);
            });

        Schema::table('document_types', function (Blueprint $table): void {
            $table->dropColumn(['code', 'description_en', 'description_ne', 'order_index']);
        });

        DB::statement('ALTER TABLE document_types MODIFY `key` VARCHAR(255) NOT NULL');

        Schema::table('document_types', function (Blueprint $table): void {
            $table->unique('key');
        });
    }
};
