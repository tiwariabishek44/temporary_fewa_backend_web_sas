<?php

namespace App\Models;

use App\Support\I18n\HasTranslatableJson;
use App\Support\Media\MediaCache;
use App\Support\SubOrgs\BelongsToSubOrg;
use App\Support\SubOrgs\SharesContent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MediaAlbum extends Model
{
    use BelongsToSubOrg;
    use HasFactory;
    use HasTranslatableJson;
    use SharesContent;

    /**
     * Layer B (dynamic i18n): translatable field-bases stored as canonical JSON
     * columns (`title`, `description`), with `_en`/`_ne`/`_ko` exposed as STORED
     * generated columns derived from the JSON. See HasTranslatableJson.
     *
     * @var array<int, string>
     */
    protected array $translatable = ['title', 'description'];

    /**
     * Bases whose required-locale (`en`) generated column is NOT NULL at the DB
     * level — `media_albums.title_en` is NOT NULL (title is required).
     *
     * @var array<int, string>
     */
    protected array $translatableNotNull = ['title'];

    // Sub-Orgs SP1 Phase B (Task 17): resolves the 'media_gallery'
    // sharing-policy matrix in config('suborgs.sharing_defaults') via
    // ContentSharingGate. MediaItem intentionally gets no own $subOrgModule
    // / sub_org_id -- it scopes through this album (see MediaItem docblock).
    protected string $subOrgModule = 'media_gallery';

    protected $fillable = [
        'title_en',
        'title_ne',
        'description_en',
        'description_ne',
        'publish_status',
        'published_at',
        'is_featured',
        'order_index',
        'cover_file_id',
        'created_by',
        'updated_by',
        'sub_org_id',
        'share_scope',
        'share_targets',
    ];

    protected $casts = [
        'published_at' => 'datetime',
        'is_featured' => 'bool',
    ];

    protected static function booted(): void
    {
        static::saved(function (): void {
            MediaCache::bust();
        });

        static::deleted(function (): void {
            MediaCache::bust();
        });
    }

    public function coverFile(): BelongsTo
    {
        return $this->belongsTo(File::class, 'cover_file_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'created_by');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'updated_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(MediaItem::class)->orderBy('order_index')->orderBy('id');
    }

    public function activeItems(): HasMany
    {
        return $this->hasMany(MediaItem::class)
            ->where('is_active', true)
            ->orderBy('order_index')
            ->orderBy('id');
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('publish_status', 'published');
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('order_index')->orderByDesc('published_at')->orderBy('id');
    }

    public function localizedTitle(string $locale): string
    {
        return $this->localized('title', $locale) ?? '';
    }

    public function localizedDescription(string $locale): ?string
    {
        return $this->localized('description', $locale);
    }
}
