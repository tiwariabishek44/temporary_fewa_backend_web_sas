<?php

namespace App\Models;

use App\Support\I18n\HasTranslatableJson;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DocumentType extends Model
{
    use HasFactory;
    use HasTranslatableJson;

    /**
     * Layer B (dynamic i18n): translatable field-bases stored as canonical JSON
     * columns, exposed as `_en`/`_ne`/`_ko` STORED generated columns.
     *
     * @var array<int, string>
     */
    protected array $translatable = ['name', 'description'];

    /** `name` (name_en) was NOT NULL — require the `en` value at save time. */
    protected array $translatableNotNull = ['name'];

    protected $fillable = [
        'code',
        'name_en',
        'name_ne',
        'description_en',
        'description_ne',
        'allowed_mime',
        'max_size_kb',
        'order_index',
        'for_membership_type_ids',
        'is_active',
    ];

    protected $casts = [
        'allowed_mime' => 'array',
        'for_membership_type_ids' => 'array',
        'is_active' => 'boolean',
    ];

    public function getKeyAttribute(): ?string
    {
        return $this->attributes['code'] ?? null;
    }

    public function membershipRequestDocuments(): HasMany
    {
        return $this->hasMany(MembershipRequestDocument::class);
    }

    public function appliesTo(int $membershipTypeId): bool
    {
        $ids = $this->for_membership_type_ids ?? [];

        return in_array($membershipTypeId, array_map('intval', $ids), true);
    }

    public function scopeForMembershipType(Builder $query, int $membershipTypeId): Builder
    {
        return $query->whereJsonContains('for_membership_type_ids', $membershipTypeId);
    }
}
