<?php

namespace App\Models;

use App\Support\I18n\HasTranslatableJson;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class SavingScheme extends Model
{
    use HasFactory, HasTranslatableJson, SoftDeletes;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_CLOSED = 'closed';

    /**
     * Layer B (dynamic i18n): translatable field-bases stored as canonical JSON
     * columns, with `_en`/`_ne`/`_ko` exposed as STORED generated columns.
     *
     * @var array<int, string>
     */
    protected array $translatable = ['name', 'deposit_terms', 'description'];

    /**
     * `saving_schemes.name_en` (and `name_ne`) are NOT NULL at the DB level.
     * The trait guards the required (`en`) locale; the `ne` value is guaranteed
     * present by the admin-form validation (`name_ne` is `required`).
     *
     * @var array<int, string>
     */
    protected array $translatableNotNull = ['name'];

    protected $fillable = [
        'saving_scheme_category_id',
        'name_en', 'name_ne',
        'interest_rate',
        'deposit_terms_en', 'deposit_terms_ne',
        'description_en', 'description_ne',
        'status', 'is_published', 'published_at', 'sort_order',
        'created_by_admin_id',
    ];

    protected $casts = [
        'interest_rate' => 'decimal:2',
        'is_published' => 'boolean',
        'published_at' => 'datetime',
        'sort_order' => 'integer',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(SavingSchemeCategory::class, 'saving_scheme_category_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'created_by_admin_id');
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('is_published', true);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    public function scopePublicVisible(Builder $query): Builder
    {
        return $query->published()->active();
    }

    public function scopeByCategory(Builder $query, int $categoryId): Builder
    {
        return $query->where('saving_scheme_category_id', $categoryId);
    }

    public function scopeSearch(Builder $query, string $term): Builder
    {
        $term = trim($term);
        if ($term === '') {
            return $query;
        }

        return $query->whereRaw("CONCAT(COALESCE(name_en,''), ' ', COALESCE(name_ne,'')) LIKE ?", ["%{$term}%"]);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderByDesc('id');
    }

    /**
     * Keep published_at in sync with the is_published flag.
     * Call before save when the publish toggle changes.
     */
    public function syncPublishState(): void
    {
        if ($this->is_published && $this->published_at === null) {
            $this->published_at = now();
        }
        if (! $this->is_published) {
            $this->published_at = null;
        }
    }
}
