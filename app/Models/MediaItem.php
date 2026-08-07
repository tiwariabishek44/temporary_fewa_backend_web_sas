<?php

namespace App\Models;

use App\Support\I18n\HasTranslatableJson;
use App\Support\Media\MediaCache;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Sub-Orgs SP1 Phase B (Task 17): deliberately has NO own sub_org_id /
 * BelongsToSubOrg -- a suborg's photos are reachable only by first loading
 * their owning `MediaAlbum` (already gated by BelongsToSubOrg), matching
 * `EventAttachment`'s treatment under `Event`. Do not add scoping here; a
 * leak would only be possible if the ALBUM-level gate is bypassed, which is
 * covered by MediaAlbumSubOrgScopingTest's API-level leak test.
 */
class MediaItem extends Model
{
    use HasFactory;
    use HasTranslatableJson;

    /**
     * Layer B (dynamic i18n): translatable field-bases stored as canonical JSON
     * columns (`title`, `caption`), with `_en`/`_ne`/`_ko` exposed as STORED
     * generated columns derived from the JSON — mirroring the parent MediaAlbum.
     * Neither base is NOT NULL. KO is materialised at the DB level but not
     * authored via the admin (the AlbumForm item modal is EN/NE only — see that
     * form's docblock: "MediaItem captions are out of scope" for KO input).
     *
     * @var array<int, string>
     */
    protected array $translatable = ['title', 'caption'];

    protected $fillable = [
        'media_album_id',
        'file_id',
        'title_en',
        'title_ne',
        'caption_en',
        'caption_ne',
        'order_index',
        'is_active',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'is_active' => 'bool',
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

    public function album(): BelongsTo
    {
        return $this->belongsTo(MediaAlbum::class, 'media_album_id');
    }

    public function file(): BelongsTo
    {
        return $this->belongsTo(File::class);
    }

    public function localizedTitle(string $locale): ?string
    {
        return $this->localized('title', $locale);
    }

    public function localizedCaption(string $locale): ?string
    {
        return $this->localized('caption', $locale);
    }
}
