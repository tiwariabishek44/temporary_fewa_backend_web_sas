<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The clinical columns DIMS ships that the May-2026 `generics` table had no home
 * for. All nullable — DIMS leaves plenty of them blank (e.g. 1,349 of 1,853
 * generics have no renal dose, 538 have no interaction text).
 *
 * DIMS source mapping:
 *   general_dose           <- clinical.dose.general
 *   interactions           <- clinical.interaction
 *   indication_text        <- clinical.indication          (prose)
 *   contra_indication_text <- clinical.contra_indication   (prose)
 *   pregnancy_category_id  <- pregnancy_id                 (resolved via code)
 *
 * `indication_text` intentionally coexists with the `generic_indication` pivot:
 * the prose is what a pharmacist reads, the pivot is what the search filter
 * queries. DIMS ships both because they serve different consumers.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('generics', function (Blueprint $table) {
            $table->text('general_dose')->nullable()->after('renal_dose');
            $table->text('interactions')->nullable()->after('mode_of_action');
            $table->text('indication_text')->nullable()->after('interactions');
            $table->text('contra_indication_text')->nullable()->after('indication_text');

            $table->foreignId('pregnancy_category_id')->nullable()->after('contra_indication_text')
                ->constrained('pregnancy_categories')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('generics', function (Blueprint $table) {
            $table->dropForeign(['pregnancy_category_id']);
            $table->dropColumn([
                'general_dose',
                'interactions',
                'indication_text',
                'contra_indication_text',
                'pregnancy_category_id',
            ]);
        });
    }
};
