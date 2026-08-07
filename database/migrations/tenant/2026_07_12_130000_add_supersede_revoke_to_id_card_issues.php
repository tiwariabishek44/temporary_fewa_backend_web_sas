<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Supersede / revoke lifecycle for id_card_issues.
 *
 * These are ORTHOGONAL to the `status` enum (draft/generated) — a card can be
 * generated AND superseded (a newer regenerate replaced it) or generated AND
 * revoked (an admin invalidated it). Both are represented as nullable
 * timestamps + a nullable actor FK so the "who + when" is auditable, and the
 * status enum is left untouched.
 *
 *  - superseded_at : set when a newer issue for the same recipient replaces this
 *                    one (regenerate). The prior GENERATED card is superseded.
 *  - revoked_at    : set when an admin explicitly invalidates the card. A revoked
 *                    card is invalid for verification and is never served to the
 *                    member (API `me()` uses scopeCurrent()).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('id_card_issues', function (Blueprint $table): void {
            $table->timestamp('superseded_at')->nullable()->after('render_error');
            $table->foreignId('superseded_by')->nullable()->after('superseded_at')
                ->constrained('admin_users')->nullOnDelete();
            $table->timestamp('revoked_at')->nullable()->after('superseded_by');
            $table->foreignId('revoked_by')->nullable()->after('revoked_at')
                ->constrained('admin_users')->nullOnDelete();

            // Current-card lookups filter on these two timestamps together.
            $table->index(['superseded_at', 'revoked_at'], 'id_card_issues_current_idx');
        });
    }

    public function down(): void
    {
        Schema::table('id_card_issues', function (Blueprint $table): void {
            $table->dropIndex('id_card_issues_current_idx');
            $table->dropConstrainedForeignId('superseded_by');
            $table->dropConstrainedForeignId('revoked_by');
            $table->dropColumn(['superseded_at', 'revoked_at']);
        });
    }
};
