<?php

namespace Tests\Feature\Modules\Professionals;

use App\Models\AppSetting;
use App\Models\Professional;
use App\Models\User;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ApiMePatchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([PreventAccessFromCentralDomains::class, InitializeTenancyByDomainOrSubdomain::class]);
        AppSetting::query()->updateOrCreate(['key' => 'modules.professionals'], ['value_bool' => true]);
    }

    public function test_pending_record_can_be_patched(): void
    {
        $user = User::factory()->create();
        Professional::factory()->create(['user_id' => $user->id]);
        Sanctum::actingAs($user);

        $this->patchJson('/api/v1/professionals/me', ['phone' => '9810000000'])
            ->assertOk()
            ->assertJsonPath('data.phone', '9810000000');
    }

    public function test_approved_record_patch_is_forbidden(): void
    {
        $user = User::factory()->create();
        Professional::factory()->approved()->create(['user_id' => $user->id]);
        Sanctum::actingAs($user);

        $this->patchJson('/api/v1/professionals/me', ['phone' => '9810000000'])
            ->assertStatus(403);
    }
}
