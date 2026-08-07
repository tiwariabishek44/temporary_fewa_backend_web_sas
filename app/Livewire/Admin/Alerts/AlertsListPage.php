<?php

namespace App\Livewire\Admin\Alerts;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\Alert;
use App\Services\Alerts\AlertModerator;
use App\Services\Alerts\AlertPublisher;
use App\Support\Modules\AlertCategoryCatalog;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Log;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Per-sub-org admin moderation queue. Tabs map 1:1 to Alert::STATUS_* values
 * plus a "hidden" sidebar. All actions are gated by suborg.alerts.moderate
 * (read) and suborg.alerts.moderate (write) at route + middleware level — see
 * routes/web.php.
 */
class AlertsListPage extends Component
{
    use InteractsWithToasts;
    use WithPagination;

    public string $tab = Alert::STATUS_PENDING;

    public string $search = '';

    public ?string $categoryFilter = null;

    /** @var list<string> */
    public array $tabs = [
        Alert::STATUS_PENDING,
        Alert::STATUS_ACTIVE,
        Alert::STATUS_RESOLVED,
        Alert::STATUS_FALSE_ALARM,
        Alert::STATUS_ARCHIVED,
        Alert::STATUS_HIDDEN,
    ];

    public function updatedTab(): void
    {
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedCategoryFilter(): void
    {
        $this->resetPage();
    }

    public function approve(int $alertId, AlertPublisher $publisher): void
    {
        $alert = Alert::query()->findOrFail($alertId);
        if ($alert->status !== Alert::STATUS_PENDING) {
            $this->toastError('Only pending alerts can be approved.');

            return;
        }

        $publisher->publish($alert, actorAdminUserId: auth('admin')->id());
        $this->toastSuccess('Alert approved and broadcasted.');
    }

    public function hide(int $alertId, AlertModerator $moderator): void
    {
        $alert = Alert::query()->findOrFail($alertId);
        $moderator->hide($alert, (int) auth('admin')->id());
        $this->toastSuccess('Alert hidden.');
    }

    public function restore(int $alertId, AlertModerator $moderator): void
    {
        $alert = Alert::query()->findOrFail($alertId);
        $moderator->restore($alert, (int) auth('admin')->id());
        $this->toastSuccess('Alert restored.');
    }

    public function markResolved(int $alertId, AlertModerator $moderator): void
    {
        $alert = Alert::query()->findOrFail($alertId);
        $moderator->markResolved($alert, actorAdminUserId: (int) auth('admin')->id());
        $this->toastSuccess('Marked as resolved.');
    }

    public function markFalseAlarm(int $alertId, AlertModerator $moderator): void
    {
        $alert = Alert::query()->findOrFail($alertId);
        $moderator->markFalseAlarm($alert, (int) auth('admin')->id());
        $this->toastSuccess('Marked as false alarm.');
    }

    public function render(): View
    {
        $query = Alert::query()
            ->where('status', $this->tab)
            ->with(['photos', 'postedByUser', 'postedByAdmin'])
            ->orderByDesc('created_at');

        if ($this->search !== '') {
            $like = '%'.$this->search.'%';
            $query->where(function ($q) use ($like): void {
                $q->where('title_en', 'like', $like)
                    ->orWhere('title_ne', 'like', $like)
                    ->orWhere('body_en', 'like', $like);
            });
        }
        if ($this->categoryFilter !== null && $this->categoryFilter !== '') {
            $query->where('category', $this->categoryFilter);
        }

        $alerts = $query->paginate(20);

        $tabCounts = Alert::query()
            ->selectRaw('status, COUNT(*) as count')
            ->groupBy('status')
            ->pluck('count', 'status');

        return view('livewire.admin.alerts.alerts-list-page', [
            'alerts' => $alerts,
            'tabCounts' => $tabCounts,
            'categories' => AlertCategoryCatalog::catalog(),
        ])->layout('layouts.dashboard', [
            'title' => __('Theft & Fraud Alerts'),
        ]);
    }
}
