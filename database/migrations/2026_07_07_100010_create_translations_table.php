<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * MASTER terminology store (Layer A), CENTRAL database.
 *
 * Holds the platform-wide `scope = 'master'` overrides that overlay the
 * bundled lang/<locale>/<group>.php files for EVERY tenant. Per-tenant
 * overrides do NOT live here — under stancl database-per-tenant they live in
 * each tenant's own DB (see database/migrations/tenant/*_create_translations_table).
 *
 * The `scope`/`tenant_id` columns are kept for schema symmetry with the tenant
 * table and to leave the door open for central-side tenant rows later; in the
 * chosen architecture this table only ever stores scope='master' rows.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('translations', function (Blueprint $table) {
            $table->id();
            // 'master' | 'tenant'. This (central) table stores 'master' only.
            $table->enum('scope', ['master', 'tenant'])->default('master');
            // Only meaningful for a (hypothetical) central-side tenant row;
            // null for master rows. Tenant overrides normally live tenant-side.
            $table->unsignedBigInteger('tenant_id')->nullable();
            // Language code, joins languages.code (e.g. 'en', 'ne', 'ko').
            $table->string('locale', 10);
            // Translation file group, e.g. 'common', 'auth', 'validation'.
            $table->string('group', 100);
            // Dot-notation key within the group, e.g. 'save' or 'buttons.save'.
            $table->string('key');
            // Overridden value. Nullable so an explicit "blank" is possible.
            // Explicit utf8mb4 unicode collation for multibyte translations
            // (Nepali/Korean/…).
            $table->text('value')->nullable()->charset('utf8mb4')->collation('utf8mb4_unicode_ci');
            // Per-row cache-busting hint (P2 save flow bumps it); the compiled
            // overlay cache is also busted globally via TranslationOverlay.
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();

            // One value per (scope, locale, group, key). scope is constant
            // ('master') here, so this is effectively (locale, group, key).
            $table->unique(['scope', 'locale', 'group', 'key'], 'translations_scope_locale_group_key_unique');
            // Hot path: the loader fetches a whole (locale, group) at once.
            $table->index(['locale', 'group'], 'translations_locale_group_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('translations');
    }
};
