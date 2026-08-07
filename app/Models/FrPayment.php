<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FrPayment extends Model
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

    protected $table = 'fr_payments';

    protected $fillable = [
        'fr_donation_id',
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
    ];

    protected $casts = [
        'amount_npr' => 'decimal:2',
        'submitted_at' => 'datetime',
        'reviewed_at' => 'datetime',
    ];

    public function donation(): BelongsTo
    {
        return $this->belongsTo(FrDonation::class, 'fr_donation_id');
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
}
