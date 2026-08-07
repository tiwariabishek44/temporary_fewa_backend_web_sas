<?php

namespace App\Livewire\Admin\Loans;

use App\Models\Loan;
use App\Models\LoanInstallment;
use App\Models\LoanPayment;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class LoanDashboard extends Component
{
    public function render(): View
    {
        $today = now();

        $stats = [
            'active_count' => Loan::active()->count(),
            'overdue_count' => Loan::overdue()->count(),
            'completed_count' => Loan::completed()->count(),
            'total_disbursed' => Loan::whereNotIn('status', [Loan::STATUS_DRAFT, Loan::STATUS_CANCELLED])->sum('principal_amount'),
            'total_outstanding' => Loan::whereNotIn('status', [Loan::STATUS_COMPLETED, Loan::STATUS_CANCELLED])->sum('outstanding_balance'),
            'collected_this_month' => LoanPayment::query()
                ->whereYear('payment_date', $today->year)
                ->whereMonth('payment_date', $today->month)
                ->sum('amount'),
            'due_this_week' => LoanInstallment::query()
                ->whereIn('status', [LoanInstallment::STATUS_DUE, LoanInstallment::STATUS_UPCOMING, LoanInstallment::STATUS_PARTIALLY_PAID])
                ->whereBetween('due_date', [$today->toDateString(), $today->copy()->addDays(7)->toDateString()])
                ->sum('remaining_amount'),
        ];

        $upcomingInstallments = LoanInstallment::query()
            ->with(['loan.member.user'])
            ->whereIn('status', [LoanInstallment::STATUS_DUE, LoanInstallment::STATUS_UPCOMING, LoanInstallment::STATUS_PARTIALLY_PAID])
            ->whereBetween('due_date', [$today->toDateString(), $today->copy()->addDays(7)->toDateString()])
            ->orderBy('due_date')
            ->limit(10)
            ->get();

        $recentPayments = LoanPayment::query()
            ->with(['loan', 'member.user'])
            ->orderByDesc('created_at')
            ->limit(5)
            ->get();

        $overdueLoans = Loan::overdue()
            ->with(['member.user', 'installments' => fn ($q) => $q->where('status', LoanInstallment::STATUS_OVERDUE)])
            ->orderByDesc('updated_at')
            ->limit(10)
            ->get();

        return view('livewire.admin.loans.loan-dashboard', compact(
            'stats',
            'upcomingInstallments',
            'recentPayments',
            'overdueLoans',
        ))->layout('layouts.dashboard');
    }
}
