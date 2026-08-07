<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Adds detail-page fields to `board_members` for the per-member detail
     * screen consumed by the NCDA mobile app (via GET /api/v1/board/members/{id}).
     *
     * All six columns are nullable and purely additive — the existing index
     * endpoint contract and admin CRUD are unaffected. `bio_en` / `bio_ne`
     * already exist from the create migration.
     */
    public function up(): void
    {
        Schema::table('board_members', function (Blueprint $table): void {
            // Bilingual tenure/term label (e.g. "2024–2026").
            if (! Schema::hasColumn('board_members', 'term_en')) {
                $table->string('term_en')->nullable()->after('bio_ne');
            }
            if (! Schema::hasColumn('board_members', 'term_ne')) {
                $table->string('term_ne')->nullable()->after('term_en');
            }
            // Contact + social links surfaced on the detail page.
            if (! Schema::hasColumn('board_members', 'email')) {
                $table->string('email')->nullable()->after('term_ne');
            }
            if (! Schema::hasColumn('board_members', 'phone')) {
                $table->string('phone')->nullable()->after('email');
            }
            if (! Schema::hasColumn('board_members', 'facebook_url')) {
                $table->string('facebook_url')->nullable()->after('phone');
            }
            if (! Schema::hasColumn('board_members', 'linkedin_url')) {
                $table->string('linkedin_url')->nullable()->after('facebook_url');
            }
        });
    }

    public function down(): void
    {
        Schema::table('board_members', function (Blueprint $table): void {
            foreach (['term_en', 'term_ne', 'email', 'phone', 'facebook_url', 'linkedin_url'] as $column) {
                if (Schema::hasColumn('board_members', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
