<?php

namespace Tests\Feature\Recall;

use App\Models\AppSetting;
use App\Models\Notification;
use App\Models\RecallItem;
use App\Models\RecallNotice;
use App\Models\User;
use App\Services\Recalls\RecallPublishService;
use App\Support\Settings\Settings;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases;
use Tests\TestCase;

/**
 * End-to-end smoke: draft notice → publish (dispatch) → mobile list/show → report submission → admin inbox.
 */
class PublishAndDispatchSmokeTest extends TestCase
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
        AppSetting::query()->updateOrCreate(
            ['key' => 'recall.audience_scope'],
            ['value_string' => 'registered', 'value_int' => null, 'value_bool' => null, 'value_json' => null]
        );
        Settings::flushCache();
    }

    public function test_full_recall_lifecycle(): void
    {
        Queue::fake();

        // 1. Create a draft notice with one item
        $notice = RecallNotice::factory()->create(['status' => 'draft']);
        $item   = RecallItem::factory()->create([
            'recall_notice_id' => $notice->id,
            'medicine_name'    => 'Test Drug X',
            'batch_number'     => 'BATCH-001',
        ]);

        // 2. Publish via service (fires notification dispatch)
        $service = app(RecallPublishService::class);
        $service->publish($notice);

        $notice->refresh();
        $this->assertEquals('published', $notice->status);
        $this->assertNotNull($notice->published_at);
        $this->assertEquals('registered', $notice->audience_scope_at_publish);

        // 3. Notification record created
        $notification = Notification::where('topic', 'recall_notice')
            ->where('type', 'recall_published')
            ->where('link', "/recalls/{$notice->id}")
            ->first();
        $this->assertNotNull($notification, 'Notification row should be created on publish');

        // 4. Mobile API: list recalls
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $indexResp = $this->getJson('/api/v1/recalls');
        $indexResp->assertOk()
                  ->assertJsonPath('error', null)
                  ->assertJsonStructure(['data' => ['items'], 'meta' => ['next_cursor', 'prev_cursor']]);

        $items = $indexResp->json('data.items');
        $this->assertNotEmpty($items);
        $foundNotice = collect($items)->firstWhere('id', $notice->id);
        $this->assertNotNull($foundNotice);

        // 5. Mobile API: show single recall
        $showResp = $this->getJson("/api/v1/recalls/{$notice->id}");
        $showResp->assertOk()
                 ->assertJsonPath('data.id', $notice->id)
                 ->assertJsonStructure(['data' => ['id', 'title', 'items']]);

        $this->assertNotEmpty($showResp->json('data.items'));

        // 6. Mobile API: submit linked report
        $reportResp = $this->postJson('/api/v1/recall-reports', [
            'recall_notice_id'    => $notice->id,
            'recall_item_id'      => $item->id,
            'pharmacy_name'       => 'Central Pharmacy',
            'address'             => 'Kathmandu, Nepal',
            'contact_no'          => '9841000000',
            'email'               => 'pharmacy@example.com',
            'received_qty'        => 50,
            'sold_qty'            => 20,
            'stock_in_qty'        => 30,
        ]);

        $reportResp->assertStatus(201)
                   ->assertJsonPath('error', null)
                   ->assertJsonPath('data.pharmacy_name', 'Central Pharmacy')
                   ->assertJsonPath('data.product_name', 'Test Drug X')
                   ->assertJsonPath('data.batch_number', 'BATCH-001');

        $reportId = $reportResp->json('data.id');
        $this->assertDatabaseHas('recall_reports', ['id' => $reportId, 'user_id' => $user->id]);

        // 7. My reports list contains this report
        $myReportsResp = $this->getJson('/api/v1/recall-reports');
        $myReportsResp->assertOk();
        $myIds = collect($myReportsResp->json('data.items'))->pluck('id');
        $this->assertContains($reportId, $myIds->toArray());

        // 8. Show single report
        $reportShowResp = $this->getJson("/api/v1/recall-reports/{$reportId}");
        $reportShowResp->assertOk()
                       ->assertJsonPath('data.id', $reportId);

        // 9. Another user cannot read this report
        Sanctum::actingAs(User::factory()->create());
        $this->getJson("/api/v1/recall-reports/{$reportId}")->assertForbidden();

        // 10. Withdraw notice — further reports return 422 RECALL_WITHDRAWN
        Sanctum::actingAs($user);
        $service->withdraw($notice, 'Safety concern resolved');
        $notice->refresh();
        $this->assertEquals('withdrawn', $notice->status);

        $withdrawnResp = $this->postJson('/api/v1/recall-reports', [
            'recall_notice_id'    => $notice->id,
            'recall_item_id'      => $item->id,
            'pharmacy_name'       => 'Central Pharmacy',
            'address'             => 'Kathmandu, Nepal',
            'contact_no'          => '9841000000',
            'email'               => 'pharmacy@example.com',
            'received_qty'        => 5,
            'sold_qty'            => 2,
            'stock_in_qty'        => 3,
        ]);

        $withdrawnResp->assertUnprocessable()
                      ->assertJsonPath('error.code', 'RECALL_WITHDRAWN');

        // 11. Withdrawn notice no longer appears in public list
        $listAfterWithdraw = $this->getJson('/api/v1/recalls');
        $afterIds = collect($listAfterWithdraw->json('data.items'))->pluck('id');
        $this->assertNotContains($notice->id, $afterIds->toArray());
    }

    public function test_standalone_report_without_notice(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $resp = $this->postJson('/api/v1/recall-reports', [
            'pharmacy_name' => 'Hill Pharmacy',
            'address'       => 'Pokhara, Gandaki',
            'contact_no'    => '9856000000',
            'email'         => 'hill@example.com',
            'product_name'  => 'Aspirin 100mg',
            'batch_number'  => 'ASP-2024-01',
            'received_qty'  => 200,
            'sold_qty'      => 150,
            'stock_in_qty'  => 50,
        ]);

        $resp->assertStatus(201)
             ->assertJsonPath('data.recall_notice_id', null)
             ->assertJsonPath('data.product_name', 'Aspirin 100mg');
    }

    public function test_partial_link_fields_rejected(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $resp = $this->postJson('/api/v1/recall-reports', [
            'recall_notice_id' => 1,
            // recall_item_id intentionally omitted
            'pharmacy_name' => 'Test',
            'address'       => 'Test',
            'contact_no'    => '123',
            'email'         => 'a@b.com',
            'product_name'  => 'Drug',
            'batch_number'  => 'B1',
            'received_qty'  => 0,
            'sold_qty'      => 0,
            'stock_in_qty'  => 0,
        ]);

        $resp->assertUnprocessable();
    }
}
