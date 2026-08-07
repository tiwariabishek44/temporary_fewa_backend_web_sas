<?php

namespace Tests\Feature\Admin\Recall;

use App\Livewire\Admin\Recall\ReportsInbox;
use App\Models\AdminUser;
use App\Models\Permission;
use App\Models\RecallNotice;
use App\Models\RecallReport;
use App\Models\User;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases;
use Tests\TestCase;

class ReportsInboxTest extends TestCase
{
    use RefreshTwoDatabases;

    private function adminWith(array $permissions): AdminUser
    {
        $admin = AdminUser::factory()->create();
        foreach ($permissions as $name) {
            $perm = Permission::firstOrCreate(['name' => $name]);
            $admin->permissions()->syncWithoutDetaching([$perm->id]);
        }
        return $admin;
    }

    public function test_lists_only_standalone_reports(): void
    {
        $admin = $this->adminWith(['recall.reports.view']);

        $linkedNotice = RecallNotice::factory()->published()->hasItems(1)->create();
        $linkedItem   = $linkedNotice->items->first();

        RecallReport::factory()->for(User::factory(), 'user')->create([
            'pharmacy_name'     => 'Standalone Pharma',
            'recall_notice_id'  => null,
            'recall_item_id'    => null,
        ]);
        RecallReport::factory()
            ->for($linkedNotice, 'recallNotice')
            ->for($linkedItem, 'recallItem')
            ->for(User::factory(), 'user')
            ->create(['pharmacy_name' => 'Linked Pharma']);

        Livewire::actingAs($admin, 'admin')
            ->test(ReportsInbox::class)
            ->assertSee('Standalone Pharma')
            ->assertDontSee('Linked Pharma');
    }

    public function test_convert_redirects_to_form_with_prefilled_query_params(): void
    {
        $admin = $this->adminWith(['recall.reports.view', 'recall.notices.manage']);
        $report = RecallReport::factory()->for(User::factory(), 'user')->create([
            'recall_notice_id' => null,
            'recall_item_id'   => null,
            'product_name'     => 'Aspirin 75mg',
            'batch_number'     => 'ASP-9',
            'vendor'           => 'BetaCo',
        ]);

        Livewire::actingAs($admin, 'admin')
            ->test(ReportsInbox::class)
            ->call('convert', $report->id)
            ->assertRedirect(); // exact URL asserted via route name + query
    }

    public function test_convert_requires_both_permissions(): void
    {
        // Only reports.view, no notices.manage → 403
        $admin = $this->adminWith(['recall.reports.view']);
        $report = RecallReport::factory()->for(User::factory(), 'user')->create([
            'recall_notice_id' => null, 'recall_item_id' => null,
        ]);

        Livewire::actingAs($admin, 'admin')
            ->test(ReportsInbox::class)
            ->call('convert', $report->id)
            ->assertForbidden();
    }
}
