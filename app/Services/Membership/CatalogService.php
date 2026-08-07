<?php

namespace App\Services\Membership;

use App\Models\MembershipType;
use App\Support\Cache\TenantCache;
use App\Support\Settings\Settings;
use Illuminate\Support\Collection;

class CatalogService
{
    public const ACTIVE_TYPES_CACHE_KEY = 'membership.catalog.active-types';

    /**
     * @return Collection<int, MembershipType>
     */
    public function activeTypes(): Collection
    {
        return TenantCache::remember(
            self::ACTIVE_TYPES_CACHE_KEY,
            now()->addMinutes(10),
            fn () => MembershipType::query()
                ->where('is_active', true)
                ->where('code_numeric', '!=', '_DF_') // Exclude hidden default type
                ->orderBy('order_index')
                ->orderBy('id')
                ->get()
        );
    }

    public static function flushCache(): void
    {
        TenantCache::forget(self::ACTIVE_TYPES_CACHE_KEY);
    }

    public function transformType(MembershipType $type, string $locale): array
    {
        return [
            'id' => $type->id,
            'code' => $type->code_numeric,
            'name' => $locale === 'ne' && $type->name_ne ? $type->name_ne : $type->name_en,
            'name_en' => $type->name_en,
            'name_ne' => $type->name_ne,
            'description' => $locale === 'ne' && $type->description_ne ? $type->description_ne : $type->description_en,
            'description_en' => $type->description_en,
            'description_ne' => $type->description_ne,
            'order_index' => $type->order_index,
            // amount_npr = the RENEWAL fee (unchanged legacy field). registration_fee
            // is the new-member first-term price (replaces the first renewal fee);
            // renewal_fee is an explicit alias of default_renewal_charge for clarity.
            'amount_npr' => $type->default_renewal_charge ? (float) $type->default_renewal_charge : null,
            'registration_fee' => $type->registrationFee(),
            'renewal_fee' => (float) $type->default_renewal_charge,
            'period_months' => (int) $type->period_months,
            'is_active' => (bool) $type->is_active,
            'is_lifetime' => (bool) $type->is_lifetime,
            'is_free' => $type->isFree(),
            'payment_mode' => $type->payment_mode ?? 'paid',
            'auto_approve' => (bool) $type->auto_approve,
        ];
    }
}
