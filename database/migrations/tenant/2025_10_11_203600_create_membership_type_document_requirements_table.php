<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('membership_type_document_requirements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('membership_type_id')->constrained()->cascadeOnDelete();
            $table->foreignId('document_type_id')->constrained()->cascadeOnDelete();
            $table->enum('requirement', ['required', 'optional'])->default('required');
            $table->text('notes_en')->nullable();
            $table->text('notes_ne')->nullable();
            $table->timestamps();

            $table->unique(['membership_type_id', 'document_type_id'], 'membership_type_document_unique');
        });

        $timestamp = Carbon::now();
        $documentTypes = DB::table('document_types')
            ->select('id', 'is_required', 'is_active')
            ->get();

        if ($documentTypes->isEmpty()) {
            return;
        }

        $membershipTypes = DB::table('membership_types')
            ->select('id')
            ->get();

        $inserts = [];

        foreach ($membershipTypes as $membershipType) {
            foreach ($documentTypes as $documentType) {
                if (! (bool) $documentType->is_active) {
                    continue;
                }

                $inserts[] = [
                    'membership_type_id' => $membershipType->id,
                    'document_type_id' => $documentType->id,
                    'requirement' => $documentType->is_required ? 'required' : 'optional',
                    'notes_en' => null,
                    'notes_ne' => null,
                    'created_at' => $timestamp,
                    'updated_at' => $timestamp,
                ];
            }
        }

        if (! empty($inserts)) {
            DB::table('membership_type_document_requirements')->insert($inserts);
        }

        Schema::table('document_types', function (Blueprint $table): void {
            $table->dropColumn('is_required');
        });
    }

    public function down(): void
    {
        Schema::table('document_types', function (Blueprint $table): void {
            $table->boolean('is_required')->default(true)->after('max_size_kb');
        });

        $requirements = DB::table('membership_type_document_requirements')
            ->select('document_type_id', 'requirement')
            ->get()
            ->groupBy('document_type_id');

        foreach ($requirements as $documentTypeId => $rows) {
            $required = $rows->contains(fn ($row) => $row->requirement === 'required');

            DB::table('document_types')
                ->where('id', $documentTypeId)
                ->update(['is_required' => $required]);
        }

        Schema::dropIfExists('membership_type_document_requirements');
    }
};
