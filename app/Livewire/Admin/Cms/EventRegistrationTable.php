<?php

namespace App\Livewire\Admin\Cms;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\Event;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Log;
use Livewire\Component;
use Livewire\WithPagination;
use Throwable;

class EventRegistrationTable extends Component
{
    use InteractsWithToasts;
    use WithPagination;

    public Event $event;

    public string $search = '';

    public string $status = 'all';

    public bool $hasLoadError = false;

    protected $paginationTheme = 'tailwind';

    public function mount(Event $event): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'cms.events.manage'), 403);

        $this->event = $event;
    }

    public function updating(string $property): void
    {
        if (in_array($property, ['search', 'status'], true)) {
            $this->resetPage();
        }
    }

    public function markAttended(int $registrationId): void
    {
        $registration = $this->event->registrations()->findOrFail($registrationId);
        $registration->forceFill([
            'status' => 'attended',
            'marked_attended_by' => auth('admin')->id(),
        ])->save();

        $this->toastSuccess(__('events.admin.registrations.notifications.marked_attended'));
    }

    public function markCancelled(int $registrationId): void
    {
        $registration = $this->event->registrations()->findOrFail($registrationId);
        $registration->forceFill([
            'status' => 'cancelled',
            'cancelled_at' => now(),
        ])->save();

        $this->toastSuccess(__('events.admin.registrations.notifications.cancelled'));
    }

    public function markRegistered(int $registrationId): void
    {
        $registration = $this->event->registrations()->findOrFail($registrationId);
        $registration->forceFill([
            'status' => 'registered',
            'cancelled_at' => null,
        ])->save();

        $this->toastSuccess(__('events.admin.registrations.notifications.restored'));
    }

    public function render(): View
    {
        $this->hasLoadError = false;

        try {
            $registrations = $this->event->registrations()
                ->with('user')
                ->when($this->search !== '', function (Builder $query): void {
                    $like = '%'.$this->search.'%';

                    $query->whereHas('user', function (Builder $builder) use ($like): void {
                        $builder
                            ->where('name', 'like', $like)
                            ->orWhere('email', 'like', $like)
                            ->orWhere('phone', 'like', $like);
                    });
                })
                ->when($this->status !== 'all', fn (Builder $query): Builder => $query->where('status', $this->status))
                ->orderByDesc('registered_at')
                ->paginate(20);

            $counts = [
                'total' => $this->event->registrations()->count(),
                'registered' => $this->event->registrations()->where('status', 'registered')->count(),
                'attended' => $this->event->registrations()->where('status', 'attended')->count(),
                'cancelled' => $this->event->registrations()->where('status', 'cancelled')->count(),
            ];
        } catch (Throwable $e) {
            Log::error('EventRegistrationTable load failed', ['exception' => $e]);
            $this->hasLoadError = true;
            $registrations = new LengthAwarePaginator([], 0, 20);
            $counts = ['total' => 0, 'registered' => 0, 'attended' => 0, 'cancelled' => 0];
        }

        return view('livewire.admin.cms.event-registration-table', [
            'registrations' => $registrations,
            'counts' => $counts,
        ])->layout('layouts.dashboard', [
            'title' => __('events.admin.registrations.title', ['event' => $this->event->title_en]),
        ]);
    }
}
