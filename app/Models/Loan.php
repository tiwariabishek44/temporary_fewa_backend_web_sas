<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Loan extends Model
{
    use HasFactory;
    use SoftDeletes;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_OVERDUE = 'overdue';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_CANCELLED = 'cancelled';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'loan_number',
        'member_id',
        'user_id',
        'principal_amount',
        'annual_interest_rate',
        'duration_months',
        'loan_repayment_frequency_id',
        'interval_unit',
        'interval_count',
        'installment_amount',
        'total_interest_amount',
        'total_payable_amount',
        'total_paid_amount',
        'outstanding_balance',
        'disbursement_date',
        'first_due_date',
        'last_due_date',
        'purpose',
        'status',
        'notes',
        'created_by_admin_id',
        'completed_at',
        'cancelled_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'disbursement_date' => 'date',
            'first_due_date' => 'date',
            'last_due_date' => 'date',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'duration_months' => 'integer',
            'interval_count' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $loan): void {
            if (empty($loan->loan_number)) {
                $loan->loan_number = self::generateLoanNumber();
            }
        });
    }

    private static function generateLoanNumber(): string
    {
        $year = now()->year;
        $last = self::withTrashed()
            ->where('loan_number', 'like', "LN-{$year}-%")
            ->count();

        return sprintf('LN-%d-%04d', $year, $last + 1);
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function createdByAdmin(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'created_by_admin_id');
    }

    public function repaymentFrequency(): BelongsTo
    {
        return $this->belongsTo(LoanRepaymentFrequency::class, 'loan_repayment_frequency_id');
    }

    public function installments(): HasMany
    {
        return $this->hasMany(LoanInstallment::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(LoanPayment::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    public function scopeOverdue(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_OVERDUE);
    }

    public function scopeCompleted(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_COMPLETED);
    }

    public function nextInstallment(): ?LoanInstallment
    {
        if ($this->relationLoaded('installments')) {
            return $this->installments
                ->where(fn (LoanInstallment $i) => $i->status !== 'paid')
                ->sortBy('due_date')
                ->first();
        }

        return $this->installments()
            ->whereNotIn('status', ['paid'])
            ->orderBy('due_date')
            ->first();
    }

    public function overdueInstallments()
    {
        return $this->installments()->where('status', LoanInstallment::STATUS_OVERDUE);
    }

    public function isFullyPaid(): bool
    {
        return $this->installments()->whereNotIn('status', ['paid'])->doesntExist();
    }

    public function recalculateTotals(): void
    {
        $totalPaid = $this->installments()->sum('paid_amount');
        $this->total_paid_amount = $totalPaid;
        $this->outstanding_balance = round((float) $this->total_payable_amount - $totalPaid, 2);
        $this->save();
    }

    public function markCompletedIfPaid(): void
    {
        if ($this->isFullyPaid()) {
            $this->update([
                'status' => self::STATUS_COMPLETED,
                'completed_at' => now(),
                'outstanding_balance' => '0.00',
            ]);
        }
    }
}
