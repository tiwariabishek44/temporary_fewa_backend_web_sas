<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\Membership;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class RenewalController extends Controller
{
    /**
     * Get upcoming renewals (next 30 days).
     */
    public function upcoming(): JsonResponse
    {
        $thirtyDaysFromNow = now()->addDays(30);

        $memberships = Membership::query()
            ->with(['member.user', 'member.membershipType'])
            ->where('status', 'active')
            ->whereBetween('term_end', [now(), $thirtyDaysFromNow])
            ->orderBy('term_end')
            ->get()
            ->map(function (Membership $membership) {
                $member = $membership->member;
                $user = $member?->user;
                $membershipType = $member?->membershipType;
                $daysUntilExpiry = now()->diffInDays($membership->term_end, false);

                // Check if renewal invoice exists
                $renewalInvoice = Invoice::query()
                    ->where('renewal_for_membership_id', $membership->id)
                    ->whereIn('status', [Invoice::STATUS_DRAFT, Invoice::STATUS_ISSUED])
                    ->first();

                return [
                    'id' => $membership->id,
                    'member_id' => $member?->id,
                    'member_code' => $member?->member_code,
                    'member_name' => $user?->name,
                    'member_email' => $user?->email,
                    'member_phone' => $user?->phone,
                    'membership_type' => [
                        'id' => $membershipType?->id,
                        'name_en' => $membershipType?->name_en,
                        'name_ne' => $membershipType?->name_ne,
                    ],
                    'term_start' => $membership->term_start?->format('Y-m-d'),
                    'term_end' => $membership->term_end?->format('Y-m-d'),
                    'days_until_expiry' => (int) $daysUntilExpiry,
                    'has_renewal_invoice' => $renewalInvoice !== null,
                    'renewal_invoice_id' => $renewalInvoice?->id,
                    'renewal_invoice_status' => $renewalInvoice?->status,
                    'renewal_invoice_amount' => $renewalInvoice?->amount_npr,
                ];
            });

        return response()->json([
            'success' => true,
            'data' => $memberships,
            'meta' => [
                'total' => $memberships->count(),
            ],
        ]);
    }

    /**
     * Get overdue renewals (past term_end with unpaid invoices).
     */
    public function overdue(): JsonResponse
    {
        $memberships = Membership::query()
            ->with(['member.user', 'member.membershipType', 'invoices'])
            ->where('status', 'active')
            ->where('term_end', '<', now())
            ->orderBy('term_end')
            ->get()
            ->filter(function (Membership $membership) {
                // Only include if has unpaid renewal invoice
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
                    'member_id' => $member?->id,
                    'member_code' => $member?->member_code,
                    'member_name' => $user?->name,
                    'member_email' => $user?->email,
                    'member_phone' => $user?->phone,
                    'membership_type' => [
                        'id' => $membershipType?->id,
                        'name_en' => $membershipType?->name_en,
                        'name_ne' => $membershipType?->name_ne,
                    ],
                    'term_start' => $membership->term_start?->format('Y-m-d'),
                    'term_end' => $membership->term_end?->format('Y-m-d'),
                    'days_overdue' => abs((int) $daysOverdue),
                    'renewal_invoice_id' => $renewalInvoice?->id,
                    'renewal_invoice_status' => $renewalInvoice?->status,
                    'renewal_invoice_amount' => $renewalInvoice?->amount_npr,
                    'renewal_invoice_due_at' => $renewalInvoice?->due_at?->format('Y-m-d'),
                ];
            })
            ->values();

        return response()->json([
            'success' => true,
            'data' => $memberships,
            'meta' => [
                'total' => $memberships->count(),
            ],
        ]);
    }

    /**
     * Get renewal statistics.
     */
    public function stats(): JsonResponse
    {
        $now = now();
        $thirtyDaysFromNow = $now->copy()->addDays(30);

        // Upcoming renewals (next 30 days)
        $upcomingCount = Membership::query()
            ->where('status', 'active')
            ->whereBetween('term_end', [$now, $thirtyDaysFromNow])
            ->count();

        // Overdue (past term_end and still active)
        $overdueCount = Membership::query()
            ->where('status', 'active')
            ->where('term_end', '<', $now)
            ->count();

        // Renewal invoices issued in last 30 days
        $recentInvoicesCount = Invoice::query()
            ->where('invoice_type', 'renewal')
            ->where('issued_at', '>=', $now->copy()->subDays(30))
            ->count();

        // Pending renewal payments
        $pendingPaymentsCount = Invoice::query()
            ->where('invoice_type', 'renewal')
            ->where('status', Invoice::STATUS_ISSUED)
            ->count();

        // Revenue from renewal invoices (last 30 days)
        $renewalRevenue = Invoice::query()
            ->where('invoice_type', 'renewal')
            ->where('status', Invoice::STATUS_PAID)
            ->where('paid_at', '>=', $now->copy()->subDays(30))
            ->sum('amount_npr');

        // Breakdown by days until expiry
        $upcomingBreakdown = Membership::query()
            ->select(
                DB::raw('DATEDIFF(term_end, CURDATE()) as days_until'),
                DB::raw('COUNT(*) as count')
            )
            ->where('status', 'active')
            ->whereBetween('term_end', [$now, $thirtyDaysFromNow])
            ->groupBy('days_until')
            ->orderBy('days_until')
            ->get()
            ->mapWithKeys(fn ($item) => [$item->days_until => $item->count])
            ->toArray();

        return response()->json([
            'success' => true,
            'data' => [
                'upcoming_count' => $upcomingCount,
                'overdue_count' => $overdueCount,
                'recent_invoices_count' => $recentInvoicesCount,
                'pending_payments_count' => $pendingPaymentsCount,
                'renewal_revenue_30_days' => (float) $renewalRevenue,
                'upcoming_breakdown' => $upcomingBreakdown,
            ],
        ]);
    }
}
