<?php

namespace Tests\Feature\Livewire\Admin\Accounting;

use App\Livewire\Admin\Accounting\ReportPage;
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

class ReportPageTest extends TestCase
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

    private function adminWithReportsAndExport(): AdminUser
    {
        $this->seed(AccountingPermissionsSeeder::class);
        $admin = AdminUser::factory()->create(['is_active' => true]);
        $ids = Permission::query()->whereIn('name', ['accounting.view_reports', 'accounting.export'])->pluck('id');
        $admin->permissions()->attach($ids);

        return $admin;
    }

    public function test_renders_summary_metrics(): void
    {
        $admin = $this->adminWithReportsAndExport();
        $this->seed(AccountingSystemCategoriesSeeder::class);

        $income = AccountingCategory::query()->where('type', 'income')->first();
        $expense = AccountingCategory::query()->where('type', 'expense')->first();

        AccountingTransaction::factory()->income()->create([
            'category_id' => $income->id,
            'amount_npr' => 5000,
            'occurred_on' => '2026-05-10',
        ]);
        AccountingTransaction::factory()->expense()->create([
            'category_id' => $expense->id,
            'amount_npr' => 1500,
            'occurred_on' => '2026-05-12',
        ]);

        $component = Livewire::actingAs($admin, 'admin')
            ->test(ReportPage::class)
            ->assertOk();

        $metrics = $component->viewData('metrics');
        $this->assertEqualsWithDelta(5000.0, $metrics['income_total'], 0.01);
        $this->assertEqualsWithDelta(1500.0, $metrics['expense_total'], 0.01);
        $this->assertEqualsWithDelta(3500.0, $metrics['net'], 0.01);
    }

    public function test_period_preset_switches_to_fiscal_year(): void
    {
        $admin = $this->adminWithReportsAndExport();
        $this->seed(AccountingSystemCategoriesSeeder::class);

        $income = AccountingCategory::query()->where('type', 'income')->first();
        AccountingTransaction::factory()->income()->create([
            'category_id' => $income->id,
            'amount_npr' => 100,
            'occurred_on' => '2026-01-15',
        ]);

        $component = Livewire::actingAs($admin, 'admin')
            ->test(ReportPage::class)
            ->set('rangePreset', 'fiscal_year')
            ->assertOk();

        $byMonth = $component->viewData('byMonth');
        $this->assertGreaterThanOrEqual(1, $byMonth->count());
    }

    public function test_csv_export_includes_category_rows(): void
    {
        $admin = $this->adminWithReportsAndExport();
        $this->seed(AccountingSystemCategoriesSeeder::class);

        $income = AccountingCategory::query()->where('type', 'income')->first();
        AccountingTransaction::factory()->income()->create([
            'category_id' => $income->id,
            'amount_npr' => 250,
            'occurred_on' => '2026-05-10',
        ]);

        $component = Livewire::actingAs($admin, 'admin')->test(ReportPage::class);
        $instance = $component->instance();

        $response = $instance->exportCsv();
        $this->assertInstanceOf(\Symfony\Component\HttpFoundation\StreamedResponse::class, $response);

        ob_start();
        $response->sendContent();
        $content = ob_get_clean();

        $this->assertStringContainsString('250.00', $content);
        $this->assertStringContainsString('income', $content);
    }

    public function test_denied_without_view_reports_permission(): void
    {
        $this->seed(AccountingPermissionsSeeder::class);
        $admin = AdminUser::factory()->create(['is_active' => true]);

        Livewire::actingAs($admin, 'admin')
            ->test(ReportPage::class)
            ->assertForbidden();
    }
}
