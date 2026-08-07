<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Invoice extends Model
{
    public const STATUS_DRAFT = 'draft';

    public const STATUS_ISSUED = 'issued';

    public const STATUS_PAID = 'paid';

    public const STATUS_VOID = 'void';

    protected $fillable = [
        'membership_request_id',
        'member_id',
        'membership_term_id',
        'renewal_for_membership_id',
        'payment_method_id',
        'amount_npr',
        'status',
        'invoice_type',
        'issued_at',
        'scheduled_for',
        'issued_by',
        'marked_paid_by',
        'due_at',
        'paid_at',
        'marked_paid_at',
        'voided_at',
        'voided_reason',
        'reference_no',
        'notes',
        'manual_payment_note',
        'pdf_file_id',
    ];

    protected $casts = [
        'amount_npr' => 'decimal:2',
        'issued_at' => 'datetime',
        'scheduled_for' => 'datetime',
        'due_at' => 'datetime',
        'paid_at' => 'datetime',
        'marked_paid_at' => 'datetime',
        'voided_at' => 'datetime',
    ];

    public function membershipRequest(): BelongsTo
    {
        return $this->belongsTo(MembershipRequest::class);
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function membershipTerm(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'membership_term_id');
    }

    public function renewalForMembership(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'renewal_for_membership_id');
    }

    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'issued_by');
    }

    public function markedPaidBy(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'marked_paid_by');
    }

    public function pdfFile(): BelongsTo
    {
        return $this->belongsTo(File::class, 'pdf_file_id');
    }
}
