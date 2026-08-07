<?php

namespace App\Models;

use App\Support\I18n\HasTranslatableJson;
use App\Support\SubOrgs\BelongsToSubOrg;
use App\Support\SubOrgs\SharesContent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Notice extends Model
{
    use BelongsToSubOrg;
    use HasFactory;
    use HasTranslatableJson;
    use SharesContent;

    /**
     * Layer B (dynamic i18n): translatable field-bases stored as canonical JSON
     * columns (`title`, `body`), with `_en`/`_ne`/`_ko` exposed as STORED
     * generated columns derived from the JSON. See HasTranslatableJson.
     *
     * @var array<int, string>
     */
    protected array $translatable = ['title', 'body'];

    /**
     * Bases whose required-locale (`en`) generated column is NOT NULL at the DB
     * level — `notices.title_en` is NOT NULL (title is required).
     *
     * @var array<int, string>
     */
    protected array $translatableNotNull = ['title'];

    // Sub-Orgs SP1 Phase A (Task 7): resolves the 'notices' sharing-policy
    // matrix in config('suborgs.sharing_defaults') via ContentSharingGate.
    protected string $subOrgModule = 'notices';

    protected $fillable = [
        'title_en',
        'title_ne',
        'body_en',
        'body_ne',
        'valid_from',
        'valid_to',
        'publish_status',
        'channel_mask',
        'published_at',
        'scheduled_for',
        'priority',
        'audience_id',
        'audience_snapshot',
        'send_email',
        'delivery_environment',
        'created_by',
        'updated_by',
        'sub_org_id',
        'share_scope',
        'share_targets',
    ];

    protected $casts = [
        'valid_from' => 'datetime',
        'valid_to' => 'datetime',
        'published_at' => 'datetime',
        'scheduled_for' => 'datetime',
        'channel_mask' => 'int',
        'audience_snapshot' => 'array',
        'send_email' => 'bool',
        'delivery_environment' => 'string',
    ];

    public function attachments(): HasMany
    {
        return $this->hasMany(NoticeAttachment::class)->orderBy('order_index')->orderBy('id');
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(Notification::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'updated_by');
    }

    public function audience(): BelongsTo
    {
        return $this->belongsTo(NotificationAudience::class, 'audience_id');
    }

    public function scopePublished(Builder $query): Builder
    {
        $now = now();

        return $query
            ->where('publish_status', 'published')
            ->whereNotNull('published_at')
            ->where('published_at', '<=', $now)
            ->where(function (Builder $builder) use ($now): void {
                $builder->whereNull('scheduled_for')
                    ->orWhere('scheduled_for', '<=', $now);
            });
    }

    public function scopeCurrentlyValid(Builder $query): Builder
    {
        $now = now();

        return $query->where(function (Builder $builder) use ($now): void {
            $builder->whereNull('valid_from')->orWhere('valid_from', '<=', $now);
        })->where(function (Builder $builder) use ($now): void {
            $builder->whereNull('valid_to')->orWhere('valid_to', '>=', $now);
        });
    }

    public function localizedTitle(string $locale): string
    {
        return $this->localized('title', $locale) ?? '';
    }

    public function localizedBody(string $locale): ?string
    {
        return $this->localized('body', $locale);
    }
}
