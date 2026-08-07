<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `price_tiers` — a FIXED, seeded, undeletable list of five trade tiers.
 *
 * Deliberately the same five names as the existing `price_item_tiers` enum, so
 * the vocabulary stays consistent across the codebase.
 *
 * The rows are seeded by `PriceTierSeeder` and protected at the model layer by
 * `App\Models\PriceTier` (delete + key-mutation guards). There is no DB-level
 * guard: `medicine_prices.tier_id` and `medicine_claims.own_price_tier_id`
 * reference this table, so a referenced tier is already un-deletable by the FK,
 * and the model guard covers the unreferenced case.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('price_tiers', function (Blueprint $table) {
            $table->id();
            // stockist | distributor | wholesale | retail | mrp
            $table->enum('key', ['stockist', 'distributor', 'wholesale', 'retail', 'mrp'])->unique();
            $table->string('label', 60);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('price_tiers');
    }
};
