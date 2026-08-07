<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MailMessage extends Model
{
    protected $fillable = [
        'admin_user_id',
        'direction',
        'message_id',
        'in_reply_to',
        'imap_uid',
        'imap_folder',
        'from_email',
        'from_name',
        'to_json',
        'cc_json',
        'bcc_json',
        'subject',
        'body_html',
        'body_text',
        'status',
        'error_message',
        'tracking_hash',
        'opened_at',
        'clicked_at',
        'sent_at',
        'received_at',
    ];

    protected function casts(): array
    {
        return [
            'to_json' => 'array',
            'cc_json' => 'array',
            'bcc_json' => 'array',
            'imap_uid' => 'integer',
            'opened_at' => 'datetime',
            'clicked_at' => 'datetime',
            'sent_at' => 'datetime',
            'received_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<AdminUser, $this>
     */
    public function adminUser(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class);
    }

    /**
     * @return HasMany<MailAttachment, $this>
     */
    public function attachments(): HasMany
    {
        return $this->hasMany(MailAttachment::class);
    }

    /**
     * @return HasMany<MailTrackingEvent, $this>
     */
    public function trackingEvents(): HasMany
    {
        return $this->hasMany(MailTrackingEvent::class);
    }

    /**
     * @param  Builder<MailMessage>  $query
     * @return Builder<MailMessage>
     */
    public function scopeSent(Builder $query): Builder
    {
        return $query->where('direction', 'sent');
    }

    /**
     * @param  Builder<MailMessage>  $query
     * @return Builder<MailMessage>
     */
    public function scopeReceived(Builder $query): Builder
    {
        return $query->where('direction', 'received');
    }

    /**
     * @param  Builder<MailMessage>  $query
     * @return Builder<MailMessage>
     */
    public function scopeDraft(Builder $query): Builder
    {
        return $query->where('direction', 'draft');
    }

    /**
     * @param  Builder<MailMessage>  $query
     * @return Builder<MailMessage>
     */
    public function scopeForFolder(Builder $query, string $folder): Builder
    {
        return $query->where('imap_folder', $folder);
    }
}
