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

class ApiMeReadTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([PreventAccessFromCentralDomains::class, InitializeTenancyByDomainOrSubdomain::class]);
        AppSetting::query()->updateOrCreate(['key' => 'modules.professionals'], ['value_bool' => true]);
    }

    public function test_me_returns_own_record_regardless_of_status(): void
    {
        $user = User::factory()->create();
        $pro = Professional::factory()->create(['user_id' => $user->id]);
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/professionals/me')
            ->assertOk()
            ->assertJsonPath('data.id', $pro->id);
    }

    public function test_me_returns_404_when_no_record(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $this->getJson('/api/v1/professionals/me')->assertStatus(404);
    }
}
