<?php

namespace App\Models;

use App\Support\I18n\HasTranslatableJson;
use App\Support\SubOrgs\BelongsToSubOrg;
use App\Support\SubOrgs\SharesContent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Event extends Model
{
    use BelongsToSubOrg;
    use HasFactory;
    use HasTranslatableJson;
    use SharesContent;

    /**
     * Layer B (dynamic i18n): translatable field-bases stored as canonical JSON
     * columns (`title`, `summary`, `body`, `venue`), with `_en`/`_ne`/`_ko`
     * exposed as STORED generated columns derived from the JSON. See
     * HasTranslatableJson.
     *
     * @var array<int, string>
     */
    protected array $translatable = ['title', 'summary', 'body', 'venue'];

    /**
     * Bases whose required-locale (`en`) generated column is NOT NULL at the DB
     * level — `events.title_en` is NOT NULL (title is required).
     *
     * @var array<int, string>
     */
    protected array $translatableNotNull = ['title'];

    // Sub-Orgs SP1 Phase B (Task 14): resolves the 'events' sharing-policy
    // matrix in config('suborgs.sharing_defaults') via ContentSharingGate.
    protected string $subOrgModule = 'events';

    protected $fillable = [
        'title_en',
        'title_ne',
        'slug',
        'summary_en',
        'summary_ne',
        'body_en',
        'body_ne',
        'venue_en',
        'venue_ne',
        'venue_url',
        'starts_at',
        'ends_at',
        'registration_opens_at',
        'registration_closes_at',
        'capacity',
        'is_members_only',
        'is_featured',
        'hero_media_id',
        'publish_status',
        'published_at',
        'author_id',
        'sub_org_id',
        'share_scope',
        'share_targets',
    ];

    protected $casts = [
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'registration_opens_at' => 'datetime',
        'registration_closes_at' => 'datetime',
        'published_at' => 'datetime',
        'is_featured' => 'bool',
        'is_members_only' => 'bool',
        'capacity' => 'int',
    ];

    public function heroMedia(): BelongsTo
    {
        return $this->belongsTo(File::class, 'hero_media_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'author_id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(EventAttachment::class)->orderBy('order_index')->orderBy('id');
    }

    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(EventCategory::class, 'event_category_event')->withTimestamps();
    }

    public function registrations(): HasMany
    {
        return $this->hasMany(EventRegistration::class);
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query
            ->where('publish_status', 'published')
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now());
    }

    public function scopeUpcoming(Builder $query): Builder
    {
        return $query->where('starts_at', '>=', now());
    }

    public function scopePast(Builder $query): Builder
    {
        return $query->where('starts_at', '<', now());
    }

    public function scopeFeaturedFirst(Builder $query): Builder
    {
        return $query
            ->orderByDesc('is_featured')
            ->orderBy('starts_at')
            ->orderBy('id');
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

    public function localizedVenue(string $locale): ?string
    {
        return $this->localized('venue', $locale);
    }

    public function registeredCount(): int
    {
        return $this->registrations()->where('status', '!=', 'cancelled')->count();
    }

    public function hasCapacity(): bool
    {
        if ($this->capacity === null) {
            return true;
        }

        return $this->registeredCount() < $this->capacity;
    }

    public function isRegistrationOpen(): bool
    {
        if ($this->publish_status !== 'published') {
            return false;
        }

        $now = now();

        if ($this->registration_opens_at && $now->lt($this->registration_opens_at)) {
            return false;
        }

        if ($this->registration_closes_at && $now->gt($this->registration_closes_at)) {
            return false;
        }

        if ($this->starts_at->lt($now)) {
            return false;
        }

        return $this->hasCapacity();
    }
}
