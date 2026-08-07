<?php

namespace App\Models;

use App\Support\Cache\MemberTypeCache;
use App\Support\I18n\HasTranslatableJson;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MemberType extends Model
{
    use HasTranslatableJson;

    /** field-bases stored as canonical JSON, exposed as _en/_ne/_ko generated cols */
    protected array $translatable = ['name', 'description'];

    /** bases whose required-locale (en) generated column is NOT NULL at the DB */
    protected array $translatableNotNull = ['name'];

    public const MODE_CURATED = 'curated';

    public const MODE_REGISTRATION = 'registration';

    /** @var list<string> */
    public const ICONS = [
        'users',
        'star',
        'shield',
        'award',
        'briefcase',
        'heart',
        'flag',
        'book',
    ];

    /** @var list<string> */
    public const COLORS = [
        'brand-primary',
        'brand-secondary',
        'brand-accent',
        'brand-neutral',
    ];

    /** @var list<string> */
    protected $fillable = [
        'slug',
        'name_en',
        'name_ne',
        'mode',
        'membership_type_id',
        'icon',
        'color_token',
        'order_index',
        'is_active',
        'public_visible',
        'registration_open',
        'description_en',
        'description_ne',
        'field_schema',
        'created_by',
        'updated_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'field_schema' => 'array',
            'is_active' => 'bool',
            'public_visible' => 'bool',
            'registration_open' => 'bool',
            'order_index' => 'int',
            'membership_type_id' => 'int',
        ];
    }

    public function membershipType(): BelongsTo
    {
        return $this->belongsTo(MembershipType::class);
    }

    public function entries(): HasMany
    {
        return $this->hasMany(MemberTypeEntry::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopePublic(Builder $query): Builder
    {
        return $query->where('is_active', true)->where('public_visible', true);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('order_index')->orderBy('id');
    }

    public function scopeCurated(Builder $query): Builder
    {
        return $query->where('mode', self::MODE_CURATED);
    }

    public function scopeRegistration(Builder $query): Builder
    {
        return $query->where('mode', self::MODE_REGISTRATION);
    }

    protected static function booted(): void
    {
        $flush = static fn () => MemberTypeCache::flush();

        static::saved($flush);
        static::deleted($flush);
    }
}
