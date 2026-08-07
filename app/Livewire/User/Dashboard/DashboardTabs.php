<?php

namespace App\Livewire\User\Dashboard;

use App\Models\Invoice;
use App\Models\Member;
use App\Services\Membership\RenewalService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Member self-service dashboard with Overview / Payments / Renewal tabs.
 *
 * Mirrors the established admin tab pattern (App\Livewire\Admin\Payments\
 * PaymentsPage): a URL-bound $tab, a mount() that seeds it from the optional
 * route segment, and a switchTab() action. It REUSES existing building blocks
 * rather than duplicating query logic:
 *   - Overview  → the member's own Member row + current term (eager-loaded once).
 *   - Payments  → embeds <livewire:user.invoices.index>, which already enforces
 *                 per-user ownership (member_id == user, or membershipRequest
 *                 user_id == user) and paginates. We only add an outstanding
 *                 summary computed from the same ownership-scoped query.
 *   - Renewal   → App\Services\Membership\RenewalService::preview(), which
 *                 returns eligibility + the upcoming term + (if invoiced) the
 *                 pending renewal invoice id.
 *
 * Ownership: every datum is derived from the authenticated web user's OWN
 * Member row — there is no id in the request, so there is no IDOR surface.
 *
 * Layout: a full-page Livewire component MUST name its layout, otherwise
 * Livewire falls back to its default `components.layouts.app` view (which this
 * app does not ship) and the route 500s with a MissingLayoutException. This page
 * is a sub-page of the /you app shell → layouts.you (public navbar + the public
 * 5-tab bottom bar, no site footer). See App\Support\Members\MemberShell.
 */
class DashboardTabs extends Component
{
    private const TABS = ['overview', 'payments', 'renewal'];

    #[Url(except: 'overview')]
    public string $tab = 'overview';

    public function mount(?string $tab = null): void
    {
        abort_unless(Auth::guard('web')->check(), 403);

        if ($tab !== null && in_array($tab, self::TABS, true)) {
            $this->tab = $tab;
        }
    }

    public function switchTab(string $tab): void
    {
        if (in_array($tab, self::TABS, true)) {
            $this->tab = $tab;
        }
    }

    public function render(): View
    {
        $user = Auth::guard('web')->user();

        /** @var Member|null $member */
        $member = $user?->member()
            ->with(['membershipType', 'currentMembershipTerm'])
            ->first();

        return view('livewire.user.dashboard.dashboard-tabs', [
            'user' => $user,
            'member' => $member,
            'currentTerm' => $member?->currentMembershipTerm,
            'paymentsSummary' => $this->tab === 'payments' ? $this->paymentsSummary($user, $member) : null,
            'renewal' => $this->tab === 'renewal' ? $this->renewalState($member) : null,
        ])->layout('layouts.you', [
            'title' => __('member_dashboard.title'),
        ]);
    }

    /**
     * Outstanding-vs-paid roll-up for the Payments tab. Built from the SAME
     * ownership-scoped invoice query the embedded list uses, so a member only
     * ever sees the totals for their own invoices.
     */
    private function paymentsSummary($user, ?Member $member): array
    {
        if (! $user) {
            return ['outstanding_count' => 0, 'outstanding_total' => 0.0, 'paid_count' => 0];
        }

        $base = Invoice::query()->where(function ($builder) use ($user): void {
            $builder->whereHas('member', fn ($relation) => $relation->where('user_id', $user->id))
                ->orWhereHas('membershipRequest', fn ($relation) => $relation->where('user_id', $user->id));
        });

        $outstanding = (clone $base)->where('status', Invoice::STATUS_ISSUED);

        return [
            'outstanding_count' => (clone $outstanding)->count(),
            'outstanding_total' => (float) (clone $outstanding)->sum('amount_npr'),
            'paid_count' => (clone $base)->where('status', Invoice::STATUS_PAID)->count(),
        ];
    }

    /**
     * Renewal-tab state. Delegates wholly to RenewalService::preview(), then
     * resolves the upcoming invoice model when one has already been issued
     * ("upcoming if invoiced"). Lifetime / no-active-term members fall through
     * to the not-eligible branch the service already returns.
     */
    private function renewalState(?Member $member): array
    {
        if (! $member) {
            return [
                'has_member' => false,
                'eligible' => false,
                'is_lifetime' => false,
                'reason' => __('member_dashboard.renewal.no_membership'),
                'preview' => null,
                'pending_invoice' => null,
            ];
        }

        $preview = app(RenewalService::class)->preview($member);

        $pendingInvoice = null;
        if (! empty($preview['has_pending_invoice']) && ! empty($preview['pending_invoice_id'])) {
            $pendingInvoice = Invoice::query()
                ->where('id', $preview['pending_invoice_id'])
                ->where('member_id', $member->id)
                ->first();
        }

        return array_merge($preview, [
            'has_member' => true,
            'pending_invoice' => $pendingInvoice,
        ]);
    }
}
