<?php

namespace App\Models;

use App\Support\I18n\HasTranslatableJson;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class EmergencyContact extends Model
{
    use HasFactory, HasTranslatableJson;

    /**
     * Layer B/C (dynamic i18n): the translatable `title` is stored as a canonical
     * JSON column; `title_en`/`title_ne`/`title_ko` are STORED generated columns.
     *
     * @var array<int, string>
     */
    protected array $translatable = ['title'];

    /**
     * Both `title_en` and `title_ne` were NOT NULL at the DB level. The trait
     * guards the required (`en`) locale; the `ne` value is guaranteed present by
     * the admin-form validation (`title_ne` is `required`).
     *
     * @var array<int, string>
     */
    protected array $translatableNotNull = ['title'];

    protected $fillable = [
        'title_en',
        'title_ne',
        'phone',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'bool',
        'sort_order' => 'int',
    ];

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function localizedTitle(string $locale): string
    {
        return $this->localized('title', $locale) ?? '';
    }
}
