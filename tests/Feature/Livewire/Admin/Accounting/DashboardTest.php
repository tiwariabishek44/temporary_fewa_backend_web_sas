<?php

namespace Tests\Feature\Livewire\Admin\Accounting;

use App\Livewire\Admin\Accounting\Dashboard;
use App\Models\AccountingCategory;
use App\Models\AccountingTransaction;
use App\Models\AdminUser;
use App\Models\Permission;
use Carbon\Carbon;
use Database\Seeders\AccountingPermissionsSeeder;
use Database\Seeders\AccountingSystemCategoriesSeeder;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-05-15 09:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function adminWithAccountingView(): AdminUser
    {
        $this->seed(AccountingPermissionsSeeder::class);
        $admin = AdminUser::factory()->create(['is_active' => true]);
        $id = Permission::where('name', 'accounting.view')->value('id');
        $admin->permissions()->attach([$id]);

        return $admin;
    }

    public function test_dashboard_renders_for_authorized_admin(): void
    {
        $admin = $this->adminWithAccountingView();
        $this->seed(AccountingSystemCategoriesSeeder::class);

        Livewire::actingAs($admin, 'admin')
            ->test(Dashboard::class)
            ->assertOk()
            ->assertSee(__('accounting.dashboard.title'));
    }

    public function test_dashboard_shows_empty_state_when_no_transactions(): void
    {
        $admin = $this->adminWithAccountingView();
        $this->seed(AccountingSystemCategoriesSeeder::class);

        Livewire::actingAs($admin, 'admin')
            ->test(Dashboard::class)
            ->assertOk()
            ->assertSee(__('accounting.dashboard.empty_title'));
    }

    public function test_dashboard_aggregates_kpi_metrics(): void
    {
        $admin = $this->adminWithAccountingView();
        $this->seed(AccountingSystemCategoriesSeeder::class);

        $incomeCat = AccountingCategory::query()->where('type', 'income')->first();
        $expenseCat = AccountingCategory::query()->where('type', 'expense')->first();

        // Two income rows totalling 10,000 this month
        AccountingTransaction::factory()->income()->create([
            'category_id' => $incomeCat->id,
            'amount_npr' => 6000,
            'occurred_on' => '2026-05-10',
        ]);
        AccountingTransaction::factory()->income()->create([
            'category_id' => $incomeCat->id,
            'amount_npr' => 4000,
            'occurred_on' => '2026-05-12',
        ]);
        // One expense
        AccountingTransaction::factory()->expense()->create([
            'category_id' => $expenseCat->id,
            'amount_npr' => 2500,
            'occurred_on' => '2026-05-11',
        ]);

        $component = Livewire::actingAs($admin, 'admin')
            ->test(Dashboard::class)
            ->assertOk();

        $kpis = $component->viewData('kpis');
        $this->assertEqualsWithDelta(10000.0, $kpis['this_month_income']['value'], 0.01);
        $this->assertEqualsWithDelta(2500.0, $kpis['this_month_expense']['value'], 0.01);
        $this->assertEqualsWithDelta(7500.0, $kpis['this_month_net']['value'], 0.01);
    }

    public function test_dashboard_line_chart_has_12_month_buckets(): void
    {
        $admin = $this->adminWithAccountingView();
        $this->seed(AccountingSystemCategoriesSeeder::class);

        $component = Livewire::actingAs($admin, 'admin')
            ->test(Dashboard::class)
            ->assertOk();

        $lineData = $component->viewData('lineData');
        $this->assertCount(12, $lineData['categories']);
        $this->assertCount(12, $lineData['income']);
        $this->assertCount(12, $lineData['expense']);
    }

    public function test_dashboard_denied_without_permission(): void
    {
        $this->seed(AccountingPermissionsSeeder::class);
        $admin = AdminUser::factory()->create(['is_active' => true]);

        Livewire::actingAs($admin, 'admin')
            ->test(Dashboard::class)
            ->assertForbidden();
    }
}
