<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Plan extends Model
{
    use HasFactory;

    protected $connection = 'central';

    protected $table = 'plans';

    protected $fillable = [
        'name',
        'slug',
        'description',
        'price_monthly',
        'price_yearly',
        'currency',
        'max_members',
        'max_admins',
        'max_storage_gb',
        'sms_quota_monthly',
        'ai_calls_monthly',
        'included_modules',
        'sms_overage_rate',
        'ai_overage_rate',
        'storage_overage_rate',
        'is_active',
        'is_featured',
        'is_trial_default',
        'is_public',
        'public_sort_order',
        'marketing_features_en',
        'marketing_features_ne',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'price_monthly' => 'decimal:2',
            'price_yearly' => 'decimal:2',
            'sms_overage_rate' => 'decimal:2',
            'ai_overage_rate' => 'decimal:2',
            'storage_overage_rate' => 'decimal:2',
            'included_modules' => 'array',
            'marketing_features_en' => 'array',
            'marketing_features_ne' => 'array',
            'is_active' => 'boolean',
            'is_featured' => 'boolean',
            'is_trial_default' => 'boolean',
            'is_public' => 'boolean',
            'max_members' => 'integer',
            'max_admins' => 'integer',
            'max_storage_gb' => 'integer',
            'sms_quota_monthly' => 'integer',
            'ai_calls_monthly' => 'integer',
            'sort_order' => 'integer',
            'public_sort_order' => 'integer',
        ];
    }

    public function scopePublic(Builder $query): Builder
    {
        return $query
            ->where('is_active', true)
            ->where('is_public', true)
            ->orderBy('public_sort_order')
            ->orderBy('price_monthly');
    }

    /**
     * @return array<int, string>
     */
    public function marketingFeaturesFor(string $locale): array
    {
        $key = $locale === 'ne' ? 'marketing_features_ne' : 'marketing_features_en';
        $features = $this->{$key};

        if (! is_array($features)) {
            return [];
        }

        return array_values(array_filter(array_map(
            fn ($v) => is_string($v) ? trim($v) : null,
            $features,
        )));
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(TenantSubscription::class);
    }

    public function priceFor(string $cycle): float
    {
        return $cycle === 'yearly'
            ? (float) ($this->price_yearly ?? $this->price_monthly * 12)
            : (float) $this->price_monthly;
    }

    /**
     * The plan attached to brand-new tenants as their trial subscription.
     * Returns null if no plan is flagged as trial-default — caller should treat
     * that as "no auto-trial; superadmin assigns manually".
     */
    public static function trialDefault(): ?self
    {
        return static::query()
            ->where('is_trial_default', true)
            ->where('is_active', true)
            ->first();
    }
}
