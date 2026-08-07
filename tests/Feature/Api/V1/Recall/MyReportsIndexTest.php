<?php

namespace Tests\Feature\Api\V1\Recall;

use App\Models\AppSetting;
use App\Models\RecallReport;
use App\Models\User;
use App\Support\Settings\Settings;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\RefreshTwoDatabases;
use Tests\TestCase;

class MyReportsIndexTest extends TestCase
{
    use RefreshTwoDatabases;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([
            \Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains::class,
            \Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain::class,
        ]);

        // Ensure the recall_reporting module is enabled by default for all tests
        AppSetting::query()->updateOrCreate(
            ['key' => 'modules.recall_reporting'],
            ['value_bool' => true, 'value_string' => null, 'value_int' => null, 'value_json' => null]
        );
        Settings::flushCache();
    }

    public function test_returns_only_callers_reports(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();
        RecallReport::factory()->for($me, 'user')->count(2)->create();
        RecallReport::factory()->for($other, 'user')->count(3)->create();

        Sanctum::actingAs($me);
        $r = $this->getJson('/api/v1/recall-reports')->assertOk();
        $this->assertCount(2, $r->json('data.items'));
    }

    public function test_show_403_for_other_users_report(): void
    {
        $report = RecallReport::factory()->for(User::factory(), 'user')->create();
        Sanctum::actingAs(User::factory()->create());
        $this->getJson("/api/v1/recall-reports/{$report->id}")->assertForbidden();
    }
}
