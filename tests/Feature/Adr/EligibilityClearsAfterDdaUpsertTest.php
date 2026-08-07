<?php

namespace Tests\Feature\Adr;

use App\Models\AppSetting;
use App\Models\Member;
use App\Models\User;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Pins the auto-unlock contract: saving the DDA license via the new API must
 * flip ADR eligibility from {eligible: false, reason_code: NO_DDA_LICENSE} to
 * {eligible: true} with no admin step in between.
 *
 * PharmacyEligibilityService currently keys on dda_license_no presence alone.
 * If a future change adds a verification flag, this regression test fails and
 * the spec gets revisited deliberately rather than silently.
 */
class EligibilityClearsAfterDdaUpsertTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Tenant API routes are guarded by central-domain prevention + tenancy
        // initialisation. PHPUnit's HTTP test client hits 127.0.0.1, which the
        // central guard would 404 before our routes can match. Mirrors the
        // bypass used by EndToEndTest, ModuleGatingTest, and PharmacyDdaTest.
        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
        ]);

        // /api/v1/adr/eligibility is gated by `module:adr_reporting`. Enable
        // the module so CheckModuleEnabled lets the request through.
        AppSetting::query()->updateOrCreate(
            ['key' => 'modules.adr_reporting'],
            ['value_bool' => true]
        );
    }

    public function test_pharmacy_member_unlocks_adr_after_saving_dda_license(): void
    {
        $user = User::factory()->create(['is_member' => true]);
        Member::factory()->create([
            'user_id' => $user->id,
            'is_active' => true,
        ]);

        // Pre-condition: blocked with NO_DDA_LICENSE.
        $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/adr/eligibility')
            ->assertOk()
            ->assertJsonPath('data.eligible', false)
            ->assertJsonPath('data.reason_code', 'NO_DDA_LICENSE');

        // Action: save DDA info via the new endpoint.
        $this->actingAs($user, 'sanctum')
            ->patchJson('/api/v1/me/pharmacy-dda', [
                'dda_license_no' => 'DDA-AUTOFLIP',
                'pharmacist_in_charge_name' => 'Tester',
            ])
            ->assertOk();

        // Post-condition: eligible without any admin action.
        $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/adr/eligibility')
            ->assertOk()
            ->assertJsonPath('data.eligible', true)
            ->assertJsonPath('data.pharmacy.dda_license_no', 'DDA-AUTOFLIP');
    }
}
