<?php

namespace Tests\Feature\Api\V1\Recall;

use App\Models\AppSetting;
use App\Models\RecallNotice;
use App\Models\User;
use App\Support\Settings\Settings;
use Laravel\Sanctum\Sanctum;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases;
use Tests\TestCase;

class RecallNoticeStatusFieldTest extends TestCase
{
    use RefreshTwoDatabases;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
        ]);

        AppSetting::query()->updateOrCreate(
            ['key' => 'modules.recall_reporting'],
            ['value_bool' => true, 'value_string' => null, 'value_int' => null, 'value_json' => null]
        );
        Settings::flushCache();
    }

    public function test_recall_index_items_include_status_field(): void
    {
        RecallNotice::factory()->published()->hasItems(1)->count(2)->create();

        Sanctum::actingAs(User::factory()->create());

        $r = $this->getJson('/api/v1/recalls');
        $r->assertOk();

        $items = $r->json('data.items');
        $this->assertNotEmpty($items);

        foreach ($items as $item) {
            $this->assertArrayHasKey('status', $item, 'Each recall notice item must include a status field.');
            $this->assertSame('published', $item['status']);
        }
    }

    public function test_recall_show_includes_status_field(): void
    {
        $notice = RecallNotice::factory()->published()->hasItems(1)->create();
        Sanctum::actingAs(User::factory()->create());

        $r = $this->getJson("/api/v1/recalls/{$notice->id}");
        $r->assertOk();

        $payload = $r->json('data');
        $this->assertArrayHasKey('status', $payload, 'Recall notice detail must include a status field.');
        $this->assertSame('published', $payload['status']);
    }
}
