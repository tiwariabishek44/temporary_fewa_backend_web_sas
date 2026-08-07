<?php

namespace App\Livewire\Admin\Cms;

use App\Events\NoticePublished;
use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\Notice;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Sub-Orgs SP1 Phase A (Task W / wrap): master-only full-management screen.
 * See NewsTable's docblock for the full rationale -- Notice carries the same
 * SubOrgScope global scope (host-keyed, not acting-admin-keyed), so this
 * screen is gated master-only, mirroring SubOrgTable's isMasterAdmin() guard.
 * Zero-impact: every current admin has sub_org_id === null (isMasterAdmin()
 * true), so this guard is a no-op today.
 */
class NoticeTable extends Component
{
    use InteractsWithToasts;
    use WithPagination;

    public string $search = '';

    public string $validity = 'current';

    public ?string $membershipStatus = null;

    public string $channel = 'all';

    public ?int $userId = null;

    /**
     * @var array<string,string>
     */
    public array $membershipStatusOptions = [];

    protected $paginationTheme = 'tailwind';

    public function mount(): void
    {
        $this->guardMasterOnly();

        $this->membershipStatusOptions = [
            'active' => __('membership.status.active'),
            'pending' => __('membership.status.pending'),
            'expired' => __('membership.status.expired'),
            'suspended' => __('membership.status.suspended'),
        ];
    }

    public function updating(string $property): void
    {
        if (
            in_array($property, [
                'search',
                'validity',
                'membershipStatus',
                'channel',
                'userId',
            ], true)
        ) {
            $this->resetPage();
        }
    }

    public function updatedUserId($value): void
    {
        $this->userId = $value ? (int) $value : null;
    }

    public function publish(int $noticeId): void
    {
        $this->guardMasterOnly();
        $this->assertCanPublish();

        $notice = Notice::query()->findOrFail($noticeId);
        $wasPublished = $notice->publish_status === 'published';
        $notice->forceFill([
            'publish_status' => 'published',
            'published_at' => $notice->published_at ?? now(),
        ])->save();

        if (! $wasPublished) {
            NoticePublished::dispatch($notice->fresh());
        }

        $this->toastSuccess(__('notices.admin.notifications.published'));
    }

    public function archive(int $noticeId): void
    {
        $this->guardMasterOnly();

        $notice = Notice::query()->findOrFail($noticeId);
        $notice->forceFill([
            'publish_status' => 'archived',
            'published_at' => null,
        ])->save();

        $this->toastSuccess(__('notices.admin.notifications.archived'));
    }

    public function markDraft(int $noticeId): void
    {
        $this->guardMasterOnly();

        $notice = Notice::query()->findOrFail($noticeId);
        $notice->forceFill([
            'publish_status' => 'draft',
        ])->save();

        $this->toastSuccess(__('notices.admin.notifications.drafted'));
    }

    public function render(): View
    {
        $now = Carbon::now();

        $notices = Notice::query()
            ->when($this->search !== '', function (Builder $query): void {
                $search = '%'.$this->search.'%';
                $query->where(function (Builder $builder) use ($search): void {
                    $builder
                        ->where('title_en', 'like', $search)
                        ->orWhere('title_ne', 'like', $search)
                        ->orWhere('body_en', 'like', $search)
                        ->orWhere('body_ne', 'like', $search);
                });
            })
            ->when($this->channel !== 'all', function (Builder $query): void {
                $mask = match ($this->channel) {
                    'push' => 2,
                    'sms' => 4,
                    'email' => 8,
                    default => 1,
                };

                $query->whereRaw('(channel_mask & ?) = ?', [$mask, $mask]);
            })
            ->when($this->validity === 'current', function (Builder $query) use ($now): void {
                $query->where(function (Builder $builder) use ($now): void {
                    $builder->whereNull('valid_from')->orWhere('valid_from', '<=', $now);
                })->where(function (Builder $builder) use ($now): void {
                    $builder->whereNull('valid_to')->orWhere('valid_to', '>=', $now);
                });
            })
            ->when($this->validity === 'future', function (Builder $query) use ($now): void {
                $query->where(function (Builder $builder) use ($now): void {
                    $builder->where('valid_from', '>', $now);
                });
            })
            ->when($this->validity === 'expired', function (Builder $query) use ($now): void {
                $query->where(function (Builder $builder) use ($now): void {
                    $builder->whereNotNull('valid_to')
                        ->where('valid_to', '<', $now);
                });
            })
            ->when($this->membershipStatus, function (Builder $query): void {
                $status = $this->membershipStatus;
                $query->where(function (Builder $builder) use ($status): void {
                    $builder->whereJsonContains('audience_snapshot->membership_status', $status);
                });
            })
            ->when($this->userId, function (Builder $query): void {
                $query->whereJsonContains('audience_snapshot->user_ids', (int) $this->userId);
            })
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->paginate(12);

        return view('livewire.admin.cms.notice-table', [
            'notices' => $notices,
            'membershipStatusOptions' => $this->membershipStatusOptions,
        ]);
    }

    private function assertCanPublish(): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'cms.notices.publish')) {
            throw ValidationException::withMessages([
                'status' => __('permissions.messages.generic', ['permission' => 'cms.notices.publish']),
            ]);
        }
    }

    private function guardMasterOnly(): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'cms.notices.manage'), 403);
        abort_unless((bool) auth('admin')->user()?->isMasterAdmin(), 403);
    }
}
