<?php

namespace Database\Factories;

use App\Models\AccountingCategory;
use App\Models\AccountingTransaction;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AccountingTransaction>
 */
class AccountingTransactionFactory extends Factory
{
    protected $model = AccountingTransaction::class;

    public function definition(): array
    {
        return [
            'type' => AccountingTransaction::TYPE_INCOME,
            'category_id' => AccountingCategory::factory()->income(),
            'amount_npr' => fake()->randomFloat(2, 100, 50000),
            'occurred_on' => fake()->dateTimeBetween('-6 months', 'now')->format('Y-m-d'),
            'reference_no' => null,
            'payee_or_payer' => fake()->name(),
            'payment_method_id' => null,
            'description' => fake()->optional()->sentence(),
            'description_ne' => null,
            'receipt_file_id' => null,
            'source' => AccountingTransaction::SOURCE_MANUAL,
            'source_payment_id' => null,
            'recorded_by_admin_user_id' => null,
            'voided_at' => null,
            'void_reason' => null,
        ];
    }

    public function income(): static
    {
        return $this->state([
            'type' => AccountingTransaction::TYPE_INCOME,
            'category_id' => AccountingCategory::factory()->income(),
        ]);
    }

    public function expense(): static
    {
        return $this->state([
            'type' => AccountingTransaction::TYPE_EXPENSE,
            'category_id' => AccountingCategory::factory()->expense(),
        ]);
    }

    public function voided(?string $reason = 'Voided in test'): static
    {
        return $this->state([
            'voided_at' => now(),
            'void_reason' => $reason,
        ]);
    }

    public function mirrored(int $paymentId): static
    {
        return $this->state([
            'source' => AccountingTransaction::SOURCE_MEMBERSHIP_PAYMENT,
            'source_payment_id' => $paymentId,
            'type' => AccountingTransaction::TYPE_INCOME,
        ]);
    }
}
