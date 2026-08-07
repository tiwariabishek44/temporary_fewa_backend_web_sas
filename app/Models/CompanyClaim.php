<?php

namespace App\Models;

use App\Services\Medicines\MarketBusinessResolver;
use App\Support\Availability\BusinessRef;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Medicine Catalog v2 §6.3 — the IDENTITY claim: "this business IS Magnus Pharma".
 *
 * On approval, CompanyClaimService writes companies.business_listing_id +
 * business_listing_source, and the business gains the right to add/edit brands
 * under that company. At most ONE approved claim may exist per company — enforced
 * at the DB by a unique index over a generated column, not merely in the service.
 *
 * The business is referenced by the (business_listing_id, business_source) PAIR,
 * never by a bare id: NCDA runs the `ncda_business_listings` fork. Always
 * rehydrate via businessRef().
 */
class CompanyClaim extends Model
{
    /** @use HasFactory<\Database\Factories\CompanyClaimFactory> */
    use HasFactory;

    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_REVOKED = 'revoked';

    /** @var list<string> */
    public const ALL_STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_APPROVED,
        self::STATUS_REJECTED,
        self::STATUS_REVOKED,
    ];

    /**
     * `approved_company_id` is a VIRTUAL GENERATED column (the partial-unique
     * emulation that enforces "one approved business per company") — it must
     * never be mass-assigned or written, hence its absence here.
     */
    protected $fillable = [
        'company_id',
        'business_listing_id',
        'business_source',
        'user_id',
        'business_name',
        'status',
        'submitted_at',
        'approved_at',
        'approved_by',
        'rejected_at',
        'rejected_by',
        'reject_reason',
        'revoked_at',
        'revoked_by',
        'revoke_reason',
    ];

    protected function casts(): array
    {
        return [
            'submitted_at' => 'datetime',
            'approved_at' => 'datetime',
            'rejected_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The claiming business, resolved through the source adapter. Null when the
     * listing has since been deleted — callers must handle that, not assume.
     */
    public function businessRef(): ?BusinessRef
    {
        return app(MarketBusinessResolver::class)
            ->find($this->business_source, $this->business_listing_id);
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function isApproved(): bool
    {
        return $this->status === self::STATUS_APPROVED;
    }

    /** @param  Builder<$this>  $q */
    public function scopePending(Builder $q): Builder
    {
        return $q->where('status', self::STATUS_PENDING);
    }

    /** @param  Builder<$this>  $q */
    public function scopeApproved(Builder $q): Builder
    {
        return $q->where('status', self::STATUS_APPROVED);
    }

    /**
     * Scope to one business. Both halves of the pair are required — matching on
     * the id alone would cross the fork boundary and return another tenant
     * directory's rows.
     *
     * @param  Builder<$this>  $q
     */
    public function scopeForBusiness(Builder $q, int $businessId, string $source): Builder
    {
        return $q->where('business_listing_id', $businessId)
            ->where('business_source', $source);
    }
}
