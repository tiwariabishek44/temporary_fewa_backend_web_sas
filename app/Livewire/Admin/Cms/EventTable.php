<?php

namespace App\Livewire\Admin\Cms;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\Event;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\WithPagination;

class EventTable extends Component
{
    use InteractsWithToasts;
    use WithPagination;

    public string $search = '';

    public string $status = 'all';

    public string $timeframe = 'all';

    protected $paginationTheme = 'tailwind';

    public function mount(): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'cms.events.manage'), 403);
    }

    public function updating(string $property): void
    {
        if (in_array($property, ['search', 'status', 'timeframe'], true)) {
            $this->resetPage();
        }
    }

    public function publish(int $eventId): void
    {
        $this->assertCanPublish();

        $event = Event::query()->findOrFail($eventId);
        $event->forceFill([
            'publish_status' => 'published',
            'published_at' => $event->published_at ?? now(),
        ])->save();

        $this->toastSuccess(__('events.admin.notifications.published'));
    }

    public function archive(int $eventId): void
    {
        $event = Event::query()->findOrFail($eventId);
        $event->forceFill([
            'publish_status' => 'archived',
            'published_at' => null,
        ])->save();

        $this->toastSuccess(__('events.admin.notifications.archived'));
    }

    public function markDraft(int $eventId): void
    {
        $event = Event::query()->findOrFail($eventId);
        $event->forceFill([
            'publish_status' => 'draft',
        ])->save();

        $this->toastSuccess(__('events.admin.notifications.drafted'));
    }

    public function toggleFeatured(int $eventId): void
    {
        $event = Event::query()->findOrFail($eventId);
        $event->forceFill([
            'is_featured' => ! $event->is_featured,
        ])->save();

        $message = $event->is_featured
            ? __('events.admin.notifications.featured_on')
            : __('events.admin.notifications.featured_off');

        $this->toastSuccess($message);
    }

    public function render(): View
    {
        $events = Event::query()
            ->with('author')
            ->when($this->search !== '', function (Builder $query): void {
                $search = '%'.$this->search.'%';

                $query->where(function (Builder $builder) use ($search): void {
                    $builder
                        ->where('title_en', 'like', $search)
                        ->orWhere('title_ne', 'like', $search)
                        ->orWhere('venue_en', 'like', $search)
                        ->orWhere('venue_ne', 'like', $search);
                });
            })
            ->when($this->status !== 'all', fn (Builder $query): Builder => $query->where('publish_status', $this->status))
            ->when($this->timeframe === 'upcoming', fn (Builder $query): Builder => $query->upcoming())
            ->when($this->timeframe === 'past', fn (Builder $query): Builder => $query->past())
            ->orderBy('starts_at', 'desc')
            ->orderByDesc('id')
            ->paginate(12);

        return view('livewire.admin.cms.event-table', [
            'events' => $events,
        ]);
    }

    private function assertCanPublish(): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'cms.events.publish')) {
            throw ValidationException::withMessages([
                'status' => __('permissions.messages.generic', ['permission' => 'cms.events.publish']),
            ]);
        }
    }
}
