<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Payment extends Model
{
    public const STATUS_PENDING_REVIEW = 'pending_review';

    public const STATUS_SUCCEEDED = 'succeeded';

    public const STATUS_FAILED = 'failed';

    public const STATUS_REVERSED = 'reversed';

    public const METHOD_MANUAL_SLIP = 'manual_slip';

    public const METHOD_GATEWAY_CARD = 'gateway_card';

    public const METHOD_ADMIN_OVERRIDE = 'admin_override';

    public const SOURCE_MANUAL_SLIP = 'manual_slip';

    public const SOURCE_GATEWAY = 'gateway';

    public const SOURCE_ADMIN_OVERRIDE = 'admin_override';

    protected $fillable = [
        'invoice_id',
        'payment_method_id',
        'payment_method_account_id',
        'method',
        'source',
        'amount_npr',
        'status',
        'review_channel',
        'txn_ref',
        'slip_path',
        'slip_file_id',
        'slip_original_name',
        'slip_mime',
        'slip_size',
        'submitted_by',
        'submitted_at',
        'reviewed_by',
        'reviewed_at',
        'review_notes',
        'receipt_file_id',
        'status_last_checked_at',
    ];

    protected $casts = [
        'amount_npr' => 'decimal:2',
        'submitted_at' => 'datetime',
        'reviewed_at' => 'datetime',
        'status_last_checked_at' => 'datetime',
    ];

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class);
    }

    public function paymentMethodAccount(): BelongsTo
    {
        return $this->belongsTo(PaymentMethodAccount::class);
    }

    public function submittedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'reviewed_by');
    }

    public function slipFile(): BelongsTo
    {
        return $this->belongsTo(File::class, 'slip_file_id');
    }

    public function receiptFile(): BelongsTo
    {
        return $this->belongsTo(File::class, 'receipt_file_id');
    }

    /**
     * Reverse lookup to the accounting mirror row created by
     * MirrorMembershipPaymentService. Returns at most one row thanks to the
     * unique partial index on (source, source_payment_id).
     */
    public function accountingMirror(): HasOne
    {
        return $this->hasOne(AccountingTransaction::class, 'source_payment_id')
            ->where('source', AccountingTransaction::SOURCE_MEMBERSHIP_PAYMENT);
    }
}
