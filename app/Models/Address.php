<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * One address, of one kind, belonging to one subject.
 *
 * The Nepal columns (province_id → district_id → local_level_id → ward) and the
 * international columns (administrative_area, locality, …) are both nullable and
 * mutually exclusive in practice: `country_code` decides which half is filled.
 *
 * @property string $kind
 * @property string $country_code
 * @property int|null $province_id
 * @property int|null $district_id
 * @property int|null $local_level_id
 * @property int|null $ward
 * @property string|null $administrative_area
 * @property string|null $locality
 * @property string|null $dependent_locality
 * @property string|null $postal_code
 * @property string|null $address_line1
 * @property string|null $address_line2
 * @property string|null $formatted
 */
class Address extends Model
{
    use HasFactory;

    public const KIND_PERMANENT = 'permanent';

    public const KIND_TEMPORARY = 'temporary';

    /** The `kind` enum, in the order a form collects them. */
    public const KINDS = [self::KIND_PERMANENT, self::KIND_TEMPORARY];

    public const NEPAL = 'NP';

    /** The Nepal-tier columns, outermost-in. */
    public const NEPAL_KEYS = ['province_id', 'district_id', 'local_level_id', 'ward'];

    /** The international-tier columns. */
    public const INTL_KEYS = [
        'administrative_area',
        'locality',
        'dependent_locality',
        'postal_code',
        'address_line1',
        'address_line2',
    ];

    protected $fillable = [
        'kind',
        'country_code',
        'province_id',
        'district_id',
        'local_level_id',
        'ward',
        'administrative_area',
        'locality',
        'dependent_locality',
        'postal_code',
        'address_line1',
        'address_line2',
        'formatted',
    ];

    protected $casts = [
        'province_id' => 'integer',
        'district_id' => 'integer',
        'local_level_id' => 'integer',
        'ward' => 'integer',
    ];

    public function addressable(): MorphTo
    {
        return $this->morphTo();
    }

    public function province(): BelongsTo
    {
        return $this->belongsTo(Province::class);
    }

    public function district(): BelongsTo
    {
        return $this->belongsTo(District::class);
    }

    public function localLevel(): BelongsTo
    {
        return $this->belongsTo(LocalLevel::class);
    }

    public function isNepal(): bool
    {
        return strtoupper((string) $this->country_code) === self::NEPAL;
    }

    public function isPermanent(): bool
    {
        return $this->kind === self::KIND_PERMANENT;
    }

    /**
     * True when the row carries a country and nothing else — the shape the
     * Rolpali backfill produces from unparsed free text, and the shape an
     * admin should be prompted to upgrade on next edit.
     */
    public function isStructured(): bool
    {
        return $this->isNepal()
            ? $this->province_id !== null
            : ($this->administrative_area !== null || $this->locality !== null);
    }

    /** @param  Builder<Address>  $query */
    public function scopeKind(Builder $query, string $kind): void
    {
        $query->where('kind', $kind);
    }

    /** Uppercase on the way in, so 'np' and 'NP' can never both exist. */
    public function setCountryCodeAttribute(?string $value): void
    {
        $this->attributes['country_code'] = $value === null ? null : strtoupper(trim($value));
    }
}
