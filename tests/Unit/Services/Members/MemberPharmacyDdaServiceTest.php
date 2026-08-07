<?php

namespace Tests\Unit\Services\Members;

use App\Models\Member;
use App\Models\PharmacyDdaInfo;
use App\Models\User;
use App\Services\Members\MemberPharmacyDdaService;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class MemberPharmacyDdaServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_get_returns_null_when_no_row_exists(): void
    {
        $user = User::factory()->create();
        $member = Member::factory()->create(['user_id' => $user->id]);

        $service = new MemberPharmacyDdaService;

        $this->assertNull($service->get($member));
    }

    public function test_get_returns_existing_row(): void
    {
        $user = User::factory()->create();
        $member = Member::factory()->create(['user_id' => $user->id]);
        PharmacyDdaInfo::create([
            'member_id' => $member->id,
            'dda_license_no' => 'DDA-100',
            'pharmacist_in_charge_name' => 'Ram Sharma',
        ]);

        $info = (new MemberPharmacyDdaService)->get($member);

        $this->assertNotNull($info);
        $this->assertSame('DDA-100', $info->dda_license_no);
        $this->assertSame('Ram Sharma', $info->pharmacist_in_charge_name);
    }

    public function test_upsert_creates_new_row(): void
    {
        $user = User::factory()->create();
        $member = Member::factory()->create(['user_id' => $user->id]);

        $info = (new MemberPharmacyDdaService)->upsert($member, [
            'dda_license_no' => 'DDA-200',
            'pharmacist_in_charge_name' => 'Sita Rai',
        ]);

        $this->assertSame('DDA-200', $info->dda_license_no);
        $this->assertSame('Sita Rai', $info->pharmacist_in_charge_name);
        $this->assertDatabaseHas('sector_pharma_dda_info', [
            'member_id' => $member->id,
            'dda_license_no' => 'DDA-200',
        ]);
    }

    public function test_upsert_updates_existing_row(): void
    {
        $user = User::factory()->create();
        $member = Member::factory()->create(['user_id' => $user->id]);
        PharmacyDdaInfo::create([
            'member_id' => $member->id,
            'dda_license_no' => 'DDA-OLD',
            'pharmacist_in_charge_name' => 'Old Name',
            'pharmacist_in_charge_phone' => '9800000000',
        ]);

        $info = (new MemberPharmacyDdaService)->upsert($member, [
            'dda_license_no' => 'DDA-NEW',
            'pharmacist_in_charge_name' => 'New Name',
        ]);

        $this->assertSame('DDA-NEW', $info->dda_license_no);
        $this->assertSame('New Name', $info->pharmacist_in_charge_name);
        // Phone stays untouched — form does not pass it.
        $this->assertSame('9800000000', $info->pharmacist_in_charge_phone);
        $this->assertSame(1, PharmacyDdaInfo::where('member_id', $member->id)->count());
    }

    public function test_upsert_accepts_null_pharmacist_name(): void
    {
        $user = User::factory()->create();
        $member = Member::factory()->create(['user_id' => $user->id]);

        $info = (new MemberPharmacyDdaService)->upsert($member, [
            'dda_license_no' => 'DDA-300',
            'pharmacist_in_charge_name' => null,
        ]);

        $this->assertSame('DDA-300', $info->dda_license_no);
        $this->assertNull($info->pharmacist_in_charge_name);
    }

    public function test_upsert_persists_next_renewal_date(): void
    {
        $user = User::factory()->create();
        $member = Member::factory()->create(['user_id' => $user->id]);

        $info = (new MemberPharmacyDdaService)->upsert($member, [
            'dda_license_no' => 'DDA-RD',
            'next_renewal_date' => '2027-08-20',
        ]);

        $this->assertSame('2027-08-20', $info->next_renewal_date->toDateString());
        $this->assertDatabaseHas('sector_pharma_dda_info', [
            'member_id' => $member->id,
            'next_renewal_date' => '2027-08-20',
        ]);
    }

    public function test_upsert_clears_next_renewal_date_with_explicit_null(): void
    {
        $user = User::factory()->create();
        $member = Member::factory()->create(['user_id' => $user->id]);
        PharmacyDdaInfo::create([
            'member_id' => $member->id,
            'dda_license_no' => 'DDA-OLD',
            'next_renewal_date' => '2027-01-01',
        ]);

        $info = (new MemberPharmacyDdaService)->upsert($member, [
            'dda_license_no' => 'DDA-OLD',
            'next_renewal_date' => null,
        ]);

        $this->assertNull($info->next_renewal_date);
        $this->assertDatabaseHas('sector_pharma_dda_info', [
            'member_id' => $member->id,
            'next_renewal_date' => null,
        ]);
    }

    public function test_upsert_preserves_next_renewal_date_when_key_omitted(): void
    {
        $user = User::factory()->create();
        $member = Member::factory()->create(['user_id' => $user->id]);
        PharmacyDdaInfo::create([
            'member_id' => $member->id,
            'dda_license_no' => 'DDA-OLD',
            'next_renewal_date' => '2027-06-06',
        ]);

        $info = (new MemberPharmacyDdaService)->upsert($member, [
            'dda_license_no' => 'DDA-NEW',
        ]);

        // Key omitted → existing value preserved (mirrors phone/name preservation).
        $this->assertSame('2027-06-06', $info->next_renewal_date->toDateString());
    }

    public function test_upsert_preserves_existing_pharmacist_name_when_key_omitted(): void
    {
        $user = User::factory()->create();
        $member = Member::factory()->create(['user_id' => $user->id]);
        PharmacyDdaInfo::create([
            'member_id' => $member->id,
            'dda_license_no' => 'DDA-OLD',
            'pharmacist_in_charge_name' => 'Original Name',
            'pharmacist_in_charge_phone' => '9811111111',
        ]);

        $info = (new MemberPharmacyDdaService)->upsert($member, [
            'dda_license_no' => 'DDA-NEW',
        ]);

        $this->assertSame('DDA-NEW', $info->dda_license_no);
        // Name preserved because the key was omitted (mirrors phone preservation).
        $this->assertSame('Original Name', $info->pharmacist_in_charge_name);
        $this->assertSame('9811111111', $info->pharmacist_in_charge_phone);
        $this->assertSame(1, PharmacyDdaInfo::where('member_id', $member->id)->count());
    }
}
