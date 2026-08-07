<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Central table holding superadmin-authored per-tenant legal documents
 * (Privacy Policy, Terms & Conditions). Lives on the CENTRAL connection,
 * keyed by tenant_id, so one migration covers every existing tenant without a
 * tenants:migrate fan-out or tenants:dump-schema regeneration.
 *
 * `type` values: 'privacy' | 'terms'.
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
        Schema::connection('central')->create('tenant_legal_documents', function (Blueprint $table) {
            $table->id();

            // FK target: tenants.id is a string PK (see create_tenants_table).
            $table->string('tenant_id');
            $table->string('type', 20); // 'privacy' | 'terms'
            $table->longText('body')->nullable(); // sanitized HTML
            $table->unsignedBigInteger('updated_by')->nullable(); // superadmin_users.id

            $table->timestamps();

            $table->unique(['tenant_id', 'type']);
            $table->index('tenant_id');

            $table->foreign('tenant_id')
                ->references('id')->on('tenants')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::connection('central')->dropIfExists('tenant_legal_documents');
    }
};
