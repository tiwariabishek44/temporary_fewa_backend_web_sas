<?php

namespace App\Livewire\Admin\Cms;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\Banner;
use App\Models\BannerSlot;
use App\Models\BannerSlotAssignment;
use App\Models\File;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Component;
use Livewire\WithPagination;

class AppSliderTable extends Component
{
    use InteractsWithToasts;
    use WithPagination;

    public string $search = '';

    public string $status = 'all';

    public string $active = 'all';

    protected $paginationTheme = 'tailwind';

    public int $slotId = 0;

    private ?BannerSlot $cachedSlot = null;

    public function mount(): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'cms.app-slider.manage'), 403);

        $slotId = BannerSlot::query()->where('code', 'app_home_top')->value('id');

        abort_if(! $slotId, 404, 'App slider slot missing.');

        $this->slotId = (int) $slotId;
    }

    public function updating(string $property): void
    {
        if (in_array($property, ['search', 'status', 'active'], true)) {
            $this->resetPage();
        }
    }

    public function publish(int $bannerId): void
    {
        $this->updateBannerStatus($bannerId, 'published');
    }

    public function markDraft(int $bannerId): void
    {
        $this->updateBannerStatus($bannerId, 'draft');
    }

    public function archive(int $bannerId): void
    {
        $this->updateBannerStatus($bannerId, 'archived');
    }

    public function toggleActive(int $bannerId): void
    {
        $assignment = $this->assignmentQuery($bannerId)->firstOrFail();
        $assignment->update([
            'is_active' => ! $assignment->is_active,
        ]);

        $this->toastSuccess(
            $assignment->is_active
                ? __('cms.app_slider.notifications.activated')
                : __('cms.app_slider.notifications.deactivated')
        );
    }

    public function delete(int $bannerId): void
    {
        $banner = $this->bannerQuery()
            ->with(['image', 'assignments'])
            ->findOrFail($bannerId);

        DB::transaction(function () use ($banner): void {
            $assignment = $banner->assignments->firstWhere('banner_slot_id', $this->slotId);

            if ($assignment) {
                $assignment->delete();
            }

            $otherAssignmentsExist = $banner->assignments()
                ->where('banner_slot_id', '!=', $this->slotId)
                ->exists();

            if (! $otherAssignmentsExist) {
                $file = $banner->image;
                $banner->delete();
                $this->deleteFileIfUnused($file);

                return;
            }

            $banner->refresh();
        });

        $this->toastSuccess(__('cms.app_slider.notifications.deleted'));
    }

    public function render(): View
    {
        $slot = $this->slot();

        $sliderItems = $this->bannerQuery()
            ->with(['image', 'assignments' => fn ($query) => $query->where('banner_slot_id', $this->slotId)])
            ->orderByDesc('updated_at')
            ->paginate(12);

        return view('livewire.admin.cms.app-slider-table', [
            'slot' => $slot,
            'sliderItems' => $sliderItems,
        ]);
    }

    private function updateBannerStatus(int $bannerId, string $status): void
    {
        $banner = $this->bannerQuery()->findOrFail($bannerId);

        DB::transaction(function () use ($banner, $status): void {
            $payload = [
                'publish_status' => $status,
                'updated_by' => auth('admin')->id(),
            ];

            if ($status === 'published') {
                $payload['published_at'] = $banner->published_at ?? now();
            } elseif ($status === 'archived') {
                $payload['published_at'] = null;
            }

            $banner->update($payload);
        });

        $messageKey = match ($status) {
            'published' => 'cms.app_slider.notifications.published',
            'archived' => 'cms.app_slider.notifications.archived',
            default => 'cms.app_slider.notifications.drafted',
        };

        $this->toastSuccess(__($messageKey));
    }

    private function bannerQuery(): Builder
    {
        return Banner::query()
            ->whereHas('assignments', fn (Builder $query): Builder => $query->where('banner_slot_id', $this->slotId))
            ->when($this->search !== '', function (Builder $query): void {
                $search = '%'.$this->search.'%';

                $query->where(function (Builder $inner) use ($search): void {
                    $inner
                        ->where('title_en', 'like', $search)
                        ->orWhere('title_ne', 'like', $search)
                        ->orWhere('alt_text_en', 'like', $search)
                        ->orWhere('alt_text_ne', 'like', $search);
                });
            })
            ->when($this->status !== 'all', fn (Builder $query): Builder => $query->where('publish_status', $this->status))
            ->when($this->active !== 'all', function (Builder $query): void {
                $isActive = $this->active === 'active';

                $query->whereHas('assignments', function (Builder $assignment) use ($isActive): void {
                    $assignment->where('banner_slot_id', $this->slotId)->where('is_active', $isActive);
                });
            });
    }

    private function assignmentQuery(int $bannerId): Builder
    {
        return BannerSlotAssignment::query()
            ->where('banner_id', $bannerId)
            ->where('banner_slot_id', $this->slotId);
    }

    private function slot(): BannerSlot
    {
        if (! $this->cachedSlot) {
            $this->cachedSlot = BannerSlot::query()->findOrFail($this->slotId);
        }

        return $this->cachedSlot;
    }

    private function deleteFileIfUnused(?File $file): void
    {
        if (! $file) {
            return;
        }

        $isReferenced = Banner::query()
            ->where('image_file_id', $file->id)
            ->exists();

        if ($isReferenced) {
            return;
        }

        if (Storage::disk($file->disk)->exists($file->path)) {
            Storage::disk($file->disk)->delete($file->path);
        }

        $file->delete();
    }
}
