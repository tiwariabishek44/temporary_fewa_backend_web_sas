<?php

namespace Tests\Feature\Admin\Recall;

use App\Livewire\Admin\Recall\Detail;
use App\Models\AdminUser;
use App\Models\Permission;
use App\Models\RecallNotice;
use App\Models\RecallReport;
use App\Models\User;
use App\Services\Recalls\RecallPublishService;
use Livewire\Livewire;
use Mockery;
use Tests\Concerns\RefreshTwoDatabases;
use Tests\TestCase;

class DetailPageTest extends TestCase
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

    public function test_renders_overview_tab(): void
    {
        $admin = $this->adminWith(['recall.notices.view']);
        $notice = RecallNotice::factory()->hasItems(2)->create(['title_en' => 'Detail Title']);

        Livewire::actingAs($admin, 'admin')
            ->test(Detail::class, ['recall' => $notice])
            ->assertSee('Detail Title')
            ->assertSet('activeTab', 'overview');
    }

    public function test_reports_tab_aggregates_by_item(): void
    {
        $admin = $this->adminWith(['recall.notices.view', 'recall.reports.view']);
        $notice = RecallNotice::factory()->published()->hasItems(1)->create();
        $item = $notice->items->first();

        RecallReport::factory()
            ->count(3)
            ->for($notice, 'recallNotice')
            ->for($item, 'recallItem')
            ->for(User::factory(), 'user')
            ->create(['stock_in_qty' => 100, 'sold_qty' => 50, 'returned_qty' => 5]);

        Livewire::actingAs($admin, 'admin')
            ->test(Detail::class, ['recall' => $notice])
            ->set('activeTab', 'reports')
            ->assertSee('3 reports')
            ->assertSee('300');   // 100 * 3 stock_in
    }

    public function test_withdraw_calls_service(): void
    {
        $admin = $this->adminWith(['recall.notices.manage']);
        $notice = RecallNotice::factory()->published()->hasItems(1)->create();

        $mock = Mockery::mock(RecallPublishService::class);
        $mock->shouldReceive('withdraw')
            ->once()
            ->with(Mockery::on(fn ($n) => $n->id === $notice->id), 'wrong batch');
        $this->app->instance(RecallPublishService::class, $mock);

        Livewire::actingAs($admin, 'admin')
            ->test(Detail::class, ['recall' => $notice])
            ->set('withdrawReason', 'wrong batch')
            ->call('withdraw');
    }

    public function test_withdraw_blocked_without_manage_permission(): void
    {
        $admin = $this->adminWith(['recall.notices.view']);
        $notice = RecallNotice::factory()->published()->hasItems(1)->create();

        $mock = Mockery::mock(RecallPublishService::class);
        $mock->shouldNotReceive('withdraw');
        $this->app->instance(RecallPublishService::class, $mock);

        Livewire::actingAs($admin, 'admin')
            ->test(Detail::class, ['recall' => $notice])
            ->call('withdraw')
            ->assertForbidden();
    }
}
