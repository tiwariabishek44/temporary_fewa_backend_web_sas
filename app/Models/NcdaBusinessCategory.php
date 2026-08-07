<?php

namespace App\Models;

use App\Models\Concerns\GuardsSystemCategory;
use App\Support\I18n\HasTranslatableJson;
use Database\Factories\NcdaBusinessCategoryFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Reference category that NCDA listings can be tagged with for filtering
 * (fork of BusinessCategory).
 *
 * Flat list (no hierarchy). Slug is auto-generated from name_en via
 * App\Services\NcdaBusinessDirectory\SlugGenerator and is unique. is_active=false
 * hides the category from new submissions; existing listings keep their
 * category until edited.
 */
final class NcdaBusinessCategory extends Model
{
    /**
     * Medicine Catalog v2 §6.1: NCDA is the tenant that actually gets the trade
     * roles, and it runs THIS fork — so the four fixed roles (`is_system = true`,
     * undeletable) live in `ncda_business_categories`, not the generic table.
     */
    use GuardsSystemCategory;

    /** @use HasFactory<NcdaBusinessCategoryFactory> */
    use HasFactory;

    use HasTranslatableJson;

    protected $table = 'ncda_business_categories';

    /**
     * Layer B (dynamic i18n): translatable field-bases stored as canonical JSON
     * columns, exposed as `_en`/`_ne`/`_ko` STORED generated columns.
     *
     * @var array<int, string>
     */
    protected array $translatable = ['name'];

    /** `name` (name_en) was NOT NULL — require the `en` value at save time. */
    protected array $translatableNotNull = ['name'];

    /**
     * `is_system` is deliberately NOT mass-assignable — see BusinessCategory. It
     * guards deletion AND the slug freeze of the four fixed trade roles, so it is
     * written only by TradeCategoryService (via forceFill), never by a form.
     *
     * @var array<int, string>
     */
    protected $fillable = ['name_en', 'name_ne', 'slug', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'is_system' => 'boolean'];
    }

    /** @return HasMany<NcdaBusinessListing> */
    public function listings(): HasMany
    {
        return $this->hasMany(NcdaBusinessListing::class, 'category_id');
    }

    public function scopeActive(Builder $q): Builder
    {
        return $q->where('is_active', true);
    }
}
