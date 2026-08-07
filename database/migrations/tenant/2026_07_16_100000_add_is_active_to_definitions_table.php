<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `definitions.is_active` — the glossary's replacement for DELETE.
 *
 * The Wave-1A admin form (App\Livewire\Admin\Medicines\DefinitionTable) exposes
 * add / edit / translate / reorder and deliberately NO delete: the public page
 * /medicines/definitions anchors every term by id, so a deleted term orphans
 * inbound links and silently voids anything that pointed at it. Deactivation is
 * the reversible equivalent — the row survives, the reader stops seeing it.
 *
 * DEFAULT true, and that is the whole safety story for this migration: the 16
 * DIMS-seeded terms already in every tenant stay visible the moment it runs. The
 * column can only ever hide a term an admin deliberately hid.
 *
 * NOT translatable, by design. It is structure, not prose — same reasoning as
 * `group`, `level` and `sort_order` (see App\Models\Definition's docblock). A
 * term is not active in English and inactive in Nepali.
 *
 * SURVIVES `medicines:import-dims`. That command re-runs on every deploy and
 * upserts the glossary through DefinitionImportService::import(), which writes
 * only the columns the DIMS source carries. `is_active` is not one of them, so a
 * deactivated term is NOT silently reactivated by the next release — the same
 * guarantee that already protects NCDA's Nepali translations.
 *
 * No index: the table holds 16 rows and is read whole, one group at a time. The
 * existing (`group`, `sort_order`) index already covers the only read pattern.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('definitions', function (Blueprint $table) {
            $table->boolean('is_active')->default(true)->after('sort_order');
        });
    }

    public function down(): void
    {
        Schema::table('definitions', function (Blueprint $table) {
            $table->dropColumn('is_active');
        });
    }
};
