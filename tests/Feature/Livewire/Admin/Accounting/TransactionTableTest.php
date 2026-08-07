<?php

namespace Tests\Feature\Livewire\Admin\Accounting;

use App\Livewire\Admin\Accounting\TransactionTable;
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

class TransactionTableTest extends TestCase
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

    private function adminWithViewExport(): AdminUser
    {
        $this->seed(AccountingPermissionsSeeder::class);
        $admin = AdminUser::factory()->create(['is_active' => true]);
        $ids = Permission::query()->whereIn('name', ['accounting.view', 'accounting.export'])->pluck('id');
        $admin->permissions()->attach($ids);

        return $admin;
    }

    public function test_renders_and_lists_transactions(): void
    {
        $admin = $this->adminWithViewExport();
        $this->seed(AccountingSystemCategoriesSeeder::class);

        $cat = AccountingCategory::query()->where('type', 'income')->first();
        AccountingTransaction::factory()->income()->create([
            'category_id' => $cat->id,
            'amount_npr' => 1234,
            'occurred_on' => '2026-05-10',
            'payee_or_payer' => 'Hari Bahadur',
        ]);

        Livewire::actingAs($admin, 'admin')
            ->test(TransactionTable::class)
            ->assertOk()
            ->assertSee('Hari Bahadur')
            ->assertSee('1,234.00');
    }

    public function test_filter_by_type(): void
    {
        $admin = $this->adminWithViewExport();
        $this->seed(AccountingSystemCategoriesSeeder::class);

        $income = AccountingCategory::query()->where('type', 'income')->first();
        $expense = AccountingCategory::query()->where('type', 'expense')->first();

        AccountingTransaction::factory()->income()->create([
            'category_id' => $income->id,
            'payee_or_payer' => 'UNIQ-INCOME',
            'occurred_on' => '2026-05-10',
        ]);
        AccountingTransaction::factory()->expense()->create([
            'category_id' => $expense->id,
            'payee_or_payer' => 'UNIQ-EXPENSE',
            'occurred_on' => '2026-05-10',
        ]);

        Livewire::actingAs($admin, 'admin')
            ->test(TransactionTable::class)
            ->set('type', 'expense')
            ->assertSee('UNIQ-EXPENSE')
            ->assertDontSee('UNIQ-INCOME');
    }

    public function test_search_matches_payee(): void
    {
        $admin = $this->adminWithViewExport();
        $this->seed(AccountingSystemCategoriesSeeder::class);
        $cat = AccountingCategory::query()->where('type', 'income')->first();

        AccountingTransaction::factory()->income()->create([
            'category_id' => $cat->id,
            'payee_or_payer' => 'NEEDLE',
            'occurred_on' => '2026-05-10',
        ]);
        AccountingTransaction::factory()->income()->create([
            'category_id' => $cat->id,
            'payee_or_payer' => 'HAYSTACK',
            'occurred_on' => '2026-05-10',
        ]);

        Livewire::actingAs($admin, 'admin')
            ->test(TransactionTable::class)
            ->set('search', 'NEEDLE')
            ->assertSee('NEEDLE')
            ->assertDontSee('HAYSTACK');
    }

    public function test_csv_export_returns_streamed_response_with_headers(): void
    {
        $admin = $this->adminWithViewExport();
        $this->seed(AccountingSystemCategoriesSeeder::class);
        $cat = AccountingCategory::query()->where('type', 'income')->first();
        AccountingTransaction::factory()->income()->create([
            'category_id' => $cat->id,
            'amount_npr' => 500,
            'occurred_on' => '2026-05-10',
            'payee_or_payer' => 'CSV-Test',
        ]);

        // Pull the StreamedResponse directly so we can buffer & inspect it.
        $admin->setRelation('roles', collect());
        $component = Livewire::actingAs($admin, 'admin')->test(TransactionTable::class);
        $instance = $component->instance();

        $response = $instance->exportCsv();
        $this->assertInstanceOf(\Symfony\Component\HttpFoundation\StreamedResponse::class, $response);

        ob_start();
        $response->sendContent();
        $content = ob_get_clean();

        $this->assertStringContainsString('CSV-Test', $content);
        $this->assertStringContainsString('500.00', $content);
    }

    public function test_clear_filters_resets_state(): void
    {
        $admin = $this->adminWithViewExport();
        $this->seed(AccountingSystemCategoriesSeeder::class);

        Livewire::actingAs($admin, 'admin')
            ->test(TransactionTable::class)
            ->set('type', 'expense')
            ->set('search', 'abc')
            ->call('clearFilters')
            ->assertSet('type', 'all')
            ->assertSet('search', '')
            ->assertSet('rangePreset', 'this_month');
    }

    public function test_denied_without_view_permission(): void
    {
        $this->seed(AccountingPermissionsSeeder::class);
        $admin = AdminUser::factory()->create(['is_active' => true]);

        Livewire::actingAs($admin, 'admin')
            ->test(TransactionTable::class)
            ->assertForbidden();
    }
}
