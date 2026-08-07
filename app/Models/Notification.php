<?php

namespace App\Models;

use App\Support\I18n\HasTranslatableJson;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Notification extends Model
{
    use HasFactory, HasTranslatableJson;

    /**
     * Layer B (dynamic i18n): translatable field-bases stored as canonical JSON
     * columns, with `_en`/`_ne`/`_ko` exposed as STORED generated columns.
     * Neither base is NOT NULL at the DB (system notifications may omit a
     * title/body), so `$translatableNotNull` is intentionally empty.
     *
     * @var array<int, string>
     */
    protected array $translatable = ['title', 'body'];

    protected $fillable = [
        'user_id',
        'topic',
        'notice_id',
        'type',
        'title_en',
        'title_ne',
        'body_en',
        'body_ne',
        'link',
        'data',
        'channel_mask',
        'scheduled_at',
        'sent_at',
        'created_by',
    ];

    protected $casts = [
        'data' => 'array',
        'scheduled_at' => 'datetime',
        'sent_at' => 'datetime',
        'channel_mask' => 'int',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'created_by');
    }

    public function notice(): BelongsTo
    {
        return $this->belongsTo(Notice::class);
    }

    public function jobs(): HasMany
    {
        return $this->hasMany(NotificationJob::class);
    }

    public function reads(): HasMany
    {
        return $this->hasMany(NotificationRead::class);
    }

    public function recipients(): HasMany
    {
        return $this->hasMany(NotificationRecipient::class);
    }

    public function jobsForChannel(string $channel): HasMany
    {
        return $this->jobs()->where('channel', $channel);
    }

    public function scopeDue(Builder $query): Builder
    {
        return $query
            ->whereNull('sent_at')
            ->where(function (Builder $builder): void {
                $builder->whereNull('scheduled_at')->orWhere('scheduled_at', '<=', now());
            });
    }

    public function localizedTitle(string $locale): ?string
    {
        return $this->localized('title', $locale);
    }

    public function localizedBody(string $locale): ?string
    {
        return $this->localized('body', $locale);
    }

    public function usesChannel(string $channel): bool
    {
        return match ($channel) {
            'push' => (bool) ($this->channel_mask & 2),
            'sms' => (bool) ($this->channel_mask & 4),
            'email' => (bool) ($this->channel_mask & 8),
            default => (bool) ($this->channel_mask & 1),
        };
    }
}
