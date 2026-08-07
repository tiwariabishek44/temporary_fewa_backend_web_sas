<?php

namespace App\Livewire\Admin\Media;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\MediaAlbum;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Livewire\Component;
use Livewire\WithPagination;
use Throwable;

class AlbumTable extends Component
{
    use InteractsWithToasts;
    use WithPagination;

    public string $search = '';

    public ?string $status = null;

    public ?string $featured = null;

    public bool $hasLoadError = false;

    protected $paginationTheme = 'tailwind';

    public function mount(): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'media.manage'), 403);
    }

    public function updating(string $property): void
    {
        if (in_array($property, ['search', 'status', 'featured'], true)) {
            $this->resetPage();
        }
    }

    public function changeStatus(int $albumId, string $publishStatus): void
    {
        $album = MediaAlbum::query()->withCount('activeItems')->findOrFail($albumId);

        if ($publishStatus === 'published' && ! PermissionHelper::adminCan(auth('admin')->user(), 'media.publish')) {
            $this->toastWarning(__('media.admin.albums.permissions.publish'));

            return;
        }

        if ($publishStatus === 'published' && $album->active_items_count === 0) {
            $this->toastWarning(__('media.admin.albums.validation.publish_requires_items'));

            return;
        }

        $album->forceFill([
            'publish_status' => $publishStatus,
            'published_at' => $publishStatus === 'published' ? ($album->published_at ?? now()) : null,
            'updated_by' => auth('admin')->id(),
        ])->save();

        $this->toastSuccess(__('media.admin.albums.notifications.status_updated'));
    }

    public function toggleFeatured(int $albumId): void
    {
        $album = MediaAlbum::query()->findOrFail($albumId);

        $album->forceFill([
            'is_featured' => ! $album->is_featured,
            'updated_by' => auth('admin')->id(),
        ])->save();

        $this->toastSuccess(__('media.admin.albums.notifications.featured_toggled'));
    }

    public function deleteAlbum(int $albumId): void
    {
        $album = MediaAlbum::query()
            ->with(['coverFile', 'items.file'])
            ->findOrFail($albumId);

        foreach ($album->items as $item) {
            if ($item->file) {
                Storage::disk($item->file->disk)->delete($item->file->path);
                $item->file->delete();
            }
        }

        if ($album->coverFile) {
            Storage::disk($album->coverFile->disk)->delete($album->coverFile->path);
            $album->coverFile->delete();
        }

        $album->delete();
        $this->resetPage();

        $this->toastSuccess(__('media.admin.albums.notifications.deleted'));
    }

    public function render(): View
    {
        $this->hasLoadError = false;

        try {
            $albums = MediaAlbum::query()
                ->withCount('activeItems')
                ->with('coverFile')
                ->when($this->search !== '', function ($query): void {
                    $query->where(function ($sub): void {
                        $sub->where('title_en', 'like', '%'.$this->search.'%')
                            ->orWhere('title_ne', 'like', '%'.$this->search.'%')
                            ->orWhere('description_en', 'like', '%'.$this->search.'%');
                    });
                })
                ->when($this->status, fn ($query) => $query->where('publish_status', $this->status))
                ->when($this->featured === 'featured', fn ($query) => $query->where('is_featured', true))
                ->when($this->featured === 'not_featured', fn ($query) => $query->where('is_featured', false))
                ->orderByDesc('is_featured')
                ->orderBy('order_index')
                ->orderByDesc('published_at')
                ->paginate(12);
        } catch (Throwable $e) {
            Log::error('AlbumTable load failed', ['exception' => $e]);
            $this->hasLoadError = true;
            $albums = new LengthAwarePaginator([], 0, 12);
        }

        return view('livewire.admin.media.album-table', [
            'albums' => $albums,
        ])->layout('layouts.dashboard', [
            'title' => __('media.admin.albums.title'),
        ]);
    }
}
