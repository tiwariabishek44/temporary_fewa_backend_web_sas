<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `definitions` — the medicine terminology glossary (DIMS `terminology.json`).
 *
 * 16 terms in 3 groups. Not a flat dictionary: a grouped teaching document.
 *
 *   ladder          (5) System → Subsystem → Therapeutic class → Generic → Brand
 *                       `level` 1..5 carries the hierarchy; ORDER IS MEANING.
 *   other_words     (3) Company, Indication, Pregnancy category
 *   medical_details (8) Indication, Contraindication, Mode of action, Dose,
 *                       Administration, Side effect, Precaution, Interaction
 *
 * DELIBERATELY NO UNIQUE INDEX ON `name`.
 *
 * "Indication" is defined TWICE in the source, with two DIFFERENT meanings:
 *   1. `other_words`     — the hierarchy concept: a condition a generic treats
 *                          (the thing the `generic_indication` pivot models).
 *   2. `medical_details` — the medicine's OWN one-line summary of what it is for
 *                          (the `generics.indication_text` prose column).
 *
 * A unique index on `name` would silently swallow one of the two on seed — the
 * seeder would upsert the second over the first and no error would ever surface.
 * Both rows must survive. Idempotency is instead keyed on (`group`, `name`) in
 * App\Services\Medicines\DefinitionImportService — which IS unique across all 16
 * terms — but enforced in CODE, not by a DB constraint, so a future admin UI is
 * still free to add same-named terms inside one group if the domain needs it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('definitions', function (Blueprint $table) {
            $table->id();

            // ladder | other_words | medical_details — see the file docblock.
            $table->enum('group', ['ladder', 'other_words', 'medical_details']);

            // 1..5 — the ladder's hierarchy depth. NULL for every other group.
            $table->unsignedTinyInteger('level')->nullable();

            // NOT unique. "Indication" appears twice, by design (see docblock).
            $table->string('name', 160);

            $table->text('explanation');
            $table->text('example')->nullable();
            $table->text('example_explained')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            // The only read pattern: "give me one group, in teaching order".
            $table->index(['group', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('definitions');
    }
};
