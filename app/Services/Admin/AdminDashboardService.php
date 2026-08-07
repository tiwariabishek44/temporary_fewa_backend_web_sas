<?php

namespace App\Services\Admin;

use App\Models\BoardMember;
use App\Models\ChatMessage;
use App\Models\Invoice;
use App\Models\MailMessage;
use App\Models\Member;
use App\Models\MembershipRequest;
use App\Models\Notice;
use App\Models\Notification;
use App\Models\Payment;
use App\Models\SmsBatch;
use App\Models\SupportTicket;
use App\Models\User;
use App\Support\Settings\Settings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Throwable;

class AdminDashboardService
{
    public function data(): array
    {
        try {
            $now = now();
            $year = (int) $now->year;

            $paymentsEnabled = Settings::isModuleEnabled('payments');
            $projectsEnabled = Settings::isModuleEnabled('projects');

            return [
                'dashboardError' => false,

                // --- Membership overview (core) ---
                'totalMembers' => Member::count(),
                'totalUsers' => User::count(),
                'membershipRequests' => MembershipRequest::count(),
                'boardMembers' => BoardMember::count(),
                'supportTickets' => SupportTicket::count(),
                'membersAddedThisMonth' => Member::whereYear('created_at', $year)
                    ->whereMonth('created_at', $now->month)->count(),
                'usersRegisteredThisMonth' => User::whereYear('created_at', $year)
                    ->whereMonth('created_at', $now->month)->count(),
                'membershipGrowth' => $this->trailingMonthlyCounts(Member::query(), 'created_at'),

                // --- Invoices vs Payments (gated by the payments module) ---
                'paymentsEnabled' => $paymentsEnabled,
                'thisYearInvoices' => $paymentsEnabled
                    ? Invoice::whereYear('issued_at', $year)->count() : 0,
                'thisYearPayments' => $paymentsEnabled
                    ? Payment::where('status', Payment::STATUS_SUCCEEDED)->whereYear('created_at', $year)->count() : 0,
                'lastYearInvoices' => $paymentsEnabled
                    ? Invoice::whereYear('issued_at', $year - 1)->count() : 0,
                'lastYearPayments' => $paymentsEnabled
                    ? Payment::where('status', Payment::STATUS_SUCCEEDED)->whereYear('created_at', $year - 1)->count() : 0,
                'invoiceMonthly' => $paymentsEnabled
                    ? $this->calendarMonthlyCounts(Invoice::query(), 'issued_at', $year) : [],
                'paymentMonthly' => $paymentsEnabled
                    ? $this->calendarMonthlyCounts(Payment::where('status', Payment::STATUS_SUCCEEDED), 'created_at', $year) : [],

                // --- Communication overview (each channel gated by its module) ---
                'commChannels' => $this->communicationChannels(),

                // --- Projects (gated; feature not yet implemented) ---
                'projectsEnabled' => $projectsEnabled,

                // --- Recent activity lists ---
                'recentMembers' => Member::with(['user', 'membershipType'])
                    ->where('is_active', true)
                    ->latest()
                    ->take(8)
                    ->get(),
                'recentNotices' => $this->recentNotices(),
                'recentTickets' => SupportTicket::with('user')
                    ->latest()
                    ->take(8)
                    ->get(),
            ];
        } catch (Throwable $e) {
            Log::error('Admin dashboard data load failed', ['exception' => $e]);

            // Degrade gracefully instead of returning a 500 to the admin.
            return $this->emptyState();
        }
    }

    /**
     * Sub-Orgs SP1 Phase A (Task W / wrap): recent-notices widget for the
     * SHARED admin dashboard. Notice carries the SubOrgScope global scope
     * (via BelongsToSubOrg), but that scope keys off current_sub_org() -- the
     * REQUEST HOST's suborg -- not the acting admin's own
     * admin_users.sub_org_id, and the dashboard is served on the master
     * host, so the scope is always a no-op here regardless of who's looking.
     * Without this explicit check, a suborg-scoped admin would see every
     * suborg's + master's notices in this widget.
     *
     * Phase A hasn't defined a suborg-admin dashboard experience yet (no
     * suborg-scoped admin can even reach a content screen today -- see
     * NewsTable/NoticeTable's master-only gate), so rather than guess at a
     * partial visibility rule here (which would risk drifting from
     * ContentSharingGate's actual policy semantics), this widget goes empty
     * for a suborg-scoped admin. Zero-impact for a master admin, and for no
     * admin context at all (console/queue/tests): unchanged, unfiltered
     * query -- only a *positively confirmed* suborg-scoped admin is emptied.
     *
     * @return Collection<int, Notice>
     */
    private function recentNotices(): Collection
    {
        $admin = auth('admin')->user();

        if ($admin !== null && ! $admin->isMasterAdmin()) {
            return collect();
        }

        return Notice::where('publish_status', 'published')
            ->latest('published_at')
            ->take(8)
            ->get();
    }

    /**
     * Build the Communication Overview channels, including only those whose
     * backing module is installed. Notifications and support tickets are core
     * features (no module toggle) and always appear.
     *
     * @return list<array{key: string, label: string, count: int, color: string}>
     */
    private function communicationChannels(): array
    {
        $channels = [];

        if (Settings::isModuleEnabled('bulk_sms')) {
            $channels[] = [
                'key' => 'sms',
                'label' => __('dashboard.cards.sms_sent'),
                'count' => (int) SmsBatch::sum('sent_count'),
                'color' => '#0da3e1',
            ];
        }

        if (Settings::isModuleEnabled('admin_mailbox')) {
            $channels[] = [
                'key' => 'email',
                'label' => __('dashboard.cards.email_sent'),
                'count' => MailMessage::where('direction', 'sent')->count(),
                'color' => '#ff914d',
            ];
        }

        $channels[] = [
            'key' => 'notifications',
            'label' => __('dashboard.cards.app_notifications'),
            'count' => Notification::count(),
            'color' => '#f038a4',
        ];

        if (Settings::isModuleEnabled('chats')) {
            $channels[] = [
                'key' => 'chat',
                'label' => __('dashboard.cards.chat_messages'),
                'count' => ChatMessage::count(),
                'color' => '#00bf63',
            ];
        }

        $channels[] = [
            'key' => 'tickets',
            'label' => __('dashboard.cards.tickets_raised'),
            'count' => SupportTicket::count(),
            'color' => '#903295',
        ];

        return $channels;
    }

    /**
     * Counts per month for the trailing 12 months (oldest → newest).
     *
     * @return list<int>
     */
    private function trailingMonthlyCounts(Builder $query, string $column): array
    {
        $start = now()->startOfMonth()->subMonthsNoOverflow(11);

        $map = (clone $query)
            ->where($column, '>=', $start)
            ->selectRaw("YEAR({$column}) as y, MONTH({$column}) as m, COUNT(*) as c")
            ->groupBy('y', 'm')
            ->get()
            ->mapWithKeys(fn ($row) => [((int) $row->y).'-'.((int) $row->m) => (int) $row->c]);

        $out = [];
        $cursor = now()->startOfMonth()->subMonthsNoOverflow(11);
        for ($i = 0; $i < 12; $i++) {
            $out[] = $map[$cursor->year.'-'.$cursor->month] ?? 0;
            $cursor->addMonthNoOverflow();
        }

        return $out;
    }

    /**
     * Counts per calendar month (Jan → Dec) for the given year.
     *
     * @return list<int>
     */
    private function calendarMonthlyCounts(Builder $query, string $column, int $year): array
    {
        $byMonth = (clone $query)
            ->whereYear($column, $year)
            ->selectRaw("MONTH({$column}) as m, COUNT(*) as c")
            ->groupBy('m')
            ->pluck('c', 'm');

        $out = [];
        for ($m = 1; $m <= 12; $m++) {
            $out[] = (int) ($byMonth[$m] ?? 0);
        }

        return $out;
    }

    /**
     * Full zeroed key-set so the blade never references an undefined variable
     * when the data load fails.
     */
    private function emptyState(): array
    {
        return [
            'dashboardError' => true,
            'totalMembers' => 0,
            'totalUsers' => 0,
            'membershipRequests' => 0,
            'boardMembers' => 0,
            'supportTickets' => 0,
            'membersAddedThisMonth' => 0,
            'usersRegisteredThisMonth' => 0,
            'membershipGrowth' => array_fill(0, 12, 0),
            'paymentsEnabled' => false,
            'thisYearInvoices' => 0,
            'thisYearPayments' => 0,
            'lastYearInvoices' => 0,
            'lastYearPayments' => 0,
            'invoiceMonthly' => [],
            'paymentMonthly' => [],
            'commChannels' => [],
            'projectsEnabled' => false,
            'recentMembers' => collect(),
            'recentNotices' => collect(),
            'recentTickets' => collect(),
        ];
    }
}
