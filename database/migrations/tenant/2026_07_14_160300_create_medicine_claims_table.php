<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Medicine Catalog v2 §6.3 — `medicine_claims`: the SUPPLY claim.
 * "This business SELLS Lukast 4mg."
 *
 * Distinct verb from company_claims (identity). Grants: appear as a supplier on
 * the brand page; may publish an own rate. Moderation is Settings-driven
 * (auto-approve vs queue, per business category) — see CapabilityResolver.
 *
 * Business reference is the unconstrained id+source PAIR (no FK), because NCDA
 * runs the ncda_business_listings fork. Resolved only through
 * BusinessSourceResolver. Shape is deliberately identical to
 * `availability_submissions` and to `medicines.created_by_business_*` so a
 * future join across submissions and claims needs ONE resolution path, not two.
 *
 * ## own_price_tier_id carries NO foreign key here — on purpose
 * `price_tiers` belongs to the Commercial track
 * (2026_07_14_150200_create_price_tiers_table.php). The FK is added by its OWN
 * follow-up migration, 2026_07_14_160600_add_own_price_tier_fk_to_medicine_claims.
 *
 * It used to live in this file behind `if (Schema::hasTable('price_tiers'))`,
 * which is exactly the trap this repo has already been bitten by three times (a
 * step that only runs on one path): a deploy of this track alone would record THIS
 * migration as run with the FK silently absent, and no later migration would ever
 * add it. A conditional inside a once-only migration is not a guard, it is a
 * permanent skip with a nice comment on it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('medicine_claims', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('medicine_id')->constrained('medicines')->cascadeOnDelete();

            // Unconstrained pair — NCDA runs the ncda_business_listings fork.
            $table->unsignedBigInteger('business_listing_id');
            $table->string('business_source', 64);

            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('business_name', 180)->nullable();

            $table->boolean('is_available')->default(true);

            // The supplier's own rate. Optional — a supplier may declare that it
            // stocks a medicine without publishing a price.
            $table->decimal('own_price_npr', 12, 2)->nullable();
            $table->unsignedBigInteger('own_price_tier_id')->nullable();

            $table->enum('status', ['pending', 'approved', 'rejected', 'revoked'])->default('pending');

            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamp('rejected_at')->nullable();
            $table->unsignedBigInteger('rejected_by')->nullable();
            $table->string('reject_reason', 500)->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->unsignedBigInteger('revoked_by')->nullable();
            $table->string('revoke_reason', 500)->nullable();

            $table->timestamps();

            // One claim per (medicine, business) — spec §6.3.
            $table->unique(
                ['medicine_id', 'business_listing_id', 'business_source'],
                'medicine_claims_medicine_business_unique'
            );
            $table->index(['status', 'created_at'], 'medicine_claims_queue_idx');
            $table->index(['business_listing_id', 'business_source'], 'medicine_claims_business_idx');
            // The public "who stocks this?" query.
            $table->index(['medicine_id', 'status', 'is_available'], 'medicine_claims_suppliers_idx');
        });

        // The own_price_tier_id FK is added by 160600 — see the class docblock.
    }

    public function down(): void
    {
        Schema::dropIfExists('medicine_claims');
    }
};
