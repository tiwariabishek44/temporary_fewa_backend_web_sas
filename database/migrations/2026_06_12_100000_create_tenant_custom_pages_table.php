<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Central table holding superadmin-authored per-tenant custom pages (arbitrary
 * rich-text pages rendered publicly at /pages/{slug} on the tenant domain).
 * Lives on the CENTRAL connection, keyed by tenant_id, so one migration covers
 * every existing tenant without a tenants:migrate fan-out or
 * tenants:dump-schema regeneration — same pattern as tenant_legal_documents.
 */
return new class extends Migration
{
    /**
     * The central connection so this table is created alongside the tenants /
     * superadmin_users tables rather than inside any per-tenant database.
     */
    protected $connection = 'central';

    public function up(): void
    {
        Schema::connection('central')->create('tenant_custom_pages', function (Blueprint $table) {
            $table->id();

            // FK target: tenants.id is a string PK (see create_tenants_table).
            $table->string('tenant_id');
            $table->string('title', 150);
            $table->string('slug', 100);
            $table->longText('body')->nullable(); // sanitized HTML
            $table->boolean('is_published')->default(false);
            $table->unsignedBigInteger('updated_by')->nullable(); // superadmin_users.id

            $table->timestamps();

            // The composite unique also serves tenant_id-prefix lookups
            // (leftmost-prefix rule) and satisfies the FK index requirement,
            // so no standalone tenant_id index is needed.
            $table->unique(['tenant_id', 'slug']);

            $table->foreign('tenant_id')
                ->references('id')->on('tenants')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::connection('central')->dropIfExists('tenant_custom_pages');
    }
};
