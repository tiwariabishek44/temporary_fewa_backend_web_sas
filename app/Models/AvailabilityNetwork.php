<?php

namespace App\Models;

use App\Support\I18n\HasTranslatableJson;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class AvailabilityNetwork extends Model
{
    use HasFactory;
    use HasTranslatableJson;
    use SoftDeletes;

    public const STATUSES = ['draft', 'published', 'closed'];

    /**
     * Layer B (dynamic i18n): translatable field-bases stored as canonical JSON
     * columns, with `_en`/`_ne`/`_ko` exposed as STORED generated columns.
     *
     * @var array<int, string>
     */
    protected array $translatable = ['title', 'description'];

    /**
     * `title_en` is NOT NULL at the DB level.
     *
     * @var array<int, string>
     */
    protected array $translatableNotNull = ['title'];

    /**
     * Explicit allow-list (replaces the former `$guarded = ['id']`): the
     * `HasTranslatableJson` trait merges the JSON bases into `$fillable`, which
     * flips a `$guarded` model into allow-list mode — so every mass-assignable
     * column must be enumerated here.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'slug',
        'status',
        'business_source',
        'banner_file_id',
        'settings',
        'created_by',
        'title', 'title_en', 'title_ne', 'title_ko',
        'description', 'description_en', 'description_ne', 'description_ko',
    ];

    protected $casts = [
        'settings' => 'array',
        'banner_file_id' => 'integer',
        'created_by' => 'integer',
    ];

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function fields(): HasMany
    {
        return $this->hasMany(AvailabilityNetworkField::class, 'network_id')->orderBy('sort_order');
    }

    public function submissions(): HasMany
    {
        return $this->hasMany(AvailabilitySubmission::class, 'network_id');
    }

    /** Optional cover/banner image, stored as a File on the public disk. */
    public function banner(): BelongsTo
    {
        return $this->belongsTo(File::class, 'banner_file_id');
    }

    public function title(string $locale): string
    {
        return $this->localized('title', $locale) ?? '';
    }

    /** Slug helper mirroring FormBuilder::uniqueSlug — Str::slug + incrementing -N, checks soft-deleted rows. */
    public static function uniqueSlug(string $base, ?int $ignoreId = null): string
    {
        $slug = Str::slug($base) ?: 'network';
        $candidate = $slug;
        $n = 1;

        while (static::withTrashed()
            ->where('slug', $candidate)
            ->when($ignoreId !== null, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists()
        ) {
            $n++;
            $candidate = "{$slug}-{$n}";
        }

        return $candidate;
    }
}
