<?php

namespace Tests\Feature\Livewire\Admin\Accounting;

use App\Livewire\Admin\Accounting\TransactionForm;
use App\Models\AccountingCategory;
use App\Models\AccountingTransaction;
use App\Models\AdminUser;
use App\Models\Permission;
use Database\Seeders\AccountingPermissionsSeeder;
use Database\Seeders\AccountingSystemCategoriesSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class TransactionFormTest extends TestCase
{
    use RefreshDatabase;

    private function adminWithPermissions(array $abilities = ['accounting.view', 'accounting.create', 'accounting.update', 'accounting.delete']): AdminUser
    {
        $this->seed(AccountingPermissionsSeeder::class);
        $admin = AdminUser::factory()->create(['is_active' => true]);
        $ids = Permission::query()->whereIn('name', $abilities)->pluck('id');
        $admin->permissions()->attach($ids);

        return $admin;
    }

    public function test_creates_income_transaction(): void
    {
        $admin = $this->adminWithPermissions();
        $this->seed(AccountingSystemCategoriesSeeder::class);

        $cat = AccountingCategory::query()->where('type', 'income')->first();

        Livewire::actingAs($admin, 'admin')
            ->test(TransactionForm::class)
            ->set('type', 'income')
            ->set('category_id', $cat->id)
            ->set('amount_npr', '1500.50')
            ->set('occurred_on', '2026-05-20')
            ->set('payee_or_payer', 'Test Donor')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('accounting_transactions', [
            'category_id' => $cat->id,
            'type' => 'income',
            'amount_npr' => '1500.50',
            'payee_or_payer' => 'Test Donor',
            'source' => 'manual',
            'recorded_by_admin_user_id' => $admin->id,
        ]);
    }

    public function test_creates_expense_transaction(): void
    {
        $admin = $this->adminWithPermissions();
        $this->seed(AccountingSystemCategoriesSeeder::class);

        $cat = AccountingCategory::query()->where('type', 'expense')->first();

        Livewire::actingAs($admin, 'admin')
            ->test(TransactionForm::class)
            ->set('type', 'expense')
            ->set('category_id', $cat->id)
            ->set('amount_npr', '8500')
            ->set('occurred_on', '2026-05-20')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('accounting_transactions', [
            'category_id' => $cat->id,
            'type' => 'expense',
            'amount_npr' => '8500.00',
        ]);
    }

    public function test_validates_required_fields(): void
    {
        $admin = $this->adminWithPermissions();
        $this->seed(AccountingSystemCategoriesSeeder::class);

        Livewire::actingAs($admin, 'admin')
            ->test(TransactionForm::class)
            ->set('amount_npr', '')
            ->set('category_id', null)
            ->call('save')
            ->assertHasErrors(['amount_npr', 'category_id']);
    }

    public function test_validates_positive_amount(): void
    {
        $admin = $this->adminWithPermissions();
        $this->seed(AccountingSystemCategoriesSeeder::class);
        $cat = AccountingCategory::query()->where('type', 'income')->first();

        Livewire::actingAs($admin, 'admin')
            ->test(TransactionForm::class)
            ->set('type', 'income')
            ->set('category_id', $cat->id)
            ->set('amount_npr', '0')
            ->set('occurred_on', '2026-05-01')
            ->call('save')
            ->assertHasErrors(['amount_npr']);
    }

    public function test_updates_manual_transaction(): void
    {
        $admin = $this->adminWithPermissions();
        $this->seed(AccountingSystemCategoriesSeeder::class);

        $cat = AccountingCategory::query()->where('type', 'income')->first();
        $tx = AccountingTransaction::factory()->income()->create([
            'category_id' => $cat->id,
            'amount_npr' => 100,
            'payee_or_payer' => 'Old',
        ]);

        Livewire::actingAs($admin, 'admin')
            ->test(TransactionForm::class, ['id' => $tx->id])
            ->set('payee_or_payer', 'New Donor')
            ->set('amount_npr', '999.99')
            ->call('save')
            ->assertHasNoErrors();

        $tx->refresh();
        $this->assertSame('New Donor', $tx->payee_or_payer);
        $this->assertSame('999.99', $tx->amount_npr);
    }

    public function test_rejects_edit_of_mirrored_row(): void
    {
        $admin = $this->adminWithPermissions();
        $this->seed(AccountingSystemCategoriesSeeder::class);

        $cat = AccountingCategory::query()->where('slug', AccountingCategory::SLUG_MEMBERSHIP_INCOME)->first();

        // Insert minimal payment row (bypassing FK constraints) to satisfy
        // accounting_transactions.source_payment_id. We don't need a real
        // invoice / membership_request — the test only exercises the
        // mirror-row read-only path.
        \DB::statement('SET FOREIGN_KEY_CHECKS = 0');
        $methodId = \DB::table('payment_methods')->insertGetId([
            'code' => 'test-'.uniqid(),
            'driver' => 'manual_slip',
            // Layer B (dynamic i18n): `name_en` is now a STORED generated column
            // (read-only); this raw insert BYPASSES the model + trait, so it must
            // write the canonical `name` JSON base column directly.
            'name' => json_encode(['en' => 'TestMethod'], JSON_UNESCAPED_UNICODE),
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $cols = \Schema::getColumnListing('payments');
        $row = array_fill_keys($cols, null);
        unset($row['id']);
        $row['invoice_id'] = 999;
        $row['payment_method_id'] = $methodId;
        $row['amount_npr'] = 1500;
        $row['status'] = 'succeeded';
        $row['method'] = 'cash';
        $row['source'] = 'manual';
        $row['submitted_by'] = 1; // FK disabled — bogus user id is fine
        $row['created_at'] = now();
        $row['updated_at'] = now();
        $paymentId = \DB::table('payments')->insertGetId($row);
        \DB::statement('SET FOREIGN_KEY_CHECKS = 1');

        $tx = AccountingTransaction::factory()->create([
            'type' => 'income',
            'category_id' => $cat->id,
            'amount_npr' => 1500,
            'source' => 'membership_payment',
            'source_payment_id' => $paymentId,
            'occurred_on' => '2026-05-10',
        ]);

        $component = Livewire::actingAs($admin, 'admin')
            ->test(TransactionForm::class, ['id' => $tx->id]);

        $this->assertTrue($component->get('isReadOnly'));

        $component->set('amount_npr', '9999')->call('save');

        $tx->refresh();
        $this->assertSame('1500.00', $tx->amount_npr);
    }

    public function test_void_action_soft_voids_transaction(): void
    {
        $admin = $this->adminWithPermissions();
        $this->seed(AccountingSystemCategoriesSeeder::class);

        $cat = AccountingCategory::query()->where('type', 'expense')->first();
        $tx = AccountingTransaction::factory()->expense()->create([
            'category_id' => $cat->id,
            'amount_npr' => 500,
        ]);

        Livewire::actingAs($admin, 'admin')
            ->test(TransactionForm::class, ['id' => $tx->id])
            ->set('void_reason', 'Duplicate entry')
            ->call('void')
            ->assertHasNoErrors();

        $tx->refresh();
        $this->assertNotNull($tx->voided_at);
        $this->assertSame('Duplicate entry', $tx->void_reason);
    }

    public function test_void_requires_reason(): void
    {
        $admin = $this->adminWithPermissions();
        $this->seed(AccountingSystemCategoriesSeeder::class);

        $cat = AccountingCategory::query()->where('type', 'expense')->first();
        $tx = AccountingTransaction::factory()->expense()->create([
            'category_id' => $cat->id,
            'amount_npr' => 500,
        ]);

        Livewire::actingAs($admin, 'admin')
            ->test(TransactionForm::class, ['id' => $tx->id])
            ->set('void_reason', '')
            ->call('void')
            ->assertHasErrors('void_reason');

        $tx->refresh();
        $this->assertNull($tx->voided_at);
    }

    public function test_receipt_file_upload_persists(): void
    {
        Storage::fake('local');

        $admin = $this->adminWithPermissions();
        $this->seed(AccountingSystemCategoriesSeeder::class);
        $cat = AccountingCategory::query()->where('type', 'expense')->first();

        $file = UploadedFile::fake()->create('receipt.pdf', 50, 'application/pdf');

        Livewire::actingAs($admin, 'admin')
            ->test(TransactionForm::class)
            ->set('type', 'expense')
            ->set('category_id', $cat->id)
            ->set('amount_npr', '120')
            ->set('occurred_on', '2026-05-20')
            ->set('receipt', $file)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseCount('files', 1);
        $tx = AccountingTransaction::query()->latest('id')->first();
        $this->assertNotNull($tx->receipt_file_id);
    }
}
