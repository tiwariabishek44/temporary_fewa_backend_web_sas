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
            $table->json('for_membership_type_ids')->nullable()->after('order_index');
        });

        Schema::table('registration_fields', function (Blueprint $table): void {
            $table->json('for_membership_type_ids')->nullable()->after('order_index');
        });

        $this->backfillDocumentTypes();
        $this->backfillRegistrationFields();

        Schema::dropIfExists('membership_type_document_requirements');
        Schema::dropIfExists('membership_type_field_requirements');
    }

    public function down(): void
    {
        Schema::create('membership_type_document_requirements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('membership_type_id')->constrained()->cascadeOnDelete();
            $table->foreignId('document_type_id')->constrained()->cascadeOnDelete();
            $table->string('requirement', 20)->default('required');
            $table->text('notes_en')->nullable();
            $table->text('notes_ne')->nullable();
            $table->timestamps();

            $table->unique(['membership_type_id', 'document_type_id'], 'membership_type_document_unique');
        });

        Schema::create('membership_type_field_requirements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('membership_type_id')->constrained('membership_types')->cascadeOnDelete();
            $table->foreignId('registration_field_id')->constrained('registration_fields')->cascadeOnDelete();
            $table->string('requirement', 20)->default('required');
            $table->unsignedInteger('order_override')->nullable();
            $table->timestamps();

            $table->unique(['membership_type_id', 'registration_field_id'], 'mt_field_req_unique');
            $table->index('registration_field_id');
        });

        $this->reverseBackfillDocumentTypes();
        $this->reverseBackfillRegistrationFields();

        Schema::table('document_types', function (Blueprint $table): void {
            $table->dropColumn('for_membership_type_ids');
        });

        Schema::table('registration_fields', function (Blueprint $table): void {
            $table->dropColumn('for_membership_type_ids');
        });
    }

    private function backfillDocumentTypes(): void
    {
        if (! Schema::hasTable('membership_type_document_requirements')) {
            return;
        }

        $rows = DB::table('membership_type_document_requirements')
            ->whereIn('requirement', ['required', 'optional'])
            ->select('document_type_id', 'membership_type_id')
            ->get();

        $byDoc = $rows->groupBy('document_type_id');

        foreach ($byDoc as $documentTypeId => $group) {
            $ids = $group->pluck('membership_type_id')->map(fn ($v) => (int) $v)->unique()->values()->all();

            DB::table('document_types')
                ->where('id', $documentTypeId)
                ->update(['for_membership_type_ids' => json_encode($ids)]);
        }
    }

    private function backfillRegistrationFields(): void
    {
        if (! Schema::hasTable('membership_type_field_requirements')) {
            return;
        }

        $rows = DB::table('membership_type_field_requirements')
            ->whereIn('requirement', ['required', 'optional'])
            ->select('registration_field_id', 'membership_type_id')
            ->get();

        $byField = $rows->groupBy('registration_field_id');

        foreach ($byField as $registrationFieldId => $group) {
            $ids = $group->pluck('membership_type_id')->map(fn ($v) => (int) $v)->unique()->values()->all();

            DB::table('registration_fields')
                ->where('id', $registrationFieldId)
                ->update(['for_membership_type_ids' => json_encode($ids)]);
        }
    }

    private function reverseBackfillDocumentTypes(): void
    {
        $now = now();
        $rows = DB::table('document_types')
            ->whereNotNull('for_membership_type_ids')
            ->select('id', 'for_membership_type_ids')
            ->get();

        $inserts = [];
        foreach ($rows as $row) {
            $ids = json_decode($row->for_membership_type_ids, true) ?: [];
            foreach ($ids as $mtId) {
                $inserts[] = [
                    'document_type_id' => (int) $row->id,
                    'membership_type_id' => (int) $mtId,
                    'requirement' => 'required',
                    'notes_en' => null,
                    'notes_ne' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        if (! empty($inserts)) {
            DB::table('membership_type_document_requirements')->insert($inserts);
        }
    }

    private function reverseBackfillRegistrationFields(): void
    {
        $now = now();
        $rows = DB::table('registration_fields')
            ->whereNotNull('for_membership_type_ids')
            ->select('id', 'for_membership_type_ids')
            ->get();

        $inserts = [];
        foreach ($rows as $row) {
            $ids = json_decode($row->for_membership_type_ids, true) ?: [];
            foreach ($ids as $mtId) {
                $inserts[] = [
                    'registration_field_id' => (int) $row->id,
                    'membership_type_id' => (int) $mtId,
                    'requirement' => 'required',
                    'order_override' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        if (! empty($inserts)) {
            DB::table('membership_type_field_requirements')->insert($inserts);
        }
    }
};
