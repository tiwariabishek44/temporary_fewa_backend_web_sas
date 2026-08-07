<?php

namespace App\Livewire\Admin\Cms;

use App\Events\PressReleasePublished;
use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\PressRelease;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\WithPagination;

class PressReleaseTable extends Component
{
    use InteractsWithToasts;
    use WithPagination;

    protected $paginationTheme = 'tailwind';

    public function mount(): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'cms.press_releases.manage'), 403);
    }

    public function publish(int $pressReleaseId): void
    {
        $this->assertCanPublish();

        $pressRelease = PressRelease::query()->findOrFail($pressReleaseId);
        $wasPublished = $pressRelease->publish_status === 'published';
        $pressRelease->forceFill([
            'publish_status' => 'published',
            'published_at' => $pressRelease->published_at ?? now(),
        ])->save();

        if (! $wasPublished) {
            PressReleasePublished::dispatch($pressRelease->fresh());
        }

        $this->toastSuccess(__('press_releases.admin.notifications.published'));
    }

    public function archive(int $pressReleaseId): void
    {
        $pressRelease = PressRelease::query()->findOrFail($pressReleaseId);
        $pressRelease->forceFill([
            'publish_status' => 'archived',
            'published_at' => null,
        ])->save();

        $this->toastSuccess(__('press_releases.admin.notifications.archived'));
    }

    public function markDraft(int $pressReleaseId): void
    {
        $pressRelease = PressRelease::query()->findOrFail($pressReleaseId);
        $pressRelease->forceFill([
            'publish_status' => 'draft',
        ])->save();

        $this->toastSuccess(__('press_releases.admin.notifications.drafted'));
    }

    public function toggleFeatured(int $pressReleaseId): void
    {
        $pressRelease = PressRelease::query()->findOrFail($pressReleaseId);
        $pressRelease->forceFill([
            'is_featured' => ! $pressRelease->is_featured,
        ])->save();

        $message = $pressRelease->is_featured
            ? __('press_releases.admin.notifications.featured_on')
            : __('press_releases.admin.notifications.featured_off');

        $this->toastSuccess($message);
    }

    public function render(): View
    {
        $pressReleases = PressRelease::query()
            ->with('author')
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->paginate(12);

        return view('livewire.admin.cms.press-release-table', [
            'pressReleases' => $pressReleases,
        ]);
    }

    private function assertCanPublish(): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'cms.press_releases.publish')) {
            throw ValidationException::withMessages([
                'status' => __('permissions.messages.generic', ['permission' => 'cms.press_releases.publish']),
            ]);
        }
    }
}
