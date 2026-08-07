<?php

namespace App\Models;

use App\Support\I18n\HasTranslatableJson;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class MemberCategory extends Model
{
    use HasFactory;
    use HasTranslatableJson;

    /**
     * Layer B (dynamic i18n): translatable field-base stored as a canonical JSON
     * column, exposed as `_en`/`_ne`/`_ko` STORED generated columns.
     *
     * @var array<int, string>
     */
    protected array $translatable = ['name'];

    /** `name` (name_en) was NOT NULL — require the `en` value at save time. */
    protected array $translatableNotNull = ['name'];

    /**
     * @var list<string>
     */
    protected $fillable = [
        'slug',
        'name_en',
        'name_ne',
        'order_index',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function membershipTypes(): BelongsToMany
    {
        return $this->belongsToMany(
            MembershipType::class,
            'member_category_membership_type'
        )->withTimestamps();
    }
}
