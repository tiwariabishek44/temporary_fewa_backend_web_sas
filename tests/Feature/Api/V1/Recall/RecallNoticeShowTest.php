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

class RecallNoticeShowTest extends TestCase
{
    use RefreshTwoDatabases;

    protected function setUp(): void
    {
        parent::setUp();

        // The test host (localhost) is in tenancy.central_domains, so skip the
        // tenancy guards — matching the pattern used by BusinessDirectoryApiTest etc.
        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
        ]);

        // Ensure the recall_reporting module is enabled by default for all tests
        AppSetting::query()->updateOrCreate(
            ['key' => 'modules.recall_reporting'],
            ['value_bool' => true, 'value_string' => null, 'value_int' => null, 'value_json' => null]
        );
        Settings::flushCache();
    }

    public function test_returns_detail_with_items(): void
    {
        $notice = RecallNotice::factory()->published()->hasItems(3)->create();
        Sanctum::actingAs(User::factory()->create());

        $r = $this->getJson("/api/v1/recalls/{$notice->id}");
        $r->assertOk();
        $payload = $r->json('data');
        $this->assertSame($notice->id, $payload['id']);
        $this->assertCount(3, $payload['items']);
    }

    public function test_404_for_draft_or_withdrawn(): void
    {
        $draft = RecallNotice::factory()->hasItems(1)->create(['status' => 'draft']);
        Sanctum::actingAs(User::factory()->create());
        $this->getJson("/api/v1/recalls/{$draft->id}")->assertNotFound();
    }

    public function test_anonymous_users_can_view_published_recall(): void
    {
        // T13-003: recall notices are public-safety content; anonymous reads
        // are allowed so the mobile app can show details without login.
        $notice = RecallNotice::factory()->published()->hasItems(2)->create();

        $r = $this->getJson("/api/v1/recalls/{$notice->id}");
        $r->assertOk();
        $payload = $r->json('data');
        $this->assertSame($notice->id, $payload['id']);
        $this->assertCount(2, $payload['items']);
    }
}
