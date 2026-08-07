<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NotificationJob extends Model
{
    use HasFactory;

    protected $fillable = [
        'notification_id',
        'channel',
        'status',
        'provider_response',
        'response_payload',
        'attempts',
        'last_attempt_at',
        'delivered_at',
        'error_code',
        'error_message',
        'queued_by',
        'environment',
        'log_context',
    ];

    protected $casts = [
        'attempts' => 'int',
        'last_attempt_at' => 'datetime',
        'delivered_at' => 'datetime',
        'response_payload' => 'array',
        'log_context' => 'array',
    ];

    public function notification(): BelongsTo
    {
        return $this->belongsTo(Notification::class);
    }

    public function queuedBy(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'queued_by');
    }
}
