<?php

namespace Tests\Unit\Services\Accounting;

use App\Models\AccountingCategory;
use App\Models\AccountingTransaction;
use App\Models\AdminUser;
use App\Services\Accounting\TransactionService;
use InvalidArgumentException;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class TransactionServiceTest extends TestCase
{
    use RefreshDatabase;

    private function service(): TransactionService
    {
        return app(TransactionService::class);
    }

    public function test_create_records_an_income_transaction(): void
    {
        $admin = AdminUser::factory()->create();
        $category = AccountingCategory::factory()->income()->create();

        $tx = $this->service()->create([
            'type' => 'income',
            'category_id' => $category->id,
            'amount_npr' => 1500.00,
            'occurred_on' => '2026-05-20',
            'description' => 'Donation from member',
        ], $admin);

        $this->assertNotNull($tx->id);
        $this->assertSame('income', $tx->type);
        $this->assertSame($category->id, $tx->category_id);
        $this->assertSame('1500.00', $tx->amount_npr);
        $this->assertSame($admin->id, $tx->recorded_by_admin_user_id);
        $this->assertSame(AccountingTransaction::SOURCE_MANUAL, $tx->source);
    }

    public function test_create_rejects_amount_zero_or_negative(): void
    {
        $admin = AdminUser::factory()->create();
        $category = AccountingCategory::factory()->income()->create();

        $this->expectException(InvalidArgumentException::class);

        $this->service()->create([
            'type' => 'income',
            'category_id' => $category->id,
            'amount_npr' => 0,
            'occurred_on' => '2026-05-20',
        ], $admin);
    }

    public function test_create_rejects_missing_required_field(): void
    {
        $admin = AdminUser::factory()->create();

        $this->expectException(InvalidArgumentException::class);

        $this->service()->create([
            'type' => 'income',
            'amount_npr' => 100,
            'occurred_on' => '2026-05-20',
        ], $admin);
    }

    public function test_create_rejects_category_type_mismatch(): void
    {
        $admin = AdminUser::factory()->create();
        $category = AccountingCategory::factory()->expense()->create();

        $this->expectException(InvalidArgumentException::class);

        $this->service()->create([
            'type' => 'income',
            'category_id' => $category->id,
            'amount_npr' => 100,
            'occurred_on' => '2026-05-20',
        ], $admin);
    }

    public function test_update_modifies_manual_transaction(): void
    {
        $admin = AdminUser::factory()->create();
        $tx = AccountingTransaction::factory()->income()->create(['amount_npr' => 100]);

        $updated = $this->service()->update($tx, [
            'amount_npr' => 250.50,
            'description' => 'updated note',
        ], $admin);

        $this->assertSame('250.50', $updated->amount_npr);
        $this->assertSame('updated note', $updated->description);
    }

    public function test_update_rejects_mirrored_transaction(): void
    {
        $admin = AdminUser::factory()->create();
        $tx = AccountingTransaction::factory()->income()->create([
            'source' => AccountingTransaction::SOURCE_MEMBERSHIP_PAYMENT,
            'source_payment_id' => null,
        ]);

        $this->expectException(InvalidArgumentException::class);
        $this->service()->update($tx, ['amount_npr' => 999], $admin);
    }

    public function test_update_rejects_voided_transaction(): void
    {
        $admin = AdminUser::factory()->create();
        $tx = AccountingTransaction::factory()->income()->voided()->create();

        $this->expectException(InvalidArgumentException::class);
        $this->service()->update($tx, ['amount_npr' => 999], $admin);
    }

    public function test_void_sets_voided_at_and_reason(): void
    {
        $admin = AdminUser::factory()->create();
        $tx = AccountingTransaction::factory()->income()->create();

        $voided = $this->service()->void($tx, 'Duplicate entry', $admin);

        $this->assertNotNull($voided->voided_at);
        $this->assertSame('Duplicate entry', $voided->void_reason);
    }

    public function test_void_requires_non_empty_reason(): void
    {
        $admin = AdminUser::factory()->create();
        $tx = AccountingTransaction::factory()->income()->create();

        $this->expectException(InvalidArgumentException::class);
        $this->service()->void($tx, '   ', $admin);
    }

    public function test_void_is_idempotent_on_already_voided_row(): void
    {
        $admin = AdminUser::factory()->create();
        $tx = AccountingTransaction::factory()->income()->voided('first')->create();
        $originalVoidAt = $tx->voided_at;

        $result = $this->service()->void($tx, 'second', $admin);

        $this->assertSame($originalVoidAt->toDateTimeString(), $result->voided_at->toDateTimeString());
        $this->assertSame('first', $result->void_reason);
    }
}
