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

class RecallNoticeIndexTest extends TestCase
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

    private function setScope(string $value): void
    {
        AppSetting::query()->updateOrCreate(
            ['key' => 'recall.audience_scope'],
            ['value_string' => $value, 'value_int' => null, 'value_bool' => null, 'value_json' => null]
        );
        Settings::flushCache();
    }

    private function disableRecallModule(): void
    {
        AppSetting::query()->updateOrCreate(
            ['key' => 'modules.recall_reporting'],
            ['value_string' => null, 'value_int' => null, 'value_bool' => false, 'value_json' => null]
        );
        Settings::flushCache();
    }

    public function test_lists_only_published_non_withdrawn(): void
    {
        RecallNotice::factory()->published()->hasItems(1)->count(2)->create();
        RecallNotice::factory()->withdrawn()->hasItems(1)->create();
        RecallNotice::factory()->hasItems(1)->create(['status' => 'draft']);

        Sanctum::actingAs(User::factory()->create());

        $r = $this->getJson('/api/v1/recalls');
        $r->assertOk();
        // Envelope is data.items (list) per NoticeController pattern
        $this->assertSame(2, count($r->json('data.items')));
    }

    public function test_audience_gate_applies(): void
    {
        $this->setScope('members_only');
        RecallNotice::factory()->published()->hasItems(1)->create();

        Sanctum::actingAs(User::factory()->create(['is_member' => false]));
        $r = $this->getJson('/api/v1/recalls')->assertOk();
        $this->assertSame(0, count($r->json('data.items')));
    }

    public function test_returns_403_when_module_disabled(): void
    {
        $this->disableRecallModule();
        Sanctum::actingAs(User::factory()->create());
        // CheckModuleEnabled returns 403 for JSON/API requests
        $this->getJson('/api/v1/recalls')->assertForbidden();
    }

    public function test_anonymous_users_can_list_published_recalls(): void
    {
        // T13-003: recalls are public-safety content; anonymous browse is allowed.
        RecallNotice::factory()->published()->hasItems(1)->count(2)->create();
        RecallNotice::factory()->withdrawn()->hasItems(1)->create();
        RecallNotice::factory()->hasItems(1)->create(['status' => 'draft']);

        $r = $this->getJson('/api/v1/recalls');
        $r->assertOk();
        $this->assertSame(2, count($r->json('data.items')));
    }

    public function test_anonymous_users_ignore_members_only_scope(): void
    {
        // Audience scope only filters authenticated users. Anonymous callers
        // still see published recalls regardless of scope (mirrors the public
        // web /recalls page).
        $this->setScope('members_only');
        RecallNotice::factory()->published()->hasItems(1)->create();

        $r = $this->getJson('/api/v1/recalls')->assertOk();
        $this->assertSame(1, count($r->json('data.items')));
    }
}
