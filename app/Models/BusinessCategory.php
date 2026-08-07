<?php

namespace App\Models;

use App\Models\Concerns\GuardsSystemCategory;
use App\Support\I18n\HasTranslatableJson;
use Database\Factories\BusinessCategoryFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Reference category that listings can be tagged with for filtering.
 *
 * Flat list (no hierarchy). Slug is auto-generated from name_en via
 * App\Services\BusinessDirectory\SlugGenerator and is unique. is_active=false
 * hides the category from new submissions; existing listings keep their
 * category until edited.
 */
final class BusinessCategory extends Model
{
    /**
     * Medicine Catalog v2 §6.1: a business category doubles as a TRADE ROLE. The
     * four fixed roles carry `is_system = true` and are undeletable (guard in the
     * trait). Trade-role rows are seeded ONLY for tenants that install the
     * `medicines` module, so directories on other tenants are unaffected.
     */
    use GuardsSystemCategory;

    /** @use HasFactory<BusinessCategoryFactory> */
    use HasFactory;

    use HasTranslatableJson;

    /**
     * Layer B (dynamic i18n): `name` is stored as a canonical JSON column with
     * `name_en`/`name_ne`/`name_ko` exposed as STORED generated columns. Both
     * `name_en` AND `name_ne` are NOT NULL at the DB for this table (see the
     * conversion migration), so the form requires both.
     *
     * @var array<int, string>
     */
    protected array $translatable = ['name'];

    /**
     * `business_categories.name_en` is NOT NULL. (The trait's save-time guard
     * only enforces the required `en` locale; the DB enforces `name_ne` NOT NULL
     * independently.)
     *
     * @var array<int, string>
     */
    protected array $translatableNotNull = ['name'];

    /**
     * `is_system` is deliberately NOT mass-assignable. It is the ONLY backstop on
     * deleting a fixed trade role and on freezing its slug, so a single stray
     * `update(['is_system' => false])` anywhere would disarm both guards at once.
     * The one legitimate writer is TradeCategoryService, which forceFill()s it.
     *
     * @var array<int, string>
     */
    protected $fillable = ['name_en', 'name_ne', 'slug', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'is_system' => 'boolean'];
    }

    /** @return HasMany<BusinessListing> */
    public function listings(): HasMany
    {
        return $this->hasMany(BusinessListing::class, 'category_id');
    }

    public function scopeActive(Builder $q): Builder
    {
        return $q->where('is_active', true);
    }
}
