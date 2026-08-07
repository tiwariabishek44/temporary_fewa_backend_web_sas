<?php

namespace App\Models;

use App\Services\Medicines\MarketBusinessResolver;
use App\Support\Availability\BusinessRef;
use Database\Factories\MedicineClaimFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Medicine Catalog v2 §6.3 — the SUPPLY claim: "this business SELLS Lukast 4mg".
 *
 * Distinct verb from CompanyClaim (identity). An approved claim makes the
 * business appear as a supplier of that brand and may carry its own rate.
 * Moderation is Settings-driven per business category (§7.2) — see
 * CapabilityResolver::moderationFor().
 *
 * The business is referenced by the (business_listing_id, business_source) PAIR,
 * never a bare id: NCDA runs the `ncda_business_listings` fork.
 */
class MedicineClaim extends Model
{
    /** @use HasFactory<MedicineClaimFactory> */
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

    protected $fillable = [
        'medicine_id',
        'business_listing_id',
        'business_source',
        'user_id',
        'business_name',
        'is_available',
        'own_price_npr',
        'own_price_tier_id',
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
            'is_available' => 'boolean',
            'own_price_npr' => 'decimal:2',
            'submitted_at' => 'datetime',
            'approved_at' => 'datetime',
            'rejected_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Medicine, $this> */
    public function medicine(): BelongsTo
    {
        return $this->belongsTo(Medicine::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The tier the supplier's OWN rate is quoted at (§6.3, optional).
     *
     * The FK column landed in Wave 1 (2026_07_14_160600) with no relation to read
     * it back, so every caller that wanted the tier's key/label had to join by
     * hand. Named `ownPriceTier`, not `tier`, because a claim's tier is the
     * supplier's quote — NOT the brand's MRP/retail ladder, which hangs off
     * MedicinePrice. Null when the supplier quoted no rate.
     *
     * @return BelongsTo<PriceTier, $this>
     */
    public function ownPriceTier(): BelongsTo
    {
        return $this->belongsTo(PriceTier::class, 'own_price_tier_id');
    }

    /**
     * The claiming business, resolved through the source adapter. Null when the
     * listing has since been deleted.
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
     * The public "who stocks this?" query: approved AND currently in stock.
     * A claim that is approved but flagged unavailable stays in the supplier's
     * own list and out of the public supplier list.
     *
     * @param  Builder<$this>  $q
     */
    public function scopeStocking(Builder $q): Builder
    {
        return $q->where('status', self::STATUS_APPROVED)->where('is_available', true);
    }

    /**
     * Scope to one business. Both halves of the pair are required — matching on
     * the id alone would cross the fork boundary.
     *
     * @param  Builder<$this>  $q
     */
    public function scopeForBusiness(Builder $q, int $businessId, string $source): Builder
    {
        return $q->where('business_listing_id', $businessId)
            ->where('business_source', $source);
    }
}
