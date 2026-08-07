<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `medicine_prices` — the unit ↔ tier linkage, made PER MEDICINE at add-time by
 * whoever adds the brand (admin or an authorised business).
 *
 * Example, brand "Lukast 4mg":
 *   tier=mrp        unit=Tablet  qty=1    price=7.00
 *   tier=retail     unit=Strip   qty=10   price=70.00
 *   tier=wholesale  unit=Box     qty=100  price=650.00
 *   tier=stockist   unit=Box     qty=100  price=590.00
 *
 * `qty` is the "pack-to-tab" number: how many base units are in this tier's
 * pack. It is what makes prices across tiers comparable and what lets the UI
 * show "Rs 6.50/tablet" for a box (see MedicinePrice::pricePerBaseUnit()).
 *
 * All tiers are optional EXCEPT MRP, which is compulsory on brand submission.
 * That rule is enforced in MedicineSubmissionService, NOT as a DB constraint —
 * admin drafts (quick-add) legitimately exist without any price row at all.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('medicine_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('medicine_id')->constrained('medicines')->cascadeOnDelete();
            $table->foreignId('tier_id')->constrained('price_tiers')->restrictOnDelete();
            $table->foreignId('unit_id')->constrained('units')->restrictOnDelete();
            $table->unsignedInteger('qty')->nullable();
            // NULLABLE on purpose (deviation from spec §5.3, which wrote it NOT NULL).
            // Two reasons:
            //   1. The legacy `medicine_forms` / `pack_sizes` migration carries the
            //      unit + qty of existing medicines across, but the old schema held
            //      NO price. Writing 0.00 would surface on the public site as a real
            //      "MRP Rs 0.00" — an outright lie about a real product.
            //   2. Admins legitimately set a tier's unit + qty before they know the
            //      price (quick-add drafts).
            // MRP-is-compulsory is enforced in MedicineSubmissionService, which
            // demands a NON-NULL mrp price on submission, so this does not weaken it.
            $table->decimal('price_npr', 12, 2)->nullable();
            $table->timestamps();

            // One price per (brand, tier). A brand cannot have two MRPs.
            $table->unique(['medicine_id', 'tier_id'], 'medicine_prices_medicine_tier_unique');
            $table->index('tier_id');
            $table->index('unit_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('medicine_prices');
    }
};
