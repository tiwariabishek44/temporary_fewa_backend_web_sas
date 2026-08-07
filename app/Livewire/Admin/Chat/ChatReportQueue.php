<?php

namespace App\Livewire\Admin\Chat;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\AdminUser;
use App\Models\ChatMessageReport;
use App\Services\Chat\ChatModerationService;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Admin chat moderation queue (AC-UGC-2 — Apple Guideline 1.2). Surfaces
 * user-submitted reports (a reported message OR a reported user) to a moderator
 * newest-first, filterable by status, and lets the admin TRIAGE each report:
 * mark it reviewed (no action needed) or dismiss it (spam / invalid).
 *
 * The heavier ACTIONS (AC-UGC-6 — moderation SLA tooling) let a moderator
 * resolve a report within an SLA: {@see deleteReportedMessage()} removes the
 * reported message (redacted in the API via ChatModerationService) and
 * {@see banReportedUser()} ejects the offending user from the chat surface.
 * Both stamp the report status=actioned with the reviewing admin + timestamp.
 */
class ChatReportQueue extends Component
{
    use InteractsWithToasts;
    use WithPagination;

    public string $filterStatus = '';

    protected string $paginationTheme = 'tailwind';

    protected $queryString = [
        'filterStatus' => ['except' => ''],
    ];

    public function updatingFilterStatus(): void
    {
        $this->resetPage();
    }

    /**
     * Mark a report as reviewed — the admin saw it and decided no further
     * action is needed. Stamps the reviewing admin + timestamp.
     */
    public function markReviewed(int $id): void
    {
        $this->transition($id, ChatMessageReport::STATUS_REVIEWED);
        $this->toastSuccess(__('chat.reports.marked_reviewed'));
    }

    /**
     * Dismiss a report — spam / invalid / no violation. Stamps reviewer + time.
     */
    public function dismiss(int $id): void
    {
        $this->transition($id, ChatMessageReport::STATUS_DISMISSED);
        $this->toastSuccess(__('chat.reports.dismissed'));
    }

    /**
     * AC-UGC-6: remove the reported message (redacted in the API + uncounted as
     * unread via ChatModerationService), then stamp the report as actioned. A
     * no-op with a friendly toast on a user-level report (no attached message).
     */
    public function deleteReportedMessage(int $id, ChatModerationService $moderation): void
    {
        $this->authorizeManage();

        $report = ChatMessageReport::query()->with('message')->findOrFail($id);

        if (! $report->message) {
            $this->toastError(__('chat.reports.no_message_to_remove'));

            return;
        }

        $moderation->removeMessage($report->message, $this->actingAdmin());
        $this->actionReport($report);

        $this->toastSuccess(__('chat.reports.message_removed'));
    }

    /**
     * AC-UGC-6: ban the offending user from the chat surface — the reported_user
     * for a user-level report, or the message's author for a message-level
     * report — then stamp the report as actioned. A no-op with a friendly toast
     * when neither target can be resolved.
     */
    public function banReportedUser(int $id, ChatModerationService $moderation): void
    {
        $this->authorizeManage();

        $report = ChatMessageReport::query()->with(['reportedUser', 'message.senderUser'])->findOrFail($id);

        $target = $report->reportedUser ?? $report->message?->senderUser;

        if (! $target) {
            $this->toastError(__('chat.reports.no_user_to_ban'));

            return;
        }

        $moderation->banUser($target, $this->actingAdmin(), $report->reason);
        $this->actionReport($report);

        $this->toastSuccess(__('chat.reports.user_banned'));
    }

    private function transition(int $id, string $status): void
    {
        $this->authorizeManage();

        $report = ChatMessageReport::findOrFail($id);

        $report->forceFill([
            'status' => $status,
            'reviewed_by_admin_id' => auth('admin')->id(),
            'reviewed_at' => now(),
        ])->save();
    }

    /**
     * Stamp a report as actioned (AC-UGC-6) with the reviewing admin + time.
     */
    private function actionReport(ChatMessageReport $report): void
    {
        $report->forceFill([
            'status' => ChatMessageReport::STATUS_ACTIONED,
            'reviewed_by_admin_id' => auth('admin')->id(),
            'reviewed_at' => now(),
        ])->save();
    }

    private function actingAdmin(): AdminUser
    {
        /** @var AdminUser $admin */
        $admin = auth('admin')->user();

        return $admin;
    }

    private function authorizeManage(): void
    {
        abort_unless(
            PermissionHelper::adminCan(auth('admin')->user(), 'chats.manage'),
            403
        );
    }

    public function render(): View
    {
        $this->authorizeManage();

        $reports = ChatMessageReport::query()
            ->with([
                'reporter:id,name',
                'reportedUser:id,name',
                'message:id,chat_id,body,sender_user_id',
                'reviewer:id,name',
            ])
            ->when($this->filterStatus !== '', fn ($q) => $q->where('status', $this->filterStatus))
            ->latest('created_at')
            ->paginate(20);

        return view('livewire.admin.chat.chat-report-queue', [
            'reports' => $reports,
        ])->layout('layouts.dashboard', [
            'title' => __('chat.reports.title'),
        ]);
    }
}
