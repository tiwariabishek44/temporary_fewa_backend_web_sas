<?php

namespace Tests\Feature\Api\V1\Recall;

use App\Models\AppSetting;
use App\Models\RecallItem;
use App\Models\RecallNotice;
use App\Models\User;
use App\Support\Settings\Settings;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\RefreshTwoDatabases;
use Tests\TestCase;

class SubmitRecallReportTest extends TestCase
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

    private function setScope(string $value): void
    {
        AppSetting::query()->updateOrCreate(
            ['key' => 'recall.audience_scope'],
            ['value_string' => $value, 'value_int' => null, 'value_bool' => null, 'value_json' => null]
        );
        Settings::flushCache();
    }

    private function validBody(array $overrides = []): array
    {
        return array_merge([
            'pharmacy_name' => 'Phoenix Pharma',
            'address'       => '123 Test St',
            'contact_no'    => '+977-9800000000',
            'email'         => 'p@example.com',
            'product_name'  => 'Paracetamol 500mg',
            'batch_number'  => 'PCT-001',
            'received_qty'  => 100,
            'sold_qty'      => 60,
            'stock_in_qty'  => 40,
            'returned_qty'  => 0,
        ], $overrides);
    }

    public function test_standalone_submission_succeeds(): void
    {
        Sanctum::actingAs($user = User::factory()->create());

        $r = $this->postJson('/api/v1/recall-reports', $this->validBody());

        $r->assertCreated();
        $this->assertDatabaseHas('recall_reports', [
            'user_id'           => $user->id,
            'pharmacy_name'     => 'Phoenix Pharma',
            'recall_notice_id'  => null,
            'recall_item_id'    => null,
        ]);
    }

    public function test_linked_submission_copies_product_and_batch_from_item(): void
    {
        $notice = RecallNotice::factory()->published()->hasItems(1)->create();
        $item = $notice->items->first();
        $item->update(['medicine_name' => 'OFFICIAL NAME', 'batch_number' => 'OFFICIAL-BATCH']);

        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/v1/recall-reports', $this->validBody([
            'recall_notice_id' => $notice->id,
            'recall_item_id'   => $item->id,
            'product_name'     => 'WRONG-CLIENT-VALUE',
            'batch_number'     => 'WRONG-CLIENT-VALUE',
        ]))->assertCreated();

        $this->assertDatabaseHas('recall_reports', [
            'recall_notice_id' => $notice->id,
            'recall_item_id'   => $item->id,
            'product_name'     => 'OFFICIAL NAME',
            'batch_number'     => 'OFFICIAL-BATCH',
        ]);
    }

    public function test_partial_link_rejected(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $notice = RecallNotice::factory()->published()->hasItems(1)->create();

        // notice_id set, item_id null → 422
        $this->postJson('/api/v1/recall-reports', $this->validBody([
            'recall_notice_id' => $notice->id,
        ]))->assertStatus(422);
    }

    public function test_reject_when_recall_withdrawn(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $notice = RecallNotice::factory()->withdrawn()->hasItems(1)->create();
        $item = $notice->items->first();

        $r = $this->postJson('/api/v1/recall-reports', $this->validBody([
            'recall_notice_id' => $notice->id,
            'recall_item_id'   => $item->id,
        ]))->assertStatus(422);

        // The error response shape may differ — assert message contains the code OR a known fragment
        $body = $r->json();
        $this->assertTrue(
            collect($body)->flatten()->contains('RECALL_WITHDRAWN')
            || str_contains(json_encode($body), 'RECALL_WITHDRAWN'),
            'Expected RECALL_WITHDRAWN somewhere in error response'
        );
    }

    public function test_audience_gate_blocks_when_members_only_and_not_member(): void
    {
        $this->setScope('members_only');
        $notice = RecallNotice::factory()->published()->hasItems(1)->create();
        $item = $notice->items->first();

        Sanctum::actingAs(User::factory()->create(['is_member' => false]));

        $this->postJson('/api/v1/recall-reports', $this->validBody([
            'recall_notice_id' => $notice->id,
            'recall_item_id'   => $item->id,
        ]))->assertStatus(403);
    }
}
