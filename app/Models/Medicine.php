<?php

namespace App\Models;

use App\Support\Availability\BusinessRef;
use App\Support\Availability\BusinessSourceResolver;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A BRAND — a finished, marketed product: name + strength + one company, with
 * per-tier prices in `medicine_prices`.
 *
 * The table is called `medicines` for history, but throughout the Medicine
 * Catalog v2 spec "brand" means a row here.
 *
 * Contributable + moderated as of 2026-07-14: members submit brands under a
 * generic, admins approve. `status` drives visibility, `source` records
 * provenance, and the moderation columns mirror BusinessListing's.
 */
class Medicine extends Model
{
    /** @use HasFactory<\Database\Factories\MedicineFactory> */
    use HasFactory;

    use SoftDeletes;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_PENDING = 'pending';

    public const STATUS_PUBLISHED = 'published';

    public const STATUS_REJECTED = 'rejected';

    /** @var list<string> */
    public const ALL_STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_PENDING,
        self::STATUS_PUBLISHED,
        self::STATUS_REJECTED,
    ];

    public const SOURCE_SEED = 'seed';

    public const SOURCE_ADMIN = 'admin';

    public const SOURCE_MEMBER = 'member';

    /** @var list<string> */
    public const ALL_SOURCES = [self::SOURCE_SEED, self::SOURCE_ADMIN, self::SOURCE_MEMBER];

    protected $fillable = [
        'name', 'slug', 'strength', 'description',
        'company_id', 'generic_id',
        'is_active', 'sort_order',
        'status', 'source', 'created_by_business_id', 'created_by_business_source',
        'submitted_at', 'approved_at', 'approved_by',
        'rejected_at', 'rejected_by', 'reject_reason',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'sort_order' => 'integer',
            'submitted_at' => 'datetime',
            'approved_at' => 'datetime',
            'rejected_at' => 'datetime',
        ];
    }

    /**
     * A medicine is "complete" once every field beyond the quick-add basics
     * (name + company) is filled. Incomplete records are drafts that must not
     * be activated/published. Derived — no column needed.
     *
     * `form_id` / `pack_size_id` used to be half of this check; they retired
     * into `medicine_prices` (unit_id + qty), leaving strength + generic.
     *
     * Deliberately does NOT require a price row. Prices are optional for an
     * admin-entered brand — the compulsory-MRP rule applies to MEMBER
     * submissions only (§5.4) and is enforced in MedicineSubmissionService.
     * Checking `prices()->exists()` here would also fire one query per row in
     * the admin list, which renders this on every line.
     */
    public function isComplete(): bool
    {
        return filled($this->strength)
            && filled($this->generic_id);
    }

    public function isDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function isPublished(): bool
    {
        return $this->status === self::STATUS_PUBLISHED;
    }

    public function isRejected(): bool
    {
        return $this->status === self::STATUS_REJECTED;
    }

    /** Contributed by a business rather than entered by an admin. */
    public function isMemberContributed(): bool
    {
        return $this->source === self::SOURCE_MEMBER;
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** @return BelongsTo<Generic, $this> */
    public function generic(): BelongsTo
    {
        return $this->belongsTo(Generic::class);
    }

    /** @return HasMany<MedicinePrice, $this> */
    public function prices(): HasMany
    {
        return $this->hasMany(MedicinePrice::class);
    }

    /** @return BelongsTo<AdminUser, $this> */
    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'approved_by');
    }

    /** @return BelongsTo<AdminUser, $this> */
    public function rejectedBy(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'rejected_by');
    }

    /**
     * The MRP price row — the one tier that is compulsory on member submission.
     * Reads from the already-loaded `prices` relation when possible so a list
     * view that eager-loaded `prices.tier` does not fire N+1 queries.
     */
    public function mrpPrice(): ?MedicinePrice
    {
        if ($this->relationLoaded('prices')) {
            return $this->prices
                ->first(fn (MedicinePrice $price) => $price->tier?->key === PriceTier::KEY_MRP);
        }

        return $this->prices()->forTierKey(PriceTier::KEY_MRP)->first();
    }

    /**
     * The contributing business, resolved across the business-directory fork
     * (NCDA runs `ncda_business_listings`, everyone else `business_listings`).
     * NULL for admin-entered brands.
     */
    public function contributingBusiness(): ?BusinessRef
    {
        if ($this->created_by_business_id === null || $this->created_by_business_source === null) {
            return null;
        }

        return app(BusinessSourceResolver::class)
            ->for($this->created_by_business_source)
            ->find((int) $this->created_by_business_id);
    }

    /**
     * The public/API read scope. Anything that is NOT published — drafts, items
     * awaiting moderation, rejected submissions — must never leak to the public
     * site or the API.
     */
    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PUBLISHED)->where('is_active', true);
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PENDING);
    }

    public function scopeForStatus(Builder $query, string $status): Builder
    {
        return $query->where('status', $status);
    }
}
