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

class PressRelease extends Model
{
    use BelongsToSubOrg;
    use HasFactory;
    use HasTranslatableJson;
    use SharesContent;

    /**
     * Layer B (dynamic i18n): translatable field-bases stored as canonical JSON
     * columns (`title`, `summary`, `body`, `source_organization`), with
     * `_en`/`_ne`/`_ko` exposed as STORED generated columns derived from the
     * JSON. See HasTranslatableJson.
     *
     * @var array<int, string>
     */
    protected array $translatable = ['title', 'summary', 'body', 'source_organization'];

    /**
     * Bases whose required-locale (`en`) generated column is NOT NULL at the DB
     * level — `press_releases.title_en` is NOT NULL (title is required).
     *
     * @var array<int, string>
     */
    protected array $translatableNotNull = ['title'];

    // Sub-Orgs SP1 Phase B (Task 15): resolves the 'press_releases'
    // sharing-policy matrix in config('suborgs.sharing_defaults') via
    // ContentSharingGate.
    protected string $subOrgModule = 'press_releases';

    protected $fillable = [
        'title_en',
        'title_ne',
        'summary_en',
        'summary_ne',
        'body_en',
        'body_ne',
        'slug',
        'hero_media_id',
        'source_organization_en',
        'source_organization_ne',
        'contact_name',
        'contact_email',
        'contact_phone',
        'official_document_id',
        'publish_status',
        'is_featured',
        'published_at',
        'author_id',
        'sub_org_id',
        'share_scope',
        'share_targets',
    ];

    protected $casts = [
        'published_at' => 'datetime',
        'is_featured' => 'bool',
    ];

    public function heroMedia(): BelongsTo
    {
        return $this->belongsTo(File::class, 'hero_media_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'author_id');
    }

    public function officialDocument(): BelongsTo
    {
        return $this->belongsTo(File::class, 'official_document_id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(PressReleaseAttachment::class)->orderBy('order_index')->orderBy('id');
    }

    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(PressReleaseCategory::class, 'pr_category_pr')->withTimestamps();
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query
            ->where('publish_status', 'published')
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now());
    }

    public function scopeFeaturedFirst(Builder $query): Builder
    {
        return $query
            ->orderByDesc('is_featured')
            ->orderByDesc('published_at')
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

    public function localizedSourceOrganization(string $locale): ?string
    {
        return $this->localized('source_organization', $locale);
    }
}
