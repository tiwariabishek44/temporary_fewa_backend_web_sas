<?php

namespace App\Console\Commands\Loans;

use App\Models\Loan;
use App\Models\LoanInstallment;
use App\Models\Tenant;
use App\Models\TenantModule;
use App\Services\Loans\LoanStatusReconciler;
use Illuminate\Console\Command;

class UpdateOverdueLoansCommand extends Command
{
    protected $signature = 'loans:update-overdue
        {--tenant= : Run for a specific tenant ID only}';

    protected $description = 'Mark unpaid installments past their due date as overdue and update parent loan status.';

    public function handle(): int
    {
        $tenantIds = $this->resolveTenantIds();

        if (empty($tenantIds)) {
            $this->info('No tenants with loans module installed.');

            return self::SUCCESS;
        }

        $totalInstallments = 0;
        $totalLoans = 0;

        foreach ($tenantIds as $tenantId) {
            $tenant = Tenant::find($tenantId);
            if (! $tenant) {
                continue;
            }

            $tenant->run(function () use (&$totalInstallments, &$totalLoans): void {
                $counts = $this->processOverdue();
                $totalInstallments += $counts['installments'];
                $totalLoans += $counts['loans'];
            });
        }

        $this->info("Marked {$totalInstallments} installments and {$totalLoans} loans as overdue.");

        return self::SUCCESS;
    }

    /** @return array{installments: int, loans: int} */
    private function processOverdue(): array
    {
        $today = now()->toDateString();
        $reconciler = app(LoanStatusReconciler::class);

        // Installments about to transition (past-due, unpaid, not yet overdue).
        // Count them BEFORE reconciling so the report shows the *newly* overdue
        // delta for this run, not the ever-growing total of all overdue rows.
        $newlyOverdue = LoanInstallment::query()
            ->whereDate('due_date', '<', $today)
            ->where('remaining_amount', '>', 0)
            ->whereNotIn('status', [LoanInstallment::STATUS_OVERDUE, LoanInstallment::STATUS_PAID])
            ->count();

        // Reconcile every non-terminal loan that has at least one past-due,
        // not-yet-overdue, unpaid installment. The reconciler is the single
        // source of truth for installment + loan status (shared with the
        // backdated-loan entry form).
        $loans = Loan::query()
            ->whereIn('status', [Loan::STATUS_ACTIVE, Loan::STATUS_OVERDUE])
            ->whereHas('installments', function ($q) use ($today): void {
                $q->whereDate('due_date', '<', $today)
                    ->where('remaining_amount', '>', 0)
                    ->whereNotIn('status', [LoanInstallment::STATUS_OVERDUE, LoanInstallment::STATUS_PAID]);
            })
            ->get();

        $loanCount = 0;

        foreach ($loans as $loan) {
            $reconciler->reconcile($loan);

            if ($loan->fresh()?->status === Loan::STATUS_OVERDUE) {
                $loanCount++;
            }
        }

        return ['installments' => $newlyOverdue, 'loans' => $loanCount];
    }

    /** @return list<string> */
    private function resolveTenantIds(): array
    {
        if ($specific = $this->option('tenant')) {
            return [$specific];
        }

        return TenantModule::where('module_key', 'loans')
            ->where('is_installed', true)
            ->pluck('tenant_id')
            ->toArray();
    }
}
