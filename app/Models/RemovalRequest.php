<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A public account/data removal request. Two public pages (account, data) feed
 * this one table via the `type` column; one admin inbox actions them.
 */
class RemovalRequest extends Model
{
    public const TYPE_ACCOUNT = 'account';

    public const TYPE_DATA = 'data';

    public const STATUS_PENDING = 'pending';

    public const STATUS_IN_PROGRESS = 'in_progress';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_REJECTED = 'rejected';

    protected $fillable = [
        'type',
        'name',
        'phone',
        'email',
        'reason',
        'status',
        'matched_user_id',
        'handled_by',
        'handled_at',
        'ip_address',
        'submitted_at',
    ];

    protected $casts = [
        'handled_at' => 'datetime',
        'submitted_at' => 'datetime',
    ];

    protected $attributes = [
        'status' => self::STATUS_PENDING,
    ];

    protected static function booted(): void
    {
        static::creating(function (RemovalRequest $r): void {
            $r->submitted_at ??= now();
        });
    }

    public function matchedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'matched_user_id');
    }
}
