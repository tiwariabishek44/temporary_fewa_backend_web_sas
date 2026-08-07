<?php

namespace App\Livewire\Admin\Cms;

use App\Events\NoticePublished;
use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\Notice;
use App\Models\NotificationJob;
use App\Models\NotificationRecipient;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Sub-Orgs SP1 Phase A (Task W / wrap): master-only delivery-report screen.
 * See NewsTable's docblock for the full rationale -- gated master-only,
 * mirroring SubOrgTable's isMasterAdmin() guard. Zero-impact: every current
 * admin has sub_org_id === null (isMasterAdmin() true), so this is a no-op
 * today.
 */
class NoticeDeliveryReport extends Component
{
    use InteractsWithToasts;
    use WithPagination;

    public string $search = '';

    public ?string $status = null;

    public string $channel = 'all';

    protected $paginationTheme = 'tailwind';

    public function mount(): void
    {
        $this->guardMasterOnly();
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingStatus(): void
    {
        $this->resetPage();
    }

    public function updatingChannel(): void
    {
        $this->resetPage();
    }

    public function render(): View
    {
        $notices = Notice::query()
            ->with([
                'notifications.jobs',
                'notifications.recipients',
            ])
            ->when($this->search !== '', function ($query): void {
                $query->where(function ($builder): void {
                    $builder->where('title_en', 'like', '%'.$this->search.'%')
                        ->orWhere('title_ne', 'like', '%'.$this->search.'%');
                });
            })
            ->when($this->status, fn ($query) => $query->where('publish_status', $this->status))
            ->when($this->channel !== 'all', function ($query): void {
                $mask = match ($this->channel) {
                    'push' => 2,
                    'sms' => 4,
                    'email' => 8,
                    default => 1,
                };

                $query->whereRaw('(channel_mask & ?) = ?', [$mask, $mask]);
            })
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->paginate(10, pageName: 'noticesPage');

        $rows = $notices->getCollection()->map(function (Notice $notice): array {
            $jobs = $notice->notifications->flatMap->jobs;
            $recipients = $notice->notifications->flatMap->recipients;

            return [
                'notice' => $notice,
                'job_stats' => $this->summariseJobs($jobs),
                'recipient_stats' => $this->summariseRecipients($recipients),
                'channel_stats' => $this->summariseChannels($jobs),
                'environment_stats' => $this->summariseEnvironments($jobs),
                'job_logs' => $this->formatJobLogs($jobs),
            ];
        });

        return view('livewire.admin.cms.notice-delivery-report', [
            'pagination' => $notices,
            'rows' => $rows,
        ]);
    }

    /**
     * @param  \Illuminate\Support\Collection<int,\App\Models\NotificationJob>  $jobs
     * @return array<string,int>
     */
    private function summariseJobs(Collection $jobs): array
    {
        return [
            'queued' => $jobs->where('status', 'queued')->count(),
            'succeeded' => $jobs->where('status', 'succeeded')->count(),
            'failed' => $jobs->where('status', 'failed')->count(),
        ];
    }

    /**
     * @param  \Illuminate\Support\Collection<int,NotificationRecipient>  $recipients
     * @return array<string,int>
     */
    private function summariseRecipients(Collection $recipients): array
    {
        return [
            'total' => $recipients->count(),
            'queued' => $recipients
                ->whereIn('status', [
                    NotificationRecipient::STATUS_PENDING,
                    NotificationRecipient::STATUS_QUEUED,
                ])->count(),
            'sent' => $recipients->where('status', NotificationRecipient::STATUS_SENT)->count(),
            'failed' => $recipients->where('status', NotificationRecipient::STATUS_FAILED)->count(),
        ];
    }

    /**
     * @param  \Illuminate\Support\Collection<int,\App\Models\NotificationJob>  $jobs
     * @return array<string,int>
     */
    private function summariseChannels(Collection $jobs): array
    {
        return [
            'in_app' => $jobs->where('channel', 'in_app')->count(),
            'push' => $jobs->where('channel', 'push')->count(),
            'sms' => $jobs->where('channel', 'sms')->count(),
            'email' => $jobs->where('channel', 'email')->count(),
        ];
    }

    /**
     * @param  Collection<int,NotificationJob>  $jobs
     * @return array<string,array<string,int>>
     */
    private function summariseEnvironments(Collection $jobs): array
    {
        return $jobs
            ->groupBy(fn (NotificationJob $job) => $job->environment ?? 'production')
            ->map(function (Collection $group): array {
                return [
                    'total' => $group->count(),
                    'queued' => $group->where('status', 'queued')->count(),
                    'succeeded' => $group->where('status', 'succeeded')->count(),
                    'failed' => $group->where('status', 'failed')->count(),
                ];
            })
            ->toArray();
    }

    /**
     * @param  Collection<int,NotificationJob>  $jobs
     * @return array<int,array<string,mixed>>
     */
    private function formatJobLogs(Collection $jobs): array
    {
        return $jobs->map(function (NotificationJob $job): array {
            return [
                'id' => $job->id,
                'channel' => $job->channel,
                'status' => $job->status,
                'environment' => $job->environment ?? 'production',
                'attempts' => $job->attempts,
                'last_attempt_at' => optional($job->last_attempt_at)->toIso8601String(),
                'error_code' => $job->error_code,
                'error_message' => $job->error_message,
                'log_context' => $job->log_context ?? [],
            ];
        })->values()->all();
    }

    public function retryDispatch(int $noticeId): void
    {
        // Master-only + specific-permission checks run BEFORE the model
        // lookup below, on purpose: this keeps the response identical (403)
        // for a suborg-scoped admin whether $noticeId exists or not, so an
        // arbitrary/guessed id can't be used to probe existence of another
        // suborg's (or master's) notices.
        $this->guardMasterOnly();
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'cms.notices.publish'), 403);

        $notice = Notice::query()->findOrFail($noticeId);

        NoticePublished::dispatch($notice->fresh());

        $this->toastSuccess(__('notices.admin.delivery_report.retry_queued'));
    }

    private function guardMasterOnly(): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'cms.notices.manage'), 403);
        abort_unless((bool) auth('admin')->user()?->isMasterAdmin(), 403);
    }
}
