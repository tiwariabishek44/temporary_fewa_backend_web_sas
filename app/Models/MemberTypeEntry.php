<?php

namespace App\Models;

use App\Support\Cache\MemberTypeCache;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MemberTypeEntry extends Model
{
    public const STATUS_DRAFT = 'draft';

    public const STATUS_PUBLISHED = 'published';

    public const STATUS_ARCHIVED = 'archived';

    /** @var list<string> */
    protected $fillable = [
        'member_type_id',
        'values',
        'photo_path',
        'photo_file_id',
        'member_id',
        'order_index',
        'publish_status',
        'published_at',
        'is_active',
        'created_by',
        'updated_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'values' => 'array',
            'published_at' => 'datetime',
            'is_active' => 'bool',
            'order_index' => 'int',
        ];
    }

    public function memberType(): BelongsTo
    {
        return $this->belongsTo(MemberType::class);
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('publish_status', self::STATUS_PUBLISHED);
    }

    /**
     * Return the value for the given field slug, optionally for a specific locale.
     *
     * If the stored value is an array with locale keys (e.g. `['en' => ..., 'ne' => ...]`)
     * and `$locale` is provided, the locale-specific value is returned, falling back
     * to 'en' when the requested locale is absent.
     */
    public function valueFor(string $slug, ?string $locale = null): mixed
    {
        $value = $this->values[$slug] ?? null;

        if ($value === null) {
            return null;
        }

        if ($locale !== null && is_array($value) && array_key_exists('en', $value)) {
            return $value[$locale] ?? $value['en'] ?? null;
        }

        return $value;
    }

    protected static function booted(): void
    {
        $flush = static fn () => MemberTypeCache::flush();

        static::saved($flush);
        static::deleted($flush);
    }
}
