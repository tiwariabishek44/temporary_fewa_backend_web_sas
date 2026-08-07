<?php

namespace App\Services\Membership;

use App\Models\MembershipType;
use App\Support\Settings\Settings;

class PaymentRequirementResolver
{
    /**
     * Check if the payments module is enabled system-wide.
     */
    public static function paymentsEnabled(): bool
    {
        return Settings::isModuleEnabled('payments');
    }

    /**
     * Determine whether payment is required for a given membership type.
     * Returns false when the payments module is disabled globally.
     */
    public function isRequired(MembershipType $type): bool
    {
        if (! self::paymentsEnabled()) {
            return false;
        }

        return $type->requiresPayment();
    }
}
