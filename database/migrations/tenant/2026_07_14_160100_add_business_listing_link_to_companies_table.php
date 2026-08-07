<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Medicine Catalog v2 §5.5/§6.3 — the company↔business identity link, written
 * by CompanyClaimService::approve() (and by the admin direct-link bypass).
 *
 * SPEC CORRECTION (accepted by the orchestrator 2026-07-14): §5.5 called for a
 * single `business_listing_id` FK. That is not implementable. NCDA runs a FORK
 * of the directory (`ncda_business_listings`); the generic module uses
 * `business_listings`. A bare id cannot say WHICH table it points at, and a hard
 * FK to either one makes the other unrecordable — the same defect that made
 * ProductListing unusable here.
 *
 * The correct shape (precedent: `availability_submissions`) is the unconstrained
 * id+source PAIR, always resolved through BusinessSourceResolver:
 *
 *   business_listing_id      unsignedBigInteger NULL   -- NO FK constraint
 *   business_listing_source  varchar(64) NULL          -- which table the id lives in
 *
 * The UNIQUE is on the PAIR, not the bare id: id 7 in `business_listings` and
 * id 7 in `ncda_business_listings` are different businesses, and a bare
 * unique(business_listing_id) would wrongly collide them. The pair is what
 * "one company → at most one business" has to mean once the fork exists.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('companies') || Schema::hasColumn('companies', 'business_listing_id')) {
            return;
        }

        Schema::table('companies', function (Blueprint $table): void {
            $table->unsignedBigInteger('business_listing_id')->nullable()->after('country');
            $table->string('business_listing_source', 64)->nullable()->after('business_listing_id');

            $table->unique(
                ['business_listing_id', 'business_listing_source'],
                'companies_business_listing_unique'
            );
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('companies') || ! Schema::hasColumn('companies', 'business_listing_id')) {
            return;
        }

        Schema::table('companies', function (Blueprint $table): void {
            $table->dropUnique('companies_business_listing_unique');
            $table->dropColumn(['business_listing_id', 'business_listing_source']);
        });
    }
};
