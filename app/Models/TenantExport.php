<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TenantExport extends Model
{
    protected $connection = 'central';

    protected $table = 'tenant_exports';

    protected $fillable = [
        'tenant_id',
        'requested_by',
        'reason',
        'status',
        'storage_disk',
        'storage_path',
        'size_bytes',
        'error_message',
        'expires_at',
        'started_at',
        'completed_at',
    ];

    protected $casts = [
        'size_bytes' => 'integer',
        'expires_at' => 'datetime',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    public const STATUS_PENDING = 'pending';
    public const STATUS_RUNNING = 'running';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_FAILED = 'failed';

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id');
    }

    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(SuperadminUser::class, 'requested_by');
    }

    public function isCompleted(): bool
    {
        return $this->status === self::STATUS_COMPLETED;
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function isDownloadable(): bool
    {
        return $this->isCompleted() && ! $this->isExpired() && $this->storage_path !== null;
    }

    public function sizeMb(): ?float
    {
        return $this->size_bytes !== null ? round($this->size_bytes / 1048576, 2) : null;
    }
}
