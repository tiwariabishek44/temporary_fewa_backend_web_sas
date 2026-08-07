<?php

namespace App\Livewire\Admin\Cms;

use App\Actions\Account\AnonymizeUserAction;
use App\Actions\Account\DeactivatePublicDataAction;
use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\RemovalRequest;
use App\Models\User;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\WithPagination;

class RemovalRequestTable extends Component
{
    use InteractsWithToasts;
    use WithPagination;

    public string $search = '';

    public string $filterType = '';

    public string $filterStatus = '';

    protected $queryString = [
        'search' => ['except' => ''],
        'filterType' => ['except' => ''],
        'filterStatus' => ['except' => ''],
    ];

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingFilterType(): void
    {
        $this->resetPage();
    }

    public function updatingFilterStatus(): void
    {
        $this->resetPage();
    }

    /**
     * Resolve the user a removal request refers to, by exact phone (the match
     * key) and then email. Includes soft-deleted users so an already-actioned
     * account still shows its matched row.
     */
    public function matchedUserFor(RemovalRequest $request): ?User
    {
        $user = User::withTrashed()->where('phone', $request->phone)->first();

        if ($user === null && filled($request->email)) {
            $user = User::withTrashed()->where('email', $request->email)->first();
        }

        return $user;
    }

    public function anonymize(int $id): void
    {
        $this->authorizeManage();

        $request = RemovalRequest::findOrFail($id);
        $user = $this->matchedUserFor($request);

        if ($user === null) {
            $this->toastError(__('cms.removal_requests.no_match'));

            return;
        }

        app(AnonymizeUserAction::class)($user, $request->reason);

        $this->complete($request, $user->id);

        $this->toastSuccess(__('cms.removal_requests.actioned.anonymized'));
    }

    public function deactivatePublicData(int $id): void
    {
        $this->authorizeManage();

        $request = RemovalRequest::findOrFail($id);
        $user = $this->matchedUserFor($request);

        if ($user === null) {
            $this->toastError(__('cms.removal_requests.no_match'));

            return;
        }

        app(DeactivatePublicDataAction::class)($user);

        $this->complete($request, $user->id);

        $this->toastSuccess(__('cms.removal_requests.actioned.deactivated'));
    }

    public function setStatus(int $id, string $status): void
    {
        $this->authorizeManage();

        abort_unless(in_array($status, [
            RemovalRequest::STATUS_PENDING,
            RemovalRequest::STATUS_IN_PROGRESS,
            RemovalRequest::STATUS_COMPLETED,
            RemovalRequest::STATUS_REJECTED,
        ], true), 422);

        $request = RemovalRequest::findOrFail($id);

        $request->forceFill([
            'status' => $status,
            'handled_by' => auth('admin')->id(),
            'handled_at' => now(),
        ])->save();

        $this->toastSuccess(__('cms.removal_requests.status_updated'));
    }

    private function complete(RemovalRequest $request, int $matchedUserId): void
    {
        $request->forceFill([
            'status' => RemovalRequest::STATUS_COMPLETED,
            'matched_user_id' => $matchedUserId,
            'handled_by' => auth('admin')->id(),
            'handled_at' => now(),
        ])->save();
    }

    private function authorizeManage(): void
    {
        abort_unless(
            PermissionHelper::adminCan(auth('admin')->user(), 'cms.removal-requests.manage'),
            403
        );
    }

    public function render(): View
    {
        abort_unless(
            PermissionHelper::adminCan(auth('admin')->user(), 'cms.removal-requests.view'),
            403
        );

        $requests = RemovalRequest::query()
            ->when($this->search, function ($query, string $term): void {
                $query->where(function ($sub) use ($term): void {
                    $sub->where('name', 'like', "%{$term}%")
                        ->orWhere('phone', 'like', "%{$term}%")
                        ->orWhere('email', 'like', "%{$term}%")
                        ->orWhere('reason', 'like', "%{$term}%");
                });
            })
            ->when($this->filterType, fn ($query) => $query->where('type', $this->filterType))
            ->when($this->filterStatus, fn ($query) => $query->where('status', $this->filterStatus))
            ->orderByDesc('submitted_at')
            ->paginate(15);

        return view('livewire.admin.cms.removal-request-table', [
            'requests' => $requests,
        ])->layout('layouts.dashboard', [
            'title' => __('cms.removal_requests.title'),
        ]);
    }
}
