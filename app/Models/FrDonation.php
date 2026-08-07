<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FrDonation extends Model
{
    public const STATUS_PENDING_PAYMENT = 'pending_payment';

    public const STATUS_PENDING_REVIEW = 'pending_review';

    public const STATUS_CONFIRMED = 'confirmed';

    public const STATUS_FAILED = 'failed';

    public const STATUS_REFUNDED = 'refunded';

    protected $table = 'fr_donations';

    protected $fillable = [
        'fr_campaign_id',
        'fr_campaign_tier_id',
        'user_id',
        'donor_name',
        'donor_email',
        'donor_phone',
        'amount_npr',
        'message',
        'is_anonymous',
        'status',
        'reference_no',
    ];

    protected $casts = [
        'amount_npr' => 'decimal:2',
        'is_anonymous' => 'boolean',
    ];

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(FrCampaign::class, 'fr_campaign_id');
    }

    public function tier(): BelongsTo
    {
        return $this->belongsTo(FrCampaignTier::class, 'fr_campaign_tier_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(FrPayment::class, 'fr_donation_id');
    }

    public function isGuest(): bool
    {
        return $this->user_id === null;
    }

    public function displayDonorName(): string
    {
        if ($this->is_anonymous) {
            return 'Anonymous';
        }

        if ($this->donor_name) {
            return $this->donor_name;
        }

        if ($this->user) {
            return $this->user->name ?? 'Donor';
        }

        return 'Donor';
    }

    public static function generateReferenceNo(): string
    {
        $prefix = 'FR-'.now()->format('Ymd').'-';

        $latest = static::where('reference_no', 'like', $prefix.'%')
            ->orderByDesc('id')
            ->value('reference_no');

        if ($latest) {
            $sequence = (int) substr($latest, -4) + 1;
        } else {
            $sequence = 1;
        }

        return $prefix.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
    }
}
