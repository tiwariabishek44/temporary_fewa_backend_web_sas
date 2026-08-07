<?php

namespace App\Models;

use App\Support\I18n\HasTranslatableJson;
use App\Support\Modules\AlertCategoryCatalog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Theft / fraud / suspicious-activity alert posted by a member or admin.
 *
 * Lifecycle: pending → active → (resolved | false_alarm) → archived (auto at expires_at).
 * The `hidden` status is sidebar-only — moderation can move into and out of it
 * without affecting the main lifecycle pointers (published_at, resolved_at).
 *
 * @property int $id
 * @property int|null $posted_by_user_id
 * @property int|null $posted_by_admin_user_id
 * @property string $category
 * @property string $severity
 * @property string $status
 * @property string $title_en
 * @property string $title_ne
 * @property string $body_en
 * @property string $body_ne
 * @property float|null $latitude
 * @property float|null $longitude
 * @property string|null $address_text
 * @property bool $show_phone
 * @property string|null $contact_phone
 * @property Carbon|null $published_at
 * @property Carbon|null $resolved_at
 * @property Carbon|null $expires_at
 * @property string|null $hidden_reason
 */
class Alert extends Model
{
    use HasFactory;
    use HasTranslatableJson;
    use SoftDeletes;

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
     * level. On `alerts` BOTH `_en` and `_ne` are NOT NULL for title + body; the
     * `_ne` constraint is enforced by the DB (the composer always requires ne),
     * while this trait guard gives a clear error for a missing `en`.
     *
     * @var array<int, string>
     */
    protected array $translatableNotNull = ['title', 'body'];

    public const SEVERITY_ALERT = 'alert';

    public const SEVERITY_NORMAL = 'normal';

    public const STATUS_PENDING = 'pending';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_RESOLVED = 'resolved';

    public const STATUS_FALSE_ALARM = 'false_alarm';

    public const STATUS_ARCHIVED = 'archived';

    public const STATUS_HIDDEN = 'hidden';

    /** @var list<string> */
    public const SEVERITIES = [self::SEVERITY_ALERT, self::SEVERITY_NORMAL];

    /** @var list<string> */
    public const STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_ACTIVE,
        self::STATUS_RESOLVED,
        self::STATUS_FALSE_ALARM,
        self::STATUS_ARCHIVED,
        self::STATUS_HIDDEN,
    ];

    protected $fillable = [
        'posted_by_user_id',
        'posted_by_admin_user_id',
        'category',
        'severity',
        'status',
        'title_en',
        'title_ne',
        'body_en',
        'body_ne',
        'latitude',
        'longitude',
        'address_text',
        'show_phone',
        'contact_phone',
        'published_at',
        'resolved_at',
        'expires_at',
        'hidden_reason',
    ];

    protected $casts = [
        'latitude' => 'float',
        'longitude' => 'float',
        'show_phone' => 'bool',
        'published_at' => 'datetime',
        'resolved_at' => 'datetime',
        'expires_at' => 'datetime',
    ];

    public function postedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by_user_id');
    }

    public function postedByAdmin(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'posted_by_admin_user_id');
    }

    public function photos(): HasMany
    {
        return $this->hasMany(AlertPhoto::class)->orderBy('sort_order');
    }

    public function auditLog(): HasMany
    {
        return $this->hasMany(AlertAuditLog::class)->orderByDesc('created_at');
    }

    /**
     * Scope to only alerts that should be visible in member-facing feeds.
     */
    public function scopeVisible(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    public function categoryLabel(string $locale = 'en'): string
    {
        return AlertCategoryCatalog::label($this->category, $locale);
    }

    public function localizedTitle(string $locale): string
    {
        return $this->localized('title', $locale) ?? '';
    }

    public function localizedBody(string $locale): string
    {
        return $this->localized('body', $locale) ?? '';
    }

    public function isAuthoredByAdmin(): bool
    {
        return $this->posted_by_admin_user_id !== null;
    }
}
