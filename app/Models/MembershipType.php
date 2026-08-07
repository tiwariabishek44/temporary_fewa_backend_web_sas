<?php

namespace App\Models;

use App\Services\Membership\CatalogService;
use App\Support\I18n\HasTranslatableJson;
use App\Support\Settings\Settings;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MembershipType extends Model
{
    use HasFactory;
    use HasTranslatableJson;

    /** field-bases stored as canonical JSON, exposed as _en/_ne/_ko generated cols */
    protected array $translatable = ['name', 'description'];

    /** bases whose required-locale (en) generated column is NOT NULL at the DB */
    protected array $translatableNotNull = ['name'];

    /**
     * @var list<string>
     */
    protected $fillable = [
        'code_numeric',
        'name_en',
        'name_ne',
        'default_renewal_charge',
        'registration_fee',
        'period_months',
        'order_index',
        'description_en',
        'description_ne',
        'is_active',
        'is_lifetime',
        'payment_mode',
        'auto_approve',
        'auto_renew_free',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'is_lifetime' => 'boolean',
            'auto_approve' => 'boolean',
            'auto_renew_free' => 'boolean',
            'default_renewal_charge' => 'decimal:2',
            'registration_fee' => 'decimal:2',
            'period_months' => 'integer',
        ];
    }

    /**
     * The amount a brand-new member pays for their FIRST term.
     *
     * The registration fee REPLACES the first renewal fee (it does not stack).
     * When a type has no explicit registration_fee configured (e.g. a legacy row
     * before the backfill, or one minted without the field), we fall back to the
     * renewal charge so a new join is never silently free.
     */
    public function registrationFee(): float
    {
        if ($this->registration_fee !== null) {
            return (float) $this->registration_fee;
        }

        return (float) $this->default_renewal_charge;
    }

    /**
     * Determine whether this membership type requires payment.
     */
    public function requiresPayment(): bool
    {
        // Global toggle: payments module disabled = never require payment
        if (! Settings::isModuleEnabled('payments')) {
            return false;
        }

        if ($this->payment_mode === 'free') {
            return false;
        }

        // 'paid' — always requires payment
        return (float) $this->default_renewal_charge > 0;
    }

    public function isFree(): bool
    {
        return (float) $this->default_renewal_charge === 0.0 || $this->payment_mode === 'free';
    }

    public function getCodeAttribute(): ?string
    {
        return $this->code_numeric;
    }

    public function setCodeAttribute(?string $value): void
    {
        $this->code_numeric = $value;
    }

    public function scopeOrdered($query)
    {
        return $query->orderBy('order_index')->orderBy('name_en');
    }

    public function members(): HasMany
    {
        return $this->hasMany(Member::class);
    }

    public function membershipRequests(): HasMany
    {
        return $this->hasMany(MembershipRequest::class);
    }

    public function memberCategories(): BelongsToMany
    {
        return $this->belongsToMany(
            MemberCategory::class,
            'member_category_membership_type'
        )->withTimestamps();
    }

    protected static function booted(): void
    {
        $flush = static fn () => CatalogService::flushCache();

        static::saved($flush);
        static::deleted($flush);
    }
}
