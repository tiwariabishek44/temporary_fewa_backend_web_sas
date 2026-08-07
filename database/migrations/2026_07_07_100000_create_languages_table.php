<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Central language registry — the single source of truth for the 5 language
 * slots the platform supports. Superadmin-controlled (CRUD lands in P2). Drives
 * Settings::supportedLocales(), form rendering, and the app API. Lives in the
 * CENTRAL database because languages are a platform-wide concept, identical for
 * every tenant.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('languages', function (Blueprint $table) {
            $table->id();
            // BCP-47-ish locale code, e.g. 'en', 'ne', 'ko'. Unique across the
            // registry; used as the join key everywhere (translations.locale).
            $table->string('code', 10)->unique();
            // English display name, e.g. "Nepali".
            $table->string('name');
            // Endonym / native name, e.g. "नेपाली". Explicit utf8mb4 unicode
            // collation for multibyte scripts (Devanagari, Hangul, …).
            $table->string('native_name')->charset('utf8mb4')->collation('utf8mb4_unicode_ci');
            // Only active languages are offered to tenants / rendered in forms.
            $table->boolean('is_active')->default(false);
            // Exactly one language is the platform default (the ultimate
            // fallback locale). Enforced in the model/seeder, not by the DB.
            $table->boolean('is_default')->default(false);
            // Display ordering (ascending) for pickers and form tabs.
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();

            $table->index(['is_active', 'sort']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('languages');
    }
};
