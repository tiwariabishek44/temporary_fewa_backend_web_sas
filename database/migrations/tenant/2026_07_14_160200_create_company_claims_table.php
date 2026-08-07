<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Medicine Catalog v2 §6.3 — `company_claims`: the IDENTITY claim.
 * "This business IS Magnus Pharma."
 *
 * On approve, CompanyClaimService writes companies.business_listing_id +
 * business_listing_source. Grants the right to add/edit brands under that
 * company. Admin may also link directly from the panel, bypassing this queue.
 *
 * Business reference is the unconstrained id+source PAIR (no FK) — see the
 * companies migration for why. Resolved only through BusinessSourceResolver.
 *
 * ## "unique (company_id) where status = approved"
 * MySQL has no partial/filtered unique index. The equivalent is a generated
 * column that is the company_id ONLY while the row is approved and NULL
 * otherwise (NULLs do not collide in a MySQL unique index), with a unique index
 * on it. This makes "at most one approved business per company" a DATABASE
 * invariant, not merely a service-layer check — so a race between two admins
 * approving rival claims for the same company fails loudly on the second write
 * instead of silently double-linking.
 *
 * ## It must be VIRTUAL, not STORED
 * MySQL refuses (error 1215) to put a STORED generated column over a base column
 * that carries a CASCADE foreign key — and `company_id` is exactly that. A
 * VIRTUAL generated column is permitted, still takes a unique secondary index,
 * and the index enforces the constraint identically (verified: a second approved
 * row for one company raises 1062, while any number of pending/rejected rows are
 * accepted, and ON DELETE CASCADE keeps working). The alternative — a real column
 * maintained by the application — could drift out of sync with `status`; a
 * generated column cannot.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_claims', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();

            // Unconstrained pair — NCDA runs the ncda_business_listings fork.
            $table->unsignedBigInteger('business_listing_id');
            $table->string('business_source', 64);

            // Owner who submitted (denormalized so the queue can notify without
            // re-resolving a possibly-deleted listing).
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('business_name', 180)->nullable();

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

            // One claim row per (company, business) — a re-submit updates it.
            $table->unique(
                ['company_id', 'business_listing_id', 'business_source'],
                'company_claims_company_business_unique'
            );
            $table->index(['status', 'created_at'], 'company_claims_queue_idx');
            $table->index(['business_listing_id', 'business_source'], 'company_claims_business_idx');
        });

        // Partial-unique emulation: at most ONE approved claim per company.
        // VIRTUAL is mandatory here — see the class docblock.
        DB::statement("ALTER TABLE `company_claims`
            ADD COLUMN `approved_company_id` BIGINT UNSIGNED
                GENERATED ALWAYS AS (IF(`status` = 'approved', `company_id`, NULL)) VIRTUAL");

        DB::statement('ALTER TABLE `company_claims`
            ADD UNIQUE INDEX `company_claims_one_approved_per_company` (`approved_company_id`)');
    }

    public function down(): void
    {
        Schema::dropIfExists('company_claims');
    }
};
