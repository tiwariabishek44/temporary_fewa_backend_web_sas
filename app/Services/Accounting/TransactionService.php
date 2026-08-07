<?php

namespace App\Services\Accounting;

use App\Models\AccountingCategory;
use App\Models\AccountingTransaction;
use App\Models\AdminUser;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Centralises business logic for staff-entered accounting transactions.
 *
 * Mirror rows (source = membership_payment) bypass this service — they are
 * created/voided by MirrorMembershipPaymentService. This service treats them
 * as read-only and refuses edit/void.
 */
class TransactionService
{
    /**
     * Create a manual income/expense transaction.
     *
     * Required keys: type, category_id, amount_npr, occurred_on.
     * Optional: reference_no, payee_or_payer, payment_method_id, description,
     * description_ne, receipt_file_id.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, AdminUser $admin): AccountingTransaction
    {
        $this->assertCreatePayload($data);

        $category = AccountingCategory::query()->findOrFail($data['category_id']);

        if ($category->type !== $data['type']) {
            throw new InvalidArgumentException('Category type does not match transaction type.');
        }

        return DB::transaction(function () use ($data, $admin, $category): AccountingTransaction {
            return AccountingTransaction::query()->create([
                'type' => $category->type,
                'category_id' => $category->id,
                'amount_npr' => $data['amount_npr'],
                'occurred_on' => $data['occurred_on'],
                'reference_no' => $data['reference_no'] ?? null,
                'payee_or_payer' => $data['payee_or_payer'] ?? null,
                'payment_method_id' => $data['payment_method_id'] ?? null,
                'description' => $data['description'] ?? null,
                'description_ne' => $data['description_ne'] ?? null,
                'receipt_file_id' => $data['receipt_file_id'] ?? null,
                'source' => AccountingTransaction::SOURCE_MANUAL,
                'source_payment_id' => null,
                'recorded_by_admin_user_id' => $admin->id,
            ]);
        });
    }

    /**
     * Update a manual transaction. Mirrored rows reject all edits.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(AccountingTransaction $transaction, array $data, AdminUser $admin): AccountingTransaction
    {
        if ($transaction->isMirrored()) {
            throw new InvalidArgumentException('Mirrored transactions cannot be edited.');
        }

        if ($transaction->isVoided()) {
            throw new InvalidArgumentException('Voided transactions cannot be edited.');
        }

        // Allow category swap, but enforce type symmetry if category provided.
        if (isset($data['category_id'])) {
            $category = AccountingCategory::query()->findOrFail($data['category_id']);
            $data['type'] = $category->type;
        }

        $allowed = [
            'type', 'category_id', 'amount_npr', 'occurred_on', 'reference_no',
            'payee_or_payer', 'payment_method_id', 'description', 'description_ne',
            'receipt_file_id',
        ];

        $payload = array_intersect_key($data, array_flip($allowed));

        return DB::transaction(function () use ($transaction, $payload): AccountingTransaction {
            $transaction->fill($payload)->save();

            return $transaction->fresh();
        });
    }

    /**
     * Soft-void a transaction. Requires a non-empty reason.
     */
    public function void(AccountingTransaction $transaction, string $reason, AdminUser $admin): AccountingTransaction
    {
        $reason = trim($reason);

        if ($reason === '') {
            throw new InvalidArgumentException('Void reason is required.');
        }

        if ($transaction->isVoided()) {
            return $transaction;
        }

        $transaction->forceFill([
            'voided_at' => now(),
            'void_reason' => $reason,
        ])->save();

        return $transaction->fresh();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function assertCreatePayload(array $data): void
    {
        foreach (['type', 'category_id', 'amount_npr', 'occurred_on'] as $key) {
            if (! array_key_exists($key, $data) || $data[$key] === null || $data[$key] === '') {
                throw new InvalidArgumentException("Missing required field: {$key}");
            }
        }

        if (! in_array($data['type'], [AccountingTransaction::TYPE_INCOME, AccountingTransaction::TYPE_EXPENSE], true)) {
            throw new InvalidArgumentException('Invalid transaction type.');
        }

        if ((float) $data['amount_npr'] <= 0) {
            throw new InvalidArgumentException('Amount must be greater than zero.');
        }
    }
}
