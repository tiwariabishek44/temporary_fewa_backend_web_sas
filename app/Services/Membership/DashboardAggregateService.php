<?php

namespace App\Services\Membership;

use App\Models\Invoice;
use App\Models\Membership;
use App\Models\MembershipRequest;
use App\Models\Notification;
use App\Models\SupportTicket;
use App\Models\User;
use App\Services\PublicSite\Newsroom;
use App\Services\PublicSite\NoticeBoard;
use Illuminate\Support\Carbon;

class DashboardAggregateService
{
    public function __construct(
        private readonly NoticeBoard $noticeBoard,
        private readonly Newsroom $newsroom
    ) {}

    public function build(User $user, string $locale): array
    {
        $currentMembership = $this->resolveCurrentMembership($user);
        $latestRequest = $this->resolveLatestRequest($user);
        $pendingInvoices = $this->pendingInvoices($user);
        $unreadNotifications = $this->unreadNotifications($user);
        $documentsStatus = $this->documentsStatus($user);
        $supportStatus = $this->supportStatus($user);
        $content = $this->contentHighlights($locale);

        return [
            'membership' => $currentMembership,
            'request' => $latestRequest,
            'invoices' => $pendingInvoices,
            'notifications' => $unreadNotifications,
            'documents' => $documentsStatus,
            'support' => $supportStatus,
            'content' => $content,
        ];
    }

    private function resolveCurrentMembership(User $user): ?array
    {
        $forUser = fn () => Membership::query()
            ->whereHas('member', fn ($query) => $query->where('user_id', $user->id))
            ->with(['membershipType']);

        // Display the term currently IN EFFECT: prefer the latest ACTIVE term so
        // a not-yet-started pending renewal (created at D-30 with a NEWER
        // term_start of active-term-end + 1 day) never shadows the real expiry
        // and inflates days_remaining. Fall back to the newest term of any
        // status only when the member has no active term yet — a brand-new
        // pending first membership, or an all-expired history — which preserves
        // the prior behaviour for exactly those cases.
        /** @var Membership|null $term */
        $term = $forUser()
            ->where('status', 'active')
            ->orderByDesc('term_start')
            ->first()
            ?? $forUser()
                ->orderByDesc('term_start')
                ->first();

        if (! $term) {
            return null;
        }

        $isLifetime = (bool) ($term->is_lifetime ?? $term->member?->is_lifetime);
        $termEnd = $isLifetime ? null : optional($term->term_end)->toDateString();
        $daysRemaining = null;

        if (! $isLifetime && $term->term_end) {
            $daysRemaining = Carbon::parse($term->term_end)->diffInDays(now(), false) * -1;
        }

        return [
            'status' => $term->status,
            'member_code' => $term->member?->member_code,
            'membership_type' => $term->membershipType?->name_en,
            'term_start' => optional($term->term_start)->toDateString(),
            'term_end' => $termEnd,
            'days_remaining' => $daysRemaining,
            'is_lifetime' => $isLifetime,
        ];
    }

    private function resolveLatestRequest(User $user): ?array
    {
        /** @var MembershipRequest|null $request */
        $request = $user->membershipRequests()
            ->with(['membershipType'])
            ->latest()
            ->first();

        if (! $request) {
            return null;
        }

        return [
            'id' => $request->id,
            'status' => $request->status,
            'membership_type' => $request->membershipType?->name_en,
            'submitted_at' => optional($request->submitted_at)->toIso8601String(),
            'awaiting_payment_at' => optional($request->awaiting_payment_at)->toIso8601String(),
            'requires_action' => in_array($request->status, ['needs_more_info'], true),
            'reason' => $request->needs_more_info_reason,
        ];
    }

    private function pendingInvoices(User $user): array
    {
        $invoices = Invoice::query()
            ->where(function ($query) use ($user): void {
                $query->where('member_id', $user->member?->id)
                    ->orWhereHas('membershipRequest', fn ($nested) => $nested->where('user_id', $user->id));
            })
            ->where('status', Invoice::STATUS_ISSUED)
            ->with('paymentMethod')
            ->orderByDesc('issued_at')
            ->limit(5)
            ->get();

        return [
            'pending_count' => $invoices->count(),
            'items' => $invoices->map(function (Invoice $invoice) {
                return [
                    'id' => $invoice->id,
                    'reference' => $invoice->reference_no,
                    'amount_npr' => (float) $invoice->amount_npr,
                    'issued_at' => optional($invoice->issued_at)->toIso8601String(),
                    'due_at' => optional($invoice->due_at)->toIso8601String(),
                    'payment_method' => $invoice->paymentMethod?->name_en,
                ];
            })->values()->all(),
        ];
    }

    private function unreadNotifications(User $user): array
    {
        $notifications = Notification::query()
            ->where('user_id', $user->id)
            ->orderByDesc('created_at')
            ->limit(5)
            ->get();

        $unreadCount = Notification::query()
            ->where('user_id', $user->id)
            ->whereDoesntHave('reads', fn ($query) => $query->where('user_id', $user->id))
            ->count();

        return [
            'unread_count' => $unreadCount,
            'latest' => $notifications->map(fn (Notification $notification) => [
                'id' => $notification->id,
                'type' => $notification->type,
                'title' => $notification->title_en ?? $notification->title_ne,
                'created_at' => optional($notification->created_at)->toIso8601String(),
                'read_at' => optional($notification->read_at)->toIso8601String(),
            ])->values()->all(),
        ];
    }

    private function documentsStatus(User $user): array
    {
        $latestRequest = $user->membershipRequests()
            ->with('documents')
            ->latest()
            ->first();

        if (! $latestRequest) {
            return [
                'pending' => 0,
                'rejected' => 0,
                'total' => 0,
                'completed' => false,
            ];
        }

        $documents = $latestRequest->documents;

        $pending = $documents->where('status', 'pending')->count();
        $rejected = $documents->where('status', 'rejected')->count();

        return [
            'pending' => $pending,
            'rejected' => $rejected,
            'total' => $documents->count(),
            'completed' => $documents->count() > 0 && $pending === 0 && $rejected === 0,
        ];
    }

    private function supportStatus(User $user): array
    {
        $openTickets = SupportTicket::query()
            ->where('user_id', $user->id)
            ->whereIn('status', [
                SupportTicket::STATUS_OPEN,
                SupportTicket::STATUS_PENDING_ADMIN,
                SupportTicket::STATUS_WAITING_MEMBER,
            ])
            ->count();

        return [
            'open_tickets' => $openTickets,
        ];
    }

    private function contentHighlights(string $locale): array
    {
        return [
            'notices' => $this->noticeBoard->dashboardItems($locale, 3),
            'news' => $this->newsroom->dashboardItems($locale, 3),
        ];
    }
}
