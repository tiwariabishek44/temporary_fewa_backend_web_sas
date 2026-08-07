<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class ImpersonationLog extends Model
{
    use SoftDeletes;

    protected $connection = 'central';

    protected $table = 'impersonation_logs';

    protected $fillable = [
        'superadmin_id',
        'tenant_id',
        'started_at',
        'ended_at',
        'ip_address',
        'user_agent',
        'token',
        'expires_at',
        'consumed_at',
        'target_admin_user_id',
        'return_url',
    ];

    protected $casts = [
        'started_at' => 'datetime',
        'ended_at' => 'datetime',
        'expires_at' => 'datetime',
        'consumed_at' => 'datetime',
    ];

    public function superadmin(): BelongsTo
    {
        return $this->belongsTo(SuperadminUser::class, 'superadmin_id');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id');
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function isConsumed(): bool
    {
        return $this->consumed_at !== null;
    }
}
