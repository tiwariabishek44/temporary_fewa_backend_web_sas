<?php

namespace App\Services\Adr;

use App\Models\Member;

class PharmacyEligibilityService
{
    /**
     * @return array{eligible: bool, reason_code: ?string, reason: ?string, pharmacy: ?array}
     */
    public function check(Member $member): array
    {
        if (! $this->isMembershipActive($member)) {
            return $this->fail('MEMBERSHIP_INACTIVE', 'Your NCDA membership is not active. Please renew to file ADR reports.');
        }

        $dda = $member->pharmacyDdaInfo()->first();
        if ($dda === null || empty($dda->dda_license_no)) {
            return $this->fail('NO_DDA_LICENSE', 'Pharmacy DDA license is required before submitting reports. Please contact NCDA admin.');
        }

        return [
            'eligible' => true,
            'reason_code' => null,
            'reason' => null,
            'pharmacy' => [
                'member_id' => $member->id,
                'name' => $member->user?->name ?? '',
                'dda_license_no' => $dda->dda_license_no,
            ],
        ];
    }

    private function isMembershipActive(Member $member): bool
    {
        return (bool) ($member->is_active ?? false);
    }

    private function fail(string $code, string $message): array
    {
        return [
            'eligible' => false,
            'reason_code' => $code,
            'reason' => $message,
            'pharmacy' => null,
        ];
    }
}
