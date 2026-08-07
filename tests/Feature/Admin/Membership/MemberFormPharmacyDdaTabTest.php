<?php

namespace Tests\Feature\Admin\Membership;

use App\Livewire\Admin\Membership\MemberForm;
use App\Models\AdminUser;
use App\Models\AppSetting;
use App\Models\Member;
use App\Models\Permission;
use App\Models\PharmacyDdaInfo;
use App\Models\User;
use App\Support\Settings\Settings;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class MemberFormPharmacyDdaTabTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        // Rendering MemberForm caches Settings::all() in the shared (array)
        // cache, which survives between tests in the same process. Flush it so
        // a later test re-reads module flags from the DB.
        Settings::flushCache();

        parent::tearDown();
    }

    private function actingAdmin(): AdminUser
    {
        $admin = AdminUser::factory()->create();

        $permission = Permission::query()->firstOrCreate(
            ['name' => 'membership.members.manage'],
            ['display_name' => 'Manage members', 'group' => 'membership'],
        );
        $admin->permissions()->syncWithoutDetaching([$permission->id]);

        session()->start();
        $this->actingAs($admin, 'admin');

        return $admin;
    }

    /**
     * Toggle the adr_reporting module flag (mirror of VisibilityTabTest /
     * EligibilityClearsAfterDdaUpsertTest). Flushes the settings cache so
     * Settings::isModuleEnabled() re-reads the new value.
     */
    private function setAdrReportingModule(bool $enabled): void
    {
        AppSetting::query()->updateOrCreate(
            ['key' => 'modules.adr_reporting'],
            ['value_bool' => $enabled, 'value_string' => null, 'value_int' => null, 'value_json' => null],
        );
        Settings::flushCache();
    }

    public function test_tab_hydrates_existing_values(): void
    {
        $this->actingAdmin();
        $this->setAdrReportingModule(true);
        $user = User::factory()->create();
        $member = Member::factory()->create(['user_id' => $user->id]);
        PharmacyDdaInfo::create([
            'member_id' => $member->id,
            'dda_license_no' => 'DDA-EXIST',
            'pharmacist_in_charge_name' => 'Existing Name',
            'next_renewal_date' => '2027-03-15',
        ]);

        Livewire::test(MemberForm::class, ['member' => $member])
            ->call('setTab', 'pharmacy-dda')
            ->assertSet('activeTab', 'pharmacy-dda')
            ->assertSet('ddaLicenseNo', 'DDA-EXIST')
            ->assertSet('pharmacistInChargeName', 'Existing Name')
            ->assertSet('nextRenewalDate', '2027-03-15');
    }

    public function test_save_creates_row(): void
    {
        $this->actingAdmin();
        $this->setAdrReportingModule(true);
        $user = User::factory()->create();
        $member = Member::factory()->create(['user_id' => $user->id]);

        Livewire::test(MemberForm::class, ['member' => $member])
            ->call('setTab', 'pharmacy-dda')
            ->set('ddaLicenseNo', 'DDA-NEW')
            ->set('pharmacistInChargeName', 'New Pharm')
            ->set('nextRenewalDate', '2028-01-01')
            ->call('savePharmacyDda')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('sector_pharma_dda_info', [
            'member_id' => $member->id,
            'dda_license_no' => 'DDA-NEW',
            'pharmacist_in_charge_name' => 'New Pharm',
            'next_renewal_date' => '2028-01-01',
        ]);
    }

    public function test_save_requires_dda_license_no(): void
    {
        $this->actingAdmin();
        $this->setAdrReportingModule(true);
        $user = User::factory()->create();
        $member = Member::factory()->create(['user_id' => $user->id]);

        Livewire::test(MemberForm::class, ['member' => $member])
            ->call('setTab', 'pharmacy-dda')
            ->set('ddaLicenseNo', '')
            ->call('savePharmacyDda')
            ->assertHasErrors(['ddaLicenseNo' => 'required']);
    }

    public function test_next_renewal_date_rejects_invalid_value(): void
    {
        $this->actingAdmin();
        $this->setAdrReportingModule(true);
        $user = User::factory()->create();
        $member = Member::factory()->create(['user_id' => $user->id]);

        Livewire::test(MemberForm::class, ['member' => $member])
            ->call('setTab', 'pharmacy-dda')
            ->set('ddaLicenseNo', 'DDA-1')
            ->set('nextRenewalDate', 'not-a-date')
            ->call('savePharmacyDda')
            ->assertHasErrors(['nextRenewalDate' => 'date']);
    }

    public function test_next_renewal_date_round_trips_through_form(): void
    {
        $this->actingAdmin();
        $this->setAdrReportingModule(true);
        $user = User::factory()->create();
        $member = Member::factory()->create(['user_id' => $user->id]);

        // Save with a date, then null it out.
        Livewire::test(MemberForm::class, ['member' => $member])
            ->call('setTab', 'pharmacy-dda')
            ->set('ddaLicenseNo', 'DDA-RT')
            ->set('nextRenewalDate', '2026-12-31')
            ->call('savePharmacyDda')
            ->assertHasNoErrors()
            ->set('nextRenewalDate', null)
            ->call('savePharmacyDda')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('sector_pharma_dda_info', [
            'member_id' => $member->id,
            'dda_license_no' => 'DDA-RT',
            'next_renewal_date' => null,
        ]);
    }

    public function test_tab_visible_when_adr_reporting_enabled(): void
    {
        $this->actingAdmin();
        $this->setAdrReportingModule(true);
        $member = Member::factory()->create();

        Livewire::test(MemberForm::class, ['member' => $member])
            ->assertSee('Pharmacy DDA');
    }

    public function test_tab_hidden_when_adr_reporting_disabled(): void
    {
        $this->actingAdmin();
        $this->setAdrReportingModule(false);
        $member = Member::factory()->create();

        Livewire::test(MemberForm::class, ['member' => $member])
            ->assertDontSee('Pharmacy DDA');
    }

    public function test_set_tab_blocked_when_adr_reporting_disabled(): void
    {
        $this->actingAdmin();
        $this->setAdrReportingModule(false);
        $member = Member::factory()->create();

        Livewire::test(MemberForm::class, ['member' => $member])
            ->call('setTab', 'pharmacy-dda')
            ->assertStatus(403);
    }

    public function test_save_blocked_when_adr_reporting_disabled(): void
    {
        $this->actingAdmin();
        $this->setAdrReportingModule(false);
        $user = User::factory()->create();
        $member = Member::factory()->create(['user_id' => $user->id]);

        Livewire::test(MemberForm::class, ['member' => $member])
            ->set('ddaLicenseNo', 'DDA-X')
            ->call('savePharmacyDda')
            ->assertStatus(403);

        $this->assertDatabaseMissing('sector_pharma_dda_info', [
            'member_id' => $member->id,
        ]);
    }
}
