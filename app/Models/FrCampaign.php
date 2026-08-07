<?php

namespace App\Models;

use App\Support\I18n\HasTranslatableJson;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FrCampaign extends Model
{
    use HasTranslatableJson;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_PUBLISHED = 'published';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_CLOSED = 'closed';

    protected $table = 'fr_campaigns';

    /**
     * Layer B (dynamic i18n): translatable field-bases stored as canonical JSON
     * columns, with `_en`/`_ne`/`_ko` exposed as STORED generated columns.
     *
     * @var array<int, string>
     */
    protected array $translatable = ['title', 'summary', 'body'];

    /**
     * `fr_campaigns.title_en` is NOT NULL (title is required).
     *
     * @var array<int, string>
     */
    protected array $translatableNotNull = ['title'];

    protected $fillable = [
        'title_en',
        'title_ne',
        'slug',
        'summary_en',
        'summary_ne',
        'body_en',
        'body_ne',
        'goal_amount_npr',
        'min_donation_npr',
        'max_donation_npr',
        'hero_media_id',
        'status',
        'published_at',
        'starts_at',
        'ends_at',
        'allow_guest_donations',
        'show_donor_names',
        'show_progress_bar',
        'is_featured',
        'created_by',
    ];

    protected $casts = [
        'goal_amount_npr' => 'decimal:2',
        'min_donation_npr' => 'decimal:2',
        'max_donation_npr' => 'decimal:2',
        'published_at' => 'datetime',
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'allow_guest_donations' => 'boolean',
        'show_donor_names' => 'boolean',
        'show_progress_bar' => 'boolean',
        'is_featured' => 'boolean',
    ];

    public function heroMedia(): BelongsTo
    {
        return $this->belongsTo(File::class, 'hero_media_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'created_by');
    }

    public function tiers(): HasMany
    {
        return $this->hasMany(FrCampaignTier::class)->orderBy('sort_order');
    }

    public function donations(): HasMany
    {
        return $this->hasMany(FrDonation::class);
    }

    public function paymentMethods(): BelongsToMany
    {
        return $this->belongsToMany(PaymentMethod::class, 'fr_campaign_payment_methods')
            ->withTimestamps();
    }

    public function scopePublished($query)
    {
        return $query->whereIn('status', [self::STATUS_PUBLISHED, self::STATUS_ACTIVE]);
    }

    public function scopeActive($query)
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    public function scopeFeaturedFirst($query)
    {
        return $query->orderByDesc('is_featured')->orderByDesc('published_at');
    }

    public function localizedTitle(string $locale): string
    {
        return $this->localized('title', $locale) ?? '';
    }

    public function localizedSummary(string $locale): ?string
    {
        return $this->localized('summary', $locale);
    }

    public function localizedBody(string $locale): ?string
    {
        return $this->localized('body', $locale);
    }

    public function totalConfirmedNpr(): float
    {
        return (float) $this->donations()
            ->where('status', FrDonation::STATUS_CONFIRMED)
            ->sum('amount_npr');
    }

    public function progressPercent(): ?float
    {
        if (! $this->goal_amount_npr || $this->goal_amount_npr <= 0) {
            return null;
        }

        $total = $this->totalConfirmedNpr();

        return min(round(($total / (float) $this->goal_amount_npr) * 100, 1), 100.0);
    }

    public function donorCount(): int
    {
        return $this->donations()
            ->where('status', FrDonation::STATUS_CONFIRMED)
            ->count();
    }

    public function isAcceptingDonations(): bool
    {
        if ($this->status !== self::STATUS_ACTIVE) {
            return false;
        }

        $now = now();

        if ($this->starts_at && $now->lt($this->starts_at)) {
            return false;
        }

        if ($this->ends_at && $now->gt($this->ends_at)) {
            return false;
        }

        return true;
    }
}
