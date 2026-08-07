<?php

namespace Tests\Unit\Models;

use App\Models\AccountingCategory;
use App\Models\AccountingTransaction;
use App\Models\AdminUser;
use App\Models\File;
use App\Models\PaymentMethod;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class AccountingTransactionTest extends TestCase
{
    use RefreshDatabase;

    public function test_constants_are_defined(): void
    {
        $this->assertSame('income', AccountingTransaction::TYPE_INCOME);
        $this->assertSame('expense', AccountingTransaction::TYPE_EXPENSE);
        $this->assertSame('manual', AccountingTransaction::SOURCE_MANUAL);
        $this->assertSame('membership_payment', AccountingTransaction::SOURCE_MEMBERSHIP_PAYMENT);
    }

    public function test_category_relationship(): void
    {
        $tx = AccountingTransaction::factory()->income()->create();

        $this->assertInstanceOf(AccountingCategory::class, $tx->category);
    }

    public function test_payment_method_relationship(): void
    {
        $pm = PaymentMethod::create([
            'code' => 'test_method_'.uniqid(),
            'driver' => PaymentMethod::DRIVER_MANUAL_SLIP,
            'name_en' => 'Test method',
            'is_active' => true,
            'sort_order' => 1,
        ]);
        $tx = AccountingTransaction::factory()->income()->create(['payment_method_id' => $pm->id]);

        $this->assertSame($pm->id, $tx->paymentMethod->id);
    }

    public function test_receipt_file_relationship(): void
    {
        $file = File::factory()->create();
        $tx = AccountingTransaction::factory()->income()->create(['receipt_file_id' => $file->id]);

        $this->assertSame($file->id, $tx->receiptFile->id);
    }

    public function test_recorded_by_relationship(): void
    {
        $admin = AdminUser::factory()->create();
        $tx = AccountingTransaction::factory()->income()->create(['recorded_by_admin_user_id' => $admin->id]);

        $this->assertSame($admin->id, $tx->recordedBy->id);
    }

    public function test_not_voided_scope_excludes_voided(): void
    {
        AccountingTransaction::factory()->income()->create();
        AccountingTransaction::factory()->income()->voided()->create();

        $this->assertSame(1, AccountingTransaction::query()->notVoided()->count());
    }

    public function test_in_date_range_scope(): void
    {
        AccountingTransaction::factory()->income()->create(['occurred_on' => '2026-01-15']);
        AccountingTransaction::factory()->income()->create(['occurred_on' => '2026-03-10']);
        AccountingTransaction::factory()->income()->create(['occurred_on' => '2026-05-20']);

        $count = AccountingTransaction::query()
            ->inDateRange('2026-02-01', '2026-04-30')
            ->count();

        $this->assertSame(1, $count);
    }

    public function test_of_type_scope(): void
    {
        AccountingTransaction::factory()->income()->create();
        AccountingTransaction::factory()->expense()->create();

        $this->assertSame(1, AccountingTransaction::query()->ofType('income')->count());
        $this->assertSame(1, AccountingTransaction::query()->ofType('expense')->count());
    }

    public function test_manual_and_mirrored_scopes(): void
    {
        AccountingTransaction::factory()->income()->create();
        AccountingTransaction::factory()->income()->create([
            'source' => AccountingTransaction::SOURCE_MEMBERSHIP_PAYMENT,
            'source_payment_id' => null,
        ]);

        $this->assertSame(1, AccountingTransaction::query()->manual()->count());
        $this->assertSame(1, AccountingTransaction::query()->mirrored()->count());
    }

    public function test_is_mirrored_helper(): void
    {
        $manual = AccountingTransaction::factory()->income()->make();
        $mirrored = AccountingTransaction::factory()->income()->make([
            'source' => AccountingTransaction::SOURCE_MEMBERSHIP_PAYMENT,
        ]);

        $this->assertFalse($manual->isMirrored());
        $this->assertTrue($mirrored->isMirrored());
    }

    public function test_is_voided_helper(): void
    {
        $live = AccountingTransaction::factory()->income()->make();
        $voided = AccountingTransaction::factory()->income()->make(['voided_at' => now()]);

        $this->assertFalse($live->isVoided());
        $this->assertTrue($voided->isVoided());
    }

    public function test_amount_casts_to_decimal_string(): void
    {
        $tx = AccountingTransaction::factory()->income()->create(['amount_npr' => 1234.56]);

        $this->assertSame('1234.56', $tx->amount_npr);
    }
}
