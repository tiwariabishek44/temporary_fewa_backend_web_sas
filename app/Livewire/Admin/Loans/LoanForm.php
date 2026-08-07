<?php

namespace App\Livewire\Admin\Loans;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\Loan;
use App\Models\LoanInstallment;
use App\Models\LoanRepaymentFrequency;
use App\Models\Member;
use App\Services\Loans\LoanPaymentService;
use App\Services\Loans\LoanScheduleCalculator;
use App\Services\Loans\LoanStatusReconciler;
use App\Services\Notifications\NotificationDispatcher;
use App\Support\Permissions\PermissionHelper;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

class LoanForm extends Component
{
    use InteractsWithToasts;

    public string $memberQuery = '';

    public ?int $memberId = null;

    public string $memberDisplayName = '';

    /** @var list<array<string, mixed>> */
    public array $memberResults = [];

    public string $principalAmount = '';

    public string $annualInterestRate = '';

    /** Number of installments (drives the schedule together with the frequency). */
    public int $numberOfInstallments = 12;

    /** Selected repayment frequency lookup row. */
    public ?int $repaymentFrequencyId = null;

    public string $disbursementDate = '';

    public string $firstDueDate = '';

    public string $purpose = '';

    public string $notes = '';

    /** Lump sum already repaid by the member (for loans taken in the past). */
    public string $amountAlreadyPaid = '';

    /** Payment date stamped on the synthetic opening-balance payment. */
    public string $paidAsOfDate = '';

    /** @var list<array<string, mixed>> */
    public array $schedulePreview = [];

    public string $previewTotalPayable = '';

    public string $previewTotalInterest = '';

    public string $previewInstallmentAmount = '';

    public string $previewAlreadyPaid = '';

    public string $previewOutstanding = '';

    public string $previewStatusOnSave = '';

    public function mount(): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'loans.create'), 403);

        $this->disbursementDate = now()->toDateString();
        $this->firstDueDate = now()->addMonth()->toDateString();
        $this->paidAsOfDate = now()->toDateString();

        // Preselect the default monthly frequency if available so the form is
        // valid out of the box for the common case.
        $this->repaymentFrequencyId = LoanRepaymentFrequency::query()
            ->active()
            ->where('interval_unit', LoanRepaymentFrequency::UNIT_MONTHS)
            ->where('interval_count', 1)
            ->value('id')
            ?? LoanRepaymentFrequency::query()->active()->orderBy('sort_order')->value('id');
    }

    public function updatedMemberQuery(): void
    {
        $query = trim($this->memberQuery);

        if ($query === '') {
            $this->memberResults = [];

            return;
        }

        $this->memberResults = Member::query()
            ->with('user')
            ->where(function (Builder $q) use ($query): void {
                $q->where('member_code', 'like', '%'.$query.'%')
                    ->orWhereHas('user', function (Builder $uq) use ($query): void {
                        $uq->where('name', 'like', '%'.$query.'%')
                            ->orWhere('email', 'like', '%'.$query.'%');
                    });
            })
            ->limit(7)
            ->get()
            ->map(fn (Member $m) => [
                'id' => $m->id,
                'display' => ($m->member_code ?? '—').' — '.($m->user?->name ?? '—'),
                'name' => $m->user?->name,
            ])
            ->all();
    }

    public function selectMember(int $memberId): void
    {
        $member = Member::with('user')->findOrFail($memberId);
        $this->memberId = $member->id;
        $this->memberDisplayName = ($member->member_code ?? '—').' — '.($member->user?->name ?? '—');
        $this->memberQuery = '';
        $this->memberResults = [];
    }

    public function clearMember(): void
    {
        $this->memberId = null;
        $this->memberDisplayName = '';
        $this->memberQuery = '';
        $this->memberResults = [];
        $this->schedulePreview = [];
        $this->previewTotalPayable = '';
        $this->previewTotalInterest = '';
        $this->previewInstallmentAmount = '';
        $this->previewAlreadyPaid = '';
        $this->previewOutstanding = '';
        $this->previewStatusOnSave = '';
    }

    public function recalculate(): void
    {
        $this->schedulePreview = [];
        $this->previewTotalPayable = '';
        $this->previewTotalInterest = '';
        $this->previewInstallmentAmount = '';
        $this->previewAlreadyPaid = '';
        $this->previewOutstanding = '';
        $this->previewStatusOnSave = '';

        // Use === '' for the rate, not falsiness: a 0% loan ('0') is valid and
        // must still render a preview (PHP treats the string '0' as falsy).
        if (! $this->principalAmount || $this->annualInterestRate === '' || ! $this->numberOfInstallments || ! $this->firstDueDate) {
            return;
        }

        try {
            $frequency = $this->resolveFrequency();
            $calculator = new LoanScheduleCalculator;
            $schedule = $calculator->calculate(
                (float) $this->principalAmount,
                (float) $this->annualInterestRate,
                (int) $this->numberOfInstallments,
                Carbon::parse($this->firstDueDate),
                $frequency['interval_unit'],
                $frequency['interval_count'],
            );

            $totalPayable = $calculator->totalPayable($schedule);
            $alreadyPaid = max(0.0, (float) ($this->amountAlreadyPaid ?: 0));
            $today = now()->toDateString();

            // Simulate FIFO allocation of the already-paid amount across rows so
            // the preview matches what save() will actually store. Cosmetic only.
            $remainingToAllocate = $alreadyPaid;
            $anyOverdue = false;

            foreach ($schedule as &$row) {
                $installment = (float) $row['installment_amount'];
                $apply = min($remainingToAllocate, $installment);
                $remainingToAllocate = round($remainingToAllocate - $apply, 2);

                $paid = round($apply, 2);
                $remaining = round($installment - $apply, 2);
                $isPast = $row['due_date'] < $today;

                if ($remaining <= 0) {
                    $status = LoanInstallment::STATUS_PAID;
                } elseif ($isPast) {
                    $status = LoanInstallment::STATUS_OVERDUE;
                    $anyOverdue = true;
                } elseif ($paid > 0) {
                    $status = LoanInstallment::STATUS_PARTIALLY_PAID;
                } else {
                    $status = LoanInstallment::STATUS_UPCOMING;
                }

                $row['paid_preview'] = $paid;
                $row['remaining_preview'] = $remaining;
                $row['status_preview'] = $status;
            }
            unset($row);

            $outstanding = round($totalPayable - $alreadyPaid, 2);

            $this->schedulePreview = $schedule;
            $this->previewTotalPayable = number_format($totalPayable, 2);
            $this->previewTotalInterest = number_format($calculator->totalInterest($schedule), 2);
            $this->previewInstallmentAmount = number_format($schedule[0]['installment_amount'] ?? 0, 2);
            $this->previewAlreadyPaid = number_format($alreadyPaid, 2);
            $this->previewOutstanding = number_format(max(0.0, $outstanding), 2);

            if ($outstanding <= 0.0) {
                $this->previewStatusOnSave = Loan::STATUS_COMPLETED;
            } elseif ($anyOverdue) {
                $this->previewStatusOnSave = Loan::STATUS_OVERDUE;
            } else {
                $this->previewStatusOnSave = Loan::STATUS_ACTIVE;
            }
        } catch (\Throwable) {
            // Invalid inputs, no preview
        }
    }

    public function updatedPrincipalAmount(): void
    {
        $this->recalculate();
    }

    public function updatedAnnualInterestRate(): void
    {
        $this->recalculate();
    }

    public function updatedNumberOfInstallments(): void
    {
        $this->recalculate();
    }

    public function updatedFirstDueDate(): void
    {
        $this->recalculate();
    }

    public function updatedRepaymentFrequencyId(): void
    {
        $this->recalculate();
    }

    public function updatedAmountAlreadyPaid(): void
    {
        $this->recalculate();
    }

    public function updatedPaidAsOfDate(): void
    {
        $this->recalculate();
    }

    public function save(): void
    {
        // Re-check on the action itself: Livewire wire requests do not
        // re-traverse the route's permission middleware.
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'loans.create'), 403);

        $this->validate([
            'memberId' => 'required|integer|exists:members,id',
            'principalAmount' => 'required|numeric|min:1',
            'annualInterestRate' => 'required|numeric|min:0|max:100',
            'numberOfInstallments' => 'required|integer|min:1|max:360',
            'repaymentFrequencyId' => 'required|integer|exists:loan_repayment_frequencies,id',
            'disbursementDate' => 'required|date',
            'firstDueDate' => 'required|date|after:disbursementDate',
            'amountAlreadyPaid' => 'nullable|numeric|min:0',
            'paidAsOfDate' => 'nullable|date',
            'purpose' => 'nullable|string|max:255',
            'notes' => 'nullable|string|max:2000',
        ]);

        $frequency = $this->resolveFrequency();
        $calculator = new LoanScheduleCalculator;
        $schedule = $calculator->calculate(
            (float) $this->principalAmount,
            (float) $this->annualInterestRate,
            (int) $this->numberOfInstallments,
            Carbon::parse($this->firstDueDate),
            $frequency['interval_unit'],
            $frequency['interval_count'],
        );

        $totalPayable = $calculator->totalPayable($schedule);
        $totalInterest = $calculator->totalInterest($schedule);
        $installmentAmount = $schedule[0]['installment_amount'] ?? 0;
        $lastDueDate = end($schedule)['due_date'] ?? null;

        $alreadyPaid = max(0.0, (float) ($this->amountAlreadyPaid ?: 0));

        // The lump sum already collected cannot exceed the total the member owes.
        // Computed here because total_payable comes from the schedule, not the input.
        if ($alreadyPaid > $totalPayable + 0.01) {
            $this->addError('amountAlreadyPaid', __('loans.amount_already_paid_exceeds'));

            return;
        }

        // A loan whose first installment is already in the past is a historical
        // migration entry, not a live disbursement — suppress member notifications.
        // Compare at day granularity: a loan due *today* is live (isPast() on the
        // parsed midnight would wrongly flag same-day loans as backdated).
        $isBackdated = Carbon::parse($this->firstDueDate)->startOfDay()->lt(now()->startOfDay());

        $admin = auth('admin')->user();
        $member = Member::with('user')->findOrFail($this->memberId);

        $loan = DB::transaction(function () use ($schedule, $totalPayable, $totalInterest, $installmentAmount, $lastDueDate, $admin, $member, $alreadyPaid, $isBackdated, $frequency): Loan {
            $loan = Loan::create([
                'member_id' => $member->id,
                'user_id' => $member->user?->id,
                'principal_amount' => $this->principalAmount,
                'annual_interest_rate' => $this->annualInterestRate,
                'duration_months' => $this->derivedDurationMonths($frequency, (int) $this->numberOfInstallments),
                'loan_repayment_frequency_id' => $frequency['id'],
                'interval_unit' => $frequency['interval_unit'],
                'interval_count' => $frequency['interval_count'],
                'installment_amount' => $installmentAmount,
                'total_interest_amount' => $totalInterest,
                'total_payable_amount' => $totalPayable,
                'total_paid_amount' => 0,
                'outstanding_balance' => $totalPayable,
                'disbursement_date' => $this->disbursementDate,
                'first_due_date' => $this->firstDueDate,
                'last_due_date' => $lastDueDate,
                'purpose' => $this->purpose ?: null,
                'notes' => $this->notes ?: null,
                'status' => Loan::STATUS_ACTIVE,
                'created_by_admin_id' => $admin?->id,
            ]);

            foreach ($schedule as $row) {
                LoanInstallment::create([
                    'loan_id' => $loan->id,
                    'installment_number' => $row['installment_number'],
                    'due_date' => $row['due_date'],
                    'opening_balance' => $row['opening_balance'],
                    'installment_amount' => $row['installment_amount'],
                    'principal_amount' => $row['principal_amount'],
                    'interest_amount' => $row['interest_amount'],
                    'paid_amount' => 0,
                    'remaining_amount' => $row['installment_amount'],
                    'closing_balance' => $row['closing_balance'],
                    'status' => LoanInstallment::STATUS_UPCOMING,
                ]);
            }

            // Record the historical repayment as a real payment so it carries an
            // audit trail and is distributed (FIFO) by the same tested service
            // used for normal repayments.
            if ($alreadyPaid > 0 && $admin) {
                app(LoanPaymentService::class)->record($loan, [
                    'amount' => $alreadyPaid,
                    'payment_date' => $this->paidAsOfDate ?: now()->toDateString(),
                    'payment_method' => 'other',
                    'notes' => __('loans.opening_balance_note'),
                ], $admin);
            }

            // Reconcile statuses immediately so a backdated loan shows the right
            // overdue/active/completed state without waiting for the nightly cron.
            $loan->refresh();
            app(LoanStatusReconciler::class)->reconcile($loan);

            // Notify member only for genuine new loans, not historical migrations.
            if ($member->user_id && ! $isBackdated) {
                app(NotificationDispatcher::class)->dispatch([
                    'user_id' => $member->user_id,
                    'type' => 'loan_created',
                    'title_en' => 'Loan Disbursed',
                    'title_ne' => 'ऋण वितरण भयो',
                    'body_en' => "A loan of NPR {$this->principalAmount} has been created for you. Loan number: {$loan->loan_number}.",
                    'body_ne' => "तपाईंलाई NPR {$this->principalAmount} को ऋण प्रदान गरिएको छ। ऋण नम्बर: {$loan->loan_number}।",
                    'channel_mask' => NotificationDispatcher::CHANNEL_IN_APP | NotificationDispatcher::CHANNEL_PUSH,
                    'sent_at' => now(),
                ]);
            }

            return $loan;
        });

        $this->toastSuccess('Loan created successfully.');

        $this->redirect(route('admin.loans.show', $loan));
    }

    public function render(): View
    {
        return view('livewire.admin.loans.loan-form', [
            'frequencies' => LoanRepaymentFrequency::query()
                ->active()
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get(),
        ])->layout('layouts.dashboard');
    }

    /**
     * Resolve the chosen frequency to a flat array (id + interval pair). Falls
     * back to monthly/1 if the admin somehow ends up without a valid selection
     * (older browser state, frequency deactivated mid-form, etc.) so preview
     * keeps working — save() still enforces the FK validation.
     *
     * @return array{id: ?int, interval_unit: string, interval_count: int}
     */
    private function resolveFrequency(): array
    {
        $freq = $this->repaymentFrequencyId
            ? LoanRepaymentFrequency::query()->find($this->repaymentFrequencyId)
            : null;

        if ($freq instanceof LoanRepaymentFrequency) {
            return [
                'id' => $freq->id,
                'interval_unit' => $freq->interval_unit,
                'interval_count' => (int) $freq->interval_count,
            ];
        }

        return [
            'id' => null,
            'interval_unit' => LoanRepaymentFrequency::UNIT_MONTHS,
            'interval_count' => 1,
        ];
    }

    /**
     * Derive the loan's term in whole months from the installment count and the
     * chosen frequency, so the (display-only) `duration_months` column stays
     * meaningful for any frequency. Monthly/1 → installments == months;
     * quarterly (months/3) → 4 installments == 12 months; weekly → rounded.
     *
     * @param  array{id: ?int, interval_unit: string, interval_count: int}  $frequency
     */
    private function derivedDurationMonths(array $frequency, int $installments): int
    {
        $count = max(1, (int) $frequency['interval_count']);

        $periodsPerYear = match ($frequency['interval_unit']) {
            LoanRepaymentFrequency::UNIT_DAYS => 365.0 / $count,
            LoanRepaymentFrequency::UNIT_WEEKS => 52.0 / $count,
            default => 12.0 / $count,
        };

        return max(1, (int) round($installments * 12 / $periodsPerYear));
    }
}
