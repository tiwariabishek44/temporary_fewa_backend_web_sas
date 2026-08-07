<?php

namespace Tests\Feature\Adr;

use App\Models\AppSetting;
use App\Models\Member;
use App\Models\User;
use Laravel\Sanctum\Sanctum;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Verifies that ADR API endpoints return 403 when the adr_reporting module is
 * explicitly disabled (AppSetting modules.adr_reporting = false).
 *
 * NOTE — plan vs reality divergence (two points):
 *
 * 1. Error envelope shape:
 *    The plan specified assertJsonPath('error.code', 'MODULE_DISABLED').
 *    However CheckModuleEnabled returns:
 *        { "success": false, "errors": [{"message": "..."}] }
 *    There is NO top-level "error" key and NO machine-readable "code" field.
 *    Tests match the actual middleware output.
 *
 * 2. Default-enabled behaviour:
 *    Settings::isModuleEnabled() defaults to true when no AppSetting row
 *    exists for the key (the second argument to Settings::get() is `true`).
 *    Therefore the test must explicitly seed modules.adr_reporting = false
 *    to exercise the 403 path. Simply omitting the seeding (as the plan
 *    suggested) would allow the module through by default.
 */
class ModuleGatingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Bypass tenant domain middleware (mirrors the other ADR tests).
        // Explicitly disable the module so CheckModuleEnabled fires the 403 path.
        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
        ]);

        AppSetting::query()->updateOrCreate(
            ['key' => 'modules.adr_reporting'],
            ['value_bool' => false]
        );
    }

    public function test_api_returns_403_when_module_not_installed(): void
    {
        $user = User::factory()->create(['is_member' => true]);
        Member::factory()->create(['user_id' => $user->id, 'is_active' => true]);
        Sanctum::actingAs($user);

        $response = $this->getJson('/api/v1/adr/eligibility');

        $response->assertStatus(403)
            ->assertJsonPath('success', false)
            ->assertJsonStructure(['errors' => [['message']]]);
    }

    public function test_meta_endpoint_also_blocked_when_module_disabled(): void
    {
        // /meta is public (no auth) but is also gated by module:adr_reporting.
        $response = $this->getJson('/api/v1/adr/meta');

        $response->assertStatus(403)
            ->assertJsonPath('success', false)
            ->assertJsonStructure(['errors' => [['message']]]);
    }
}
