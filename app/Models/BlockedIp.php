<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BlockedIp extends Model
{
    protected $fillable = [
        'ip_address',
        'reason',
        'guard',
        'attempt_count',
        'blocked_at',
        'expires_at',
        'unblocked_at',
        'unblocked_by',
    ];

    protected $casts = [
        'blocked_at' => 'datetime',
        'expires_at' => 'datetime',
        'unblocked_at' => 'datetime',
    ];

    public function unblockedByAdmin(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'unblocked_by');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query
            ->whereNull('unblocked_at')
            ->where(function (Builder $q): void {
                $q->whereNull('expires_at')
                    ->orWhere('expires_at', '>', now());
            });
    }

    public function scopeForIp(Builder $query, string $ip): Builder
    {
        return $query->where('ip_address', $ip);
    }

    public function scopeForGuard(Builder $query, string $guard): Builder
    {
        return $query->where('guard', $guard);
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function isContactSupport(): bool
    {
        return $this->reason === 'threshold_10';
    }
}
