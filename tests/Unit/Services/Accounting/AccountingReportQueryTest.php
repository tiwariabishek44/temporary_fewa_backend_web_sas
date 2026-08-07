<?php

namespace Tests\Unit\Services\Accounting;

use App\Models\AccountingCategory;
use App\Models\AccountingTransaction;
use App\Services\Accounting\AccountingReportQuery;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class AccountingReportQueryTest extends TestCase
{
    use RefreshDatabase;

    private function service(): AccountingReportQuery
    {
        return app(AccountingReportQuery::class);
    }

    private function seedSampleData(): void
    {
        $incomeCat = AccountingCategory::factory()->income()->create(['name_en' => 'Donations']);
        $expenseCat = AccountingCategory::factory()->expense()->create(['name_en' => 'Rent']);

        AccountingTransaction::factory()->create([
            'type' => 'income',
            'category_id' => $incomeCat->id,
            'amount_npr' => 1000,
            'occurred_on' => '2026-03-15',
        ]);
        AccountingTransaction::factory()->create([
            'type' => 'income',
            'category_id' => $incomeCat->id,
            'amount_npr' => 500,
            'occurred_on' => '2026-04-10',
        ]);
        AccountingTransaction::factory()->create([
            'type' => 'expense',
            'category_id' => $expenseCat->id,
            'amount_npr' => 300,
            'occurred_on' => '2026-03-20',
        ]);
        AccountingTransaction::factory()->create([
            'type' => 'expense',
            'category_id' => $expenseCat->id,
            'amount_npr' => 200,
            'occurred_on' => '2026-05-01',
        ]);
    }

    public function test_metrics_computes_income_expense_net(): void
    {
        $this->seedSampleData();

        $m = $this->service()->metrics();

        $this->assertSame(1500.0, $m['income_total']);
        $this->assertSame(500.0, $m['expense_total']);
        $this->assertSame(1000.0, $m['net']);
        $this->assertSame(2, $m['income_count']);
        $this->assertSame(2, $m['expense_count']);
    }

    public function test_metrics_excludes_voided_by_default(): void
    {
        $cat = AccountingCategory::factory()->income()->create();
        AccountingTransaction::factory()->create([
            'type' => 'income',
            'category_id' => $cat->id,
            'amount_npr' => 100,
            'occurred_on' => '2026-04-01',
        ]);
        AccountingTransaction::factory()->voided()->create([
            'type' => 'income',
            'category_id' => $cat->id,
            'amount_npr' => 999,
            'occurred_on' => '2026-04-01',
        ]);

        $m = $this->service()->metrics();

        $this->assertSame(100.0, $m['income_total']);
        $this->assertSame(1, $m['income_count']);
    }

    public function test_metrics_filters_by_date_range(): void
    {
        $this->seedSampleData();

        $m = $this->service()->metrics([
            'from' => '2026-04-01',
            'to' => '2026-04-30',
        ]);

        $this->assertSame(500.0, $m['income_total']);
        $this->assertSame(0.0, $m['expense_total']);
    }

    public function test_metrics_filters_by_type(): void
    {
        $this->seedSampleData();

        $m = $this->service()->metrics(['type' => 'expense']);

        $this->assertSame(500.0, $m['expense_total']);
        $this->assertSame(0.0, $m['income_total']);
    }

    public function test_metrics_counts_mirrored(): void
    {
        $cat = AccountingCategory::factory()->income()->create();
        AccountingTransaction::factory()->create([
            'type' => 'income',
            'category_id' => $cat->id,
            'amount_npr' => 100,
            'occurred_on' => '2026-04-01',
            'source' => AccountingTransaction::SOURCE_MEMBERSHIP_PAYMENT,
            'source_payment_id' => null,
        ]);
        AccountingTransaction::factory()->create([
            'type' => 'income',
            'category_id' => $cat->id,
            'amount_npr' => 200,
            'occurred_on' => '2026-04-01',
        ]);

        $m = $this->service()->metrics();

        $this->assertSame(1, $m['mirrored_count']);
    }

    public function test_by_category_aggregates_per_category(): void
    {
        $this->seedSampleData();

        $rows = $this->service()->byCategory()->all();

        $this->assertCount(2, $rows);
        $first = $rows[0];
        $this->assertSame(1500.0, $first['total']);
        $this->assertSame('Donations', $first['name_en']);
    }

    public function test_by_month_returns_monthly_buckets(): void
    {
        $this->seedSampleData();

        $rows = $this->service()->byMonth();

        $months = $rows->pluck('month')->all();
        $this->assertContains('2026-03', $months);
        $this->assertContains('2026-04', $months);
        $this->assertContains('2026-05', $months);

        $march = $rows->firstWhere('month', '2026-03');
        $this->assertSame(1000.0, $march['income']);
        $this->assertSame(300.0, $march['expense']);
        $this->assertSame(700.0, $march['net']);
    }

    public function test_transactions_returns_filtered_builder(): void
    {
        $this->seedSampleData();

        $count = $this->service()->transactions(['type' => 'income'])->count();

        $this->assertSame(2, $count);
    }

    public function test_include_mirrored_false_excludes_mirror_rows(): void
    {
        $cat = AccountingCategory::factory()->income()->create();
        AccountingTransaction::factory()->create([
            'type' => 'income',
            'category_id' => $cat->id,
            'amount_npr' => 100,
            'occurred_on' => '2026-04-01',
            'source' => AccountingTransaction::SOURCE_MEMBERSHIP_PAYMENT,
            'source_payment_id' => null,
        ]);
        AccountingTransaction::factory()->create([
            'type' => 'income',
            'category_id' => $cat->id,
            'amount_npr' => 200,
            'occurred_on' => '2026-04-01',
        ]);

        $m = $this->service()->metrics(['include_mirrored' => false]);

        $this->assertSame(200.0, $m['income_total']);
    }
}
