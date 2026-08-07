<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A single opaque refresh token in a rotating token family. See the
 * 2026_07_19_120000_create_refresh_tokens_table migration for the full model.
 *
 * `grace_payload` holds a Crypt-encrypted JSON string and is (de)serialized by
 * RefreshTokenService, not by an Eloquent cast, so the service fully controls
 * when the plaintext pair is materialized.
 */
class RefreshToken extends Model
{
    protected $fillable = [
        'user_id',
        'family_id',
        'token_hash',
        'device_name',
        'ip',
        'user_agent',
        'access_token_id',
        'expires_at',
        'family_expires_at',
        'consumed_at',
        'revoked_at',
        'replaced_by',
        'grace_payload',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'family_expires_at' => 'datetime',
            'consumed_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
