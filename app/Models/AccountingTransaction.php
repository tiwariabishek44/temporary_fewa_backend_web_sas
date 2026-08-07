<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AccountingTransaction extends Model
{
    use HasFactory;

    public const TYPE_INCOME = 'income';

    public const TYPE_EXPENSE = 'expense';

    public const SOURCE_MANUAL = 'manual';

    public const SOURCE_MEMBERSHIP_PAYMENT = 'membership_payment';

    protected $fillable = [
        'type',
        'category_id',
        'amount_npr',
        'occurred_on',
        'reference_no',
        'payee_or_payer',
        'payment_method_id',
        'description',
        'description_ne',
        'receipt_file_id',
        'source',
        'source_payment_id',
        'recorded_by_admin_user_id',
        'voided_at',
        'void_reason',
    ];

    protected $casts = [
        'amount_npr' => 'decimal:2',
        'occurred_on' => 'date',
        'voided_at' => 'datetime',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(AccountingCategory::class, 'category_id');
    }

    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class);
    }

    public function receiptFile(): BelongsTo
    {
        return $this->belongsTo(File::class, 'receipt_file_id');
    }

    public function sourcePayment(): BelongsTo
    {
        return $this->belongsTo(Payment::class, 'source_payment_id');
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'recorded_by_admin_user_id');
    }

    public function scopeNotVoided(Builder $query): Builder
    {
        return $query->whereNull('voided_at');
    }

    public function scopeInDateRange(Builder $query, ?string $from = null, ?string $to = null): Builder
    {
        if ($from !== null) {
            $query->where('occurred_on', '>=', $from);
        }

        if ($to !== null) {
            $query->where('occurred_on', '<=', $to);
        }

        return $query;
    }

    public function scopeOfType(Builder $query, string $type): Builder
    {
        return $query->where('type', $type);
    }

    public function scopeManual(Builder $query): Builder
    {
        return $query->where('source', self::SOURCE_MANUAL);
    }

    public function scopeMirrored(Builder $query): Builder
    {
        return $query->where('source', self::SOURCE_MEMBERSHIP_PAYMENT);
    }

    public function isMirrored(): bool
    {
        return $this->source === self::SOURCE_MEMBERSHIP_PAYMENT;
    }

    public function isVoided(): bool
    {
        return $this->voided_at !== null;
    }
}
