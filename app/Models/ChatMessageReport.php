<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * User-submitted moderation report (AC-UGC-2 — Apple Guideline 1.2). A report
 * targets EITHER a single chat message (`chat_message_id` set, `reported_user_id`
 * null) OR a user (`reported_user_id` set, `chat_message_id` null). Created by
 * {@see \App\Services\Chat\ChatReportService}; reviewed in the admin chat
 * moderation queue ({@see \App\Livewire\Admin\Chat\ChatReportQueue}).
 *
 * Status lifecycle:
 *   pending   → default, admin hasn't looked yet
 *   reviewed  → admin saw it but decided no action needed
 *   actioned  → admin took action (deleted message, suspended user, etc.) —
 *               set by the SEPARATE report-actions clause, not this one
 *   dismissed → admin dismissed (spam / invalid report)
 */
class ChatMessageReport extends Model
{
    use HasFactory;

    public const STATUS_PENDING = 'pending';

    public const STATUS_REVIEWED = 'reviewed';

    public const STATUS_ACTIONED = 'actioned';

    public const STATUS_DISMISSED = 'dismissed';

    protected $fillable = [
        'chat_id',
        'chat_message_id',
        'reported_user_id',
        'reporter_user_id',
        'reason',
        'status',
        'reviewed_by_admin_id',
        'reviewed_at',
        'admin_note',
    ];

    protected $casts = [
        'reviewed_at' => 'datetime',
    ];

    public function chat(): BelongsTo
    {
        return $this->belongsTo(Chat::class);
    }

    public function message(): BelongsTo
    {
        return $this->belongsTo(ChatMessage::class, 'chat_message_id');
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_user_id');
    }

    /**
     * The reported user for a user-scoped report (AC-UGC-2). Null on a
     * message-scoped report.
     */
    public function reportedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_user_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'reviewed_by_admin_id');
    }
}
