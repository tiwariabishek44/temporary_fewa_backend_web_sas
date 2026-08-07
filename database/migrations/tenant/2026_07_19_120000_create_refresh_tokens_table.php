<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Rotating refresh-token store for the mobile API's access+refresh token model.
 *
 * The API issues a SHORT-LIVED Sanctum access token (personal_access_tokens, 1h)
 * paired with a LONG-LIVED opaque refresh token stored here (30d sliding, 90d
 * absolute family cap). One `family_id` spans a login and all of its rotations;
 * revoking the family kills every descendant refresh token AND its live access
 * tokens (via `access_token_id`).
 *
 * TENANT table — personal_access_tokens (referenced by access_token_id) also
 * lives in the tenant DB, so a refresh token from tenant A can never resolve in
 * tenant B (separate physical databases).
 *
 * Security: only the SHA-256 hash of the opaque refresh plaintext is stored
 * (`token_hash`, unique). The plaintext is returned to the client exactly once,
 * at issuance/rotation, and never persisted or logged.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('refresh_tokens', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // One family per login; every rotation keeps the SAME family_id so
            // reuse detection can revoke the whole lineage in one shot.
            $table->uuid('family_id')->index();
            // SHA-256 of the opaque plaintext (Str::random(64)). NEVER plaintext.
            $table->string('token_hash', 64)->unique();
            $table->string('device_name')->nullable();
            $table->string('ip', 45)->nullable();
            $table->text('user_agent')->nullable();
            // The Sanctum personal_access_tokens.id minted alongside this refresh
            // token, so a family revocation also deletes the live access tokens.
            // Deliberately NOT a DB foreign key: Sanctum owns the PAT lifecycle
            // (it deletes rows on rotation/logout), and we don't want that to
            // cascade into — or be blocked by — this table.
            $table->foreignId('access_token_id')->nullable();
            // issued_at + refresh_ttl_days (30d sliding window; each rotation
            // mints a fresh row with a new expires_at).
            $table->timestamp('expires_at');
            // family birth + refresh_family_ttl_days (90d absolute cap). Copied
            // UNCHANGED into every descendant so the family dies 90d after login
            // regardless of how many times it rotated.
            $table->timestamp('family_expires_at');
            // Set when the token is rotated (consumed). A consumed token replayed
            // WITHIN the grace window returns the same stored pair; replayed AFTER
            // grace is treated as theft (family revoked).
            $table->timestamp('consumed_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            // Successor token_hash (audit chain of a rotating family).
            $table->string('replaced_by', 64)->nullable();
            // Crypt-encrypted JSON {access, refresh} minted at consumption, so an
            // idempotent replay inside the grace window returns the SAME pair.
            $table->text('grace_payload')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'revoked_at']);
            $table->index('expires_at');
            // Not redundant with the column above: `foreignId()` only gets an
            // automatic index when ->constrained() declares a real FK, which we
            // deliberately omit. Without this, revokeFamilyByAccessTokenId()'s
            // `WHERE access_token_id = ?` is a full table scan — and that runs on
            // EVERY v1 logout for the shipped apps, over a table that grows with
            // the refresh TTL plus the prune retention window.
            $table->index('access_token_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('refresh_tokens');
    }
};
