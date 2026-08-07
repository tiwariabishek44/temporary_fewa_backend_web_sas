<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * TENANT terminology overrides (Layer A), lives in EACH tenant's own database.
 *
 * Under stancl/tenancy database-per-tenant, a tenant's overrides naturally
 * belong in the tenant DB: it inherits tenant isolation, backup, and deletion
 * for free, needs no tenant_id scoping on every query, and never contends with
 * the central DB. The loader overlays these rows ON TOP of the central master
 * rows when tenancy is initialized.
 *
 * Same shape as the central `translations` table so a single overlay compiler
 * can consume both. Here rows are scope='tenant'; tenant_id is redundant (the
 * database itself identifies the tenant) and stays null.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('translations', function (Blueprint $table) {
            $table->id();
            $table->enum('scope', ['master', 'tenant'])->default('tenant');
            // Redundant in the tenant DB (the DB is the tenant); kept for
            // schema symmetry with the central table. Stays null.
            $table->unsignedBigInteger('tenant_id')->nullable();
            $table->string('locale', 10);
            $table->string('group', 100);
            $table->string('key');
            // Explicit utf8mb4 unicode collation for multibyte translations.
            $table->text('value')->nullable()->charset('utf8mb4')->collation('utf8mb4_unicode_ci');
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();

            $table->unique(['scope', 'locale', 'group', 'key'], 'translations_scope_locale_group_key_unique');
            $table->index(['locale', 'group'], 'translations_locale_group_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('translations');
    }
};
