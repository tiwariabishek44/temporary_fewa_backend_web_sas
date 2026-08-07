<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SignupRequest extends Model
{
    use HasUuids;

    public const STATUS_PENDING = 'pending_verification';

    public const STATUS_VERIFIED = 'verified';

    public const STATUS_EXPIRED = 'expired';

    public const STATUS_REJECTED = 'rejected';

    protected $connection = 'central';

    protected $table = 'signup_requests';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'organization_name',
        'admin_name',
        'admin_email',
        'admin_phone',
        'chosen_subdomain',
        'chosen_plan_id',
        'locale',
        'verification_token',
        'status',
        'verified_at',
        'expires_at',
        'tenant_id',
        'login_token',
        'login_token_expires_at',
        'login_token_used_at',
        'ip_address',
        'user_agent',
    ];

    protected $hidden = [
        'verification_token',
        'login_token',
    ];

    protected function casts(): array
    {
        return [
            'verified_at' => 'datetime',
            'expires_at' => 'datetime',
            'login_token_expires_at' => 'datetime',
            'login_token_used_at' => 'datetime',
        ];
    }

    public function loginTokenIsUsable(): bool
    {
        return $this->login_token !== null
            && $this->login_token_used_at === null
            && $this->login_token_expires_at !== null
            && $this->login_token_expires_at->isFuture();
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class, 'chosen_plan_id');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id');
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function isVerified(): bool
    {
        return $this->status === self::STATUS_VERIFIED;
    }

    public function isExpired(): bool
    {
        return $this->status === self::STATUS_EXPIRED
            || ($this->isPending() && $this->expires_at !== null && $this->expires_at->isPast());
    }

    public function isProvisioned(): bool
    {
        return $this->tenant_id !== null;
    }
}
