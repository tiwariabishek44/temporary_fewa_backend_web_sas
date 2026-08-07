<?php

namespace Tests\Feature\Modules\Professionals;

use App\Models\AppSetting;
use App\Models\Professional;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class ApiPublicShowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([PreventAccessFromCentralDomains::class, InitializeTenancyByDomainOrSubdomain::class]);

        AppSetting::query()->updateOrCreate(
            ['key' => 'modules.professionals'],
            ['value_bool' => true]
        );
    }

    public function test_show_returns_404_when_not_approved(): void
    {
        $pro = Professional::factory()->create();
        $this->getJson('/api/v1/professionals/' . $pro->id)->assertStatus(404);
    }

    public function test_show_returns_approved_record(): void
    {
        $pro = Professional::factory()->approved()->create();
        $this->getJson('/api/v1/professionals/' . $pro->id)
            ->assertOk()
            ->assertJsonPath('data.id', $pro->id);
    }
}
