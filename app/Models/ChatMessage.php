<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class ChatMessage extends Model
{
    use HasFactory;
    use SoftDeletes;

    protected $fillable = [
        'chat_id',
        'sender_type',
        'sender_user_id',
        'sender_admin_id',
        'body',
        'attachment_file_id',
        'reply_to_message_id',
        'product_listing_id',
        'removed_at',
        'removed_by_admin_id',
    ];

    protected $casts = [
        'removed_at' => 'datetime',
    ];

    public function chat(): BelongsTo
    {
        return $this->belongsTo(Chat::class);
    }

    public function senderUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_user_id');
    }

    public function senderAdmin(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'sender_admin_id');
    }

    public function attachment(): BelongsTo
    {
        return $this->belongsTo(File::class, 'attachment_file_id');
    }

    public function replyTo(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reply_to_message_id');
    }

    public function productListing(): BelongsTo
    {
        return $this->belongsTo(ProductListing::class, 'product_listing_id');
    }

    /**
     * The moderating admin who removed this message (AC-UGC-6). Null when the
     * message was never removed.
     */
    public function removedByAdmin(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'removed_by_admin_id');
    }

    /**
     * Whether a moderator has removed this message (AC-UGC-6). A removed message
     * is kept (not hard-deleted) so thread continuity holds, but it is REDACTED
     * in the API and excluded from unread counts.
     */
    public function isRemoved(): bool
    {
        return $this->removed_at !== null;
    }

    /**
     * Scope to messages an admin has removed (AC-UGC-6).
     */
    public function scopeRemoved(Builder $query): Builder
    {
        return $query->whereNotNull('removed_at');
    }

    /**
     * Redact this message in place when it has been removed by a moderator
     * (AC-UGC-6): the body becomes a localized tombstone and the attachment is
     * nulled, so a removed message's original content never reaches a recipient
     * (message list, chat preview, push payload) — while the row itself remains
     * for thread continuity. A no-op on a message that was not removed.
     *
     * This mutates the in-memory model only (not persisted), so it is safe to
     * call on read projections.
     */
    public function redactIfRemoved(): self
    {
        if ($this->isRemoved()) {
            $this->body = __('chat.messages.removed');
            $this->attachment_file_id = null;
            $this->setRelation('attachment', null);
            $this->setRelation('productListing', null);
            $this->product_listing_id = null;
        }

        return $this;
    }
}
