<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Backfill document_types.for_membership_type_ids for rows that were seeded
 * but never assigned to any membership type. Without this, the application
 * schema endpoint returns an empty document_requirements list and the mobile
 * apply flow silently skips KYC documents (citizenship, PAN, etc.).
 *
 * Idempotent: only touches rows where for_membership_type_ids IS NULL or '[]'.
 */
return new class extends Migration
{
    public function up(): void
    {
        $activeTypeIds = DB::table('membership_types')
            ->where('is_active', true)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();

        if (empty($activeTypeIds)) {
            return;
        }

        $encoded = json_encode($activeTypeIds);

        DB::table('document_types')
            ->where(function ($query): void {
                $query->whereNull('for_membership_type_ids')
                    ->orWhere('for_membership_type_ids', '[]');
            })
            ->update(['for_membership_type_ids' => $encoded]);
    }

    public function down(): void
    {
        // Not reversible: we cannot tell which rows were backfilled vs.
        // admin-assigned. Leaving the column as-is is the safe choice.
    }
};
