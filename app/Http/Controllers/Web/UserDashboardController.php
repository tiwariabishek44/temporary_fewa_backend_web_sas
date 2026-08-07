<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\CertificateIssue;
use App\Models\IdCardIssue;
use App\Models\SupportTicket;
use App\Services\Documents\RequirementService;
use App\Services\Notifications\NotificationInboxService;
use App\Services\PublicSite\Newsroom;
use App\Services\PublicSite\NoticeBoard;
use App\Support\Settings\Settings;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;

class UserDashboardController extends Controller
{
    public function __construct(
        private readonly Newsroom $newsroom,
        private readonly NoticeBoard $noticeBoard,
        private readonly RequirementService $requirements,
        private readonly NotificationInboxService $notificationInbox
    ) {}

    public function __invoke(): View
    {
        $user = Auth::guard('web')->user();

        $member = $user?->member()
            ->with([
                'membershipType',
                'currentMembershipTerm.invoices',
                'latestMembershipRequest.documents',
            ])
            ->first();

        $latestRequest = $user?->membershipRequests()
            ->with(['membershipType'])
            ->latest('submitted_at')
            ->first();

        $locale = app()->getLocale();

        $documentsSummary = $this->documentSummary($member, $latestRequest);

        $pendingInvoices = $member
            ? $member->invoices()
                ->where('status', 'issued')
                ->orderBy('due_at')
                ->take(3)
                ->get()
            : collect();

        $unreadNotifications = $user ? $this->notificationInbox->unreadCount($user) : 0;

        $openTicketCount = $user
            ? SupportTicket::query()
                ->where('user_id', $user->id)
                ->whereIn('status', ['open', 'pending_admin', 'waiting_member'])
                ->count()
            : 0;

        $certificateCount = $member
            ? CertificateIssue::query()->where('member_id', $member->id)->where('visible_to_member', true)->count()
            : 0;

        $idCardCount = $member
            ? IdCardIssue::query()
                ->where('recipient_type', 'member')
                ->where('recipient_id', $member->id)
                ->where('visible_to_member', true)
                ->where('status', IdCardIssue::STATUS_GENERATED)
                ->count()
            : 0;

        return view('user.dashboard', [
            'user' => $user,
            'member' => $member,
            'currentTerm' => $member?->currentMembershipTerm,
            'latestRequest' => $latestRequest,
            'showNewsWidget' => Settings::get('features.dashboard.show_news', true),
            'showNoticesWidget' => Settings::get('features.dashboard.show_notices', true),
            'latestNews' => $this->newsroom->dashboardItems($locale, 3),
            'latestNotices' => $this->noticeBoard->dashboardItems($locale, 3),
            'documentsSummary' => $documentsSummary,
            'pendingInvoices' => $pendingInvoices,
            'unreadNotifications' => $unreadNotifications,
            'openTicketCount' => $openTicketCount,
            'certificateCount' => $certificateCount,
            'idCardCount' => $idCardCount,
        ]);
    }

    private function documentSummary($member, $latestRequest): array
    {
        $membershipTypeId = $member?->currentMembershipTerm?->membership_type_id
            ?? $member?->membership_type_id
            ?? $latestRequest?->membership_type_id;

        if (! $membershipTypeId) {
            return ['total' => 0, 'pending' => 0];
        }

        $requirements = $this->requirements
            ->requirementsForMembershipType($membershipTypeId)
            ->filter(fn (array $item) => $item['requirement'] === 'required');

        $total = $requirements->count();

        if ($total === 0) {
            return ['total' => 0, 'pending' => 0];
        }

        $documents = $member?->currentMembershipTerm?->memberDocuments ?? collect();

        $pending = $requirements->filter(function (array $requirement) use ($documents) {
            $document = $documents->firstWhere('document_type_id', $requirement['document_type_id']);

            return ! $document || $document->status !== 'approved';
        })->count();

        return ['total' => $total, 'pending' => $pending];
    }
}
