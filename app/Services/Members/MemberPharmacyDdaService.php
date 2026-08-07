<?php

namespace App\Services\Members;

use App\Models\Member;
use App\Models\PharmacyDdaInfo;

class MemberPharmacyDdaService
{
    public function get(Member $member): ?PharmacyDdaInfo
    {
        return $member->pharmacyDdaInfo()->first();
    }

    /**
     * @param  array{dda_license_no: string, pharmacist_in_charge_name?: ?string, next_renewal_date?: ?string}  $data
     */
    public function upsert(Member $member, array $data): PharmacyDdaInfo
    {
        $attributes = ['dda_license_no' => $data['dda_license_no']];

        if (array_key_exists('pharmacist_in_charge_name', $data)) {
            $attributes['pharmacist_in_charge_name'] = $data['pharmacist_in_charge_name'];
        }

        // Only touch the renewal date when the caller supplies the key, so a
        // partial upsert preserves any existing value. An explicit null clears it.
        if (array_key_exists('next_renewal_date', $data)) {
            $attributes['next_renewal_date'] = $data['next_renewal_date'];
        }

        return PharmacyDdaInfo::updateOrCreate(
            ['member_id' => $member->id],
            $attributes,
        );
    }
}
