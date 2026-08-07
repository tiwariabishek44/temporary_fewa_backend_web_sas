<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Polymorphic addresses — one row per (subject, kind).
 *
 * Both tiers live on one table and both are nullable: a Nepal address fills the
 * left half (the FK cascade + numbered ward), a Qatari address fills the right
 * half (the libaddressinput string columns). `country_code` says which.
 *
 * WHY A TABLE AND NOT JSON IN `custom_field_values`: the JSON route would force
 * us to widen the shared `location` registration-field type — the exact code
 * path every one of the 28 tenants runs and that five Flutter apps read. A
 * dedicated table means the shared registration/location machinery takes a
 * zero-line diff.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('addresses', function (Blueprint $table) {
            $table->id();

            // MembershipRequest | Member | User
            $table->morphs('addressable');

            // ENUM VALUES:
            //   permanent — the member's home address. The ONLY kind that drives
            //               the members.province_id/district_id/local_level_id
            //               triple and therefore the Nepal district choropleth.
            //   temporary — where they currently live (often abroad). Never
            //               touches the triple: a member living in Doha is still
            //               from Rolpa.
            $table->enum('kind', ['permanent', 'temporary']);

            $table->char('country_code', 2)->comment('ISO-3166-1 alpha-2, uppercase.');

            // --- Nepal tier (real FKs, all nullable) ---
            $table->foreignId('province_id')->nullable()->constrained('provinces')->nullOnDelete();
            $table->foreignId('district_id')->nullable()->constrained('districts')->nullOnDelete();
            $table->foreignId('local_level_id')->nullable()->constrained('local_levels')->nullOnDelete();
            $table->unsignedSmallInteger('ward')->nullable()->comment('Numbered 1..N within the local level.');

            // --- International tier (libaddressinput field names, all nullable) ---
            $table->string('administrative_area')->nullable()->comment('State / emirate / prefecture / county. Stores the subdivision CODE where one exists (e.g. "DU"), else free text.');
            $table->string('locality')->nullable()->comment('City.');
            $table->string('dependent_locality')->nullable();
            $table->string('postal_code')->nullable();
            $table->string('address_line1')->nullable()->comment('Also carries Nepal\'s "Tole / Street".');
            $table->string('address_line2')->nullable();

            // Materialised flatten. Read by the ID card via the legacy text
            // custom field (IssueService::resolveCustomField() requires
            // is_scalar()), and by the CSV export.
            $table->text('formatted')->nullable();

            $table->timestamps();

            // One permanent + one temporary address per subject. Task 4's
            // AddressService upserts on exactly this key.
            $table->unique(['addressable_type', 'addressable_id', 'kind'], 'addresses_subject_kind_unique');

            // The district choropleth / LocationAnalytics filter Nepal members by
            // district; this is the covering index for that read.
            $table->index(['country_code', 'district_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('addresses');
    }
};
