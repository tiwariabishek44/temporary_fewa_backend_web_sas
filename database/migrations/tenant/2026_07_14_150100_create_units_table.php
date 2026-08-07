<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `units` absorbs BOTH `medicine_forms` and `pack_sizes`, which retire.
 *
 * This is a DEDUP, not an addition: `medicine_forms` (tablet/syrup/injection)
 * were already dispensing units, and `pack_sizes` ("5ml", "1", "10x10") was a
 * worse encoding of unit + quantity. The quantity half moves to
 * `medicine_prices.qty`; the unit half lives here.
 *
 * The data move + the drop of the two legacy tables happens in
 * 2026_07_14_150400_migrate_medicine_forms_and_pack_sizes_to_units.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('units', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('slug', 100)->unique();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['is_active', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('units');
    }
};
