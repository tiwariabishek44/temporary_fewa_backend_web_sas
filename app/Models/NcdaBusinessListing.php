<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Member-self-listed business in the NCDA directory (fork of BusinessListing).
 *
 * Submission flow: pending (member submits) -> active (admin approves) /
 * rejected (admin rejects) / unlisted (admin unlists). Member-edits on an
 * active listing auto-publish (audit-logged).
 */
class NcdaBusinessListing extends Model
{
    /** @use HasFactory<\Database\Factories\NcdaBusinessListingFactory> */
    use HasFactory;

    protected $table = 'ncda_business_listings';

    public const STATUS_PENDING = 'pending';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_UNLISTED = 'unlisted';

    /** @var list<string> */
    public const ALL_STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_ACTIVE,
        self::STATUS_REJECTED,
        self::STATUS_UNLISTED,
    ];

    protected $fillable = [
        'user_id',
        'business_name',
        'slug',
        'phone_primary',
        'province_id',
        'district_id',
        'local_level_id',
        'category_id',
        'gps_lat',
        'gps_lng',
        'banner_path',
        'profile_image_path',
        'status',
        'submitted_at',
        'approved_at',
        'approved_by',
        'rejected_at',
        'rejected_by',
        'reject_reason',
        'unlisted_at',
        'unlisted_by',
        'unlist_reason',
    ];

    protected function casts(): array
    {
        return [
            'submitted_at' => 'datetime',
            'approved_at' => 'datetime',
            'rejected_at' => 'datetime',
            'unlisted_at' => 'datetime',
            'gps_lat' => 'decimal:7',
            'gps_lng' => 'decimal:7',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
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

    public function category(): BelongsTo
    {
        return $this->belongsTo(NcdaBusinessCategory::class);
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'approved_by');
    }

    public function rejectedBy(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'rejected_by');
    }

    public function unlistedBy(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'unlisted_by');
    }

    public function fieldValues(): HasMany
    {
        return $this->hasMany(NcdaBusinessListingFieldValue::class, 'listing_id');
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(NcdaBusinessDirectoryAuditLog::class, 'listing_id');
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function isRejected(): bool
    {
        return $this->status === self::STATUS_REJECTED;
    }

    public function isUnlisted(): bool
    {
        return $this->status === self::STATUS_UNLISTED;
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PENDING);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }
}
