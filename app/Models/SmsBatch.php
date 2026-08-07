<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class SmsBatch extends Model
{
    use HasFactory;

    public const STATUS_DRAFT = 'draft';
    public const STATUS_QUEUED = 'queued';
    public const STATUS_PROCESSING = 'processing';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_FAILED = 'failed';
    public const STATUS_CANCELLED = 'cancelled';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'uuid',
        'created_by',
        'message_template',
        'filters_snapshot',
        'manual_recipient_ids',
        'status',
        'total_recipients',
        'sent_count',
        'failed_count',
        'skipped_count',
        'queued_at',
        'dispatched_at',
        'completed_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'filters_snapshot' => 'array',
            'manual_recipient_ids' => 'array',
            'queued_at' => 'datetime',
            'dispatched_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (SmsBatch $batch): void {
            if (! $batch->uuid) {
                $batch->uuid = (string) Str::uuid();
            }
        });
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'created_by');
    }

    public function recipients(): HasMany
    {
        return $this->hasMany(SmsBatchRecipient::class);
    }

    public function scopeRecent($query)
    {
        return $query->orderByDesc('created_at');
    }
}
