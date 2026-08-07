<?php

namespace App\Livewire\Admin\Renewals;

use App\Models\Invoice;
use App\Models\Membership;
use Illuminate\Support\Facades\Artisan;
use Illuminate\View\View;
use Livewire\Component;

class Dashboard extends Component
{
    public array $stats = [];

    public $upcomingRenewals = [];

    public $overdueRenewals = [];

    public bool $isProcessing = false;

    public function mount(): void
    {
        $this->loadStats();
        $this->loadUpcomingRenewals();
        $this->loadOverdueRenewals();
    }

    public function loadStats(): void
    {
        $now = now();
        $thirtyDaysFromNow = $now->copy()->addDays(30);

        $this->stats = [
            'upcoming_count' => Membership::query()
                ->where('status', 'active')
                ->whereBetween('term_end', [$now, $thirtyDaysFromNow])
                ->count(),
            'overdue_count' => Membership::query()
                ->where('status', 'active')
                ->where('term_end', '<', $now)
                ->count(),
            'pending_payments_count' => Invoice::query()
                ->where('invoice_type', 'renewal')
                ->where('status', Invoice::STATUS_ISSUED)
                ->count(),
            'renewal_revenue_30_days' => (float) Invoice::query()
                ->where('invoice_type', 'renewal')
                ->where('status', Invoice::STATUS_PAID)
                ->where('paid_at', '>=', $now->copy()->subDays(30))
                ->sum('amount_npr'),
        ];
    }

    public function loadUpcomingRenewals(): void
    {
        $thirtyDaysFromNow = now()->addDays(30);

        $this->upcomingRenewals = Membership::query()
            ->with(['member.user', 'member.membershipType'])
            ->where('status', 'active')
            ->whereBetween('term_end', [now(), $thirtyDaysFromNow])
            ->orderBy('term_end')
            ->limit(10)
            ->get()
            ->map(function (Membership $membership) {
                $member = $membership->member;
                $user = $member?->user;
                $membershipType = $member?->membershipType;
                $daysUntilExpiry = now()->diffInDays($membership->term_end, false);

                $renewalInvoice = Invoice::query()
                    ->where('renewal_for_membership_id', $membership->id)
                    ->whereIn('status', [Invoice::STATUS_DRAFT, Invoice::STATUS_ISSUED])
                    ->first();

                return [
                    'id' => $membership->id,
                    'member_code' => $member?->member_code,
                    'member_name' => $user?->name,
                    'member_email' => $user?->email,
                    'membership_type_name_en' => $membershipType?->name_en,
                    'membership_type_name_ne' => $membershipType?->name_ne,
                    'term_end' => $membership->term_end?->format('Y-m-d'),
                    'days_until_expiry' => (int) $daysUntilExpiry,
                    'has_renewal_invoice' => $renewalInvoice !== null,
                    'renewal_invoice_status' => $renewalInvoice?->status,
                ];
            })
            ->toArray();
    }

    public function loadOverdueRenewals(): void
    {
        $this->overdueRenewals = Membership::query()
            ->with(['member.user', 'member.membershipType', 'invoices'])
            ->where('status', 'active')
            ->where('term_end', '<', now())
            ->orderBy('term_end')
            ->limit(10)
            ->get()
            ->filter(function (Membership $membership) {
                return $membership->invoices
                    ->where('invoice_type', 'renewal')
                    ->whereIn('status', [Invoice::STATUS_ISSUED])
                    ->isNotEmpty();
            })
            ->map(function (Membership $membership) {
                $member = $membership->member;
                $user = $member?->user;
                $membershipType = $member?->membershipType;
                $daysOverdue = now()->diffInDays($membership->term_end, false);

                $renewalInvoice = $membership->invoices
                    ->where('invoice_type', 'renewal')
                    ->whereIn('status', [Invoice::STATUS_ISSUED])
                    ->first();

                return [
                    'id' => $membership->id,
                    'member_code' => $member?->member_code,
                    'member_name' => $user?->name,
                    'member_email' => $user?->email,
                    'membership_type_name_en' => $membershipType?->name_en,
                    'membership_type_name_ne' => $membershipType?->name_ne,
                    'term_end' => $membership->term_end?->format('Y-m-d'),
                    'days_overdue' => abs((int) $daysOverdue),
                    'renewal_invoice_amount' => $renewalInvoice?->amount_npr,
                ];
            })
            ->values()
            ->toArray();
    }

    public function triggerRenewalProcess(): void
    {
        $this->isProcessing = true;

        try {
            // Run the renewal command
            Artisan::call('membership:process-renewals');

            // Reload data
            $this->loadStats();
            $this->loadUpcomingRenewals();
            $this->loadOverdueRenewals();

            session()->flash('message', 'Renewal process completed successfully.');
            session()->flash('message_type', 'success');
        } catch (\Throwable $e) {
            report($e);
            session()->flash('message', 'Renewal process failed. Please check the logs or contact support.');
            session()->flash('message_type', 'error');
        } finally {
            $this->isProcessing = false;
        }
    }

    public function refresh(): void
    {
        $this->loadStats();
        $this->loadUpcomingRenewals();
        $this->loadOverdueRenewals();

        session()->flash('message', 'Dashboard refreshed.');
        session()->flash('message_type', 'success');
    }

    public function render(): View
    {
        return view('livewire.admin.renewals.dashboard')
            ->layout('layouts.dashboard', [
                'title' => __('Renewals'),
            ]);
    }
}
