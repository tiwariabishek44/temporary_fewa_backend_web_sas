<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Task 5 (Sub-Organizations P0): `sub_orgs` table (tenant DB).
 *
 * One row per nested sub-organization inside a parent tenant. Plain Eloquent
 * table — NOT a stancl VirtualColumn model like the central `tenants` table;
 * `sub_orgs` lives entirely inside each parent tenant's own database.
 *
 * status enum:
 *   - active    -> sub-org is live and publicly reachable.
 *   - suspended -> sub-org shows the public "suspended" screen (Task 9+).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sub_orgs', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique(); // used as the nested host label
            $table->string('name_en');
            $table->string('name_ne')->nullable();
            $table->enum('status', ['active', 'suspended'])->default('active');
            $table->string('sdui_layout_key')->nullable(); // per-suborg mobile layout; null = inherit tenant
            $table->json('settings')->nullable(); // theme overlay, colors, contact, logo path
            $table->unsignedBigInteger('created_by')->nullable(); // admin_users.id (soft ref)
            $table->timestamps();
            $table->softDeletes();
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sub_orgs');
    }
};
