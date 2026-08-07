<?php

namespace App\Livewire\Admin\Downloads;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\Download;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Component;
use Livewire\WithPagination;

class DownloadTable extends Component
{
    use InteractsWithToasts;
    use WithPagination;

    public string $search = '';

    public string $statusFilter = 'all';

    protected $paginationTheme = 'tailwind';

    public function mount(): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'downloads.manage'), 403);
    }

    public function updating(string $property): void
    {
        if (in_array($property, ['search', 'statusFilter'], true)) {
            $this->resetPage();
        }
    }

    public function publish(int $downloadId): void
    {
        $download = Download::query()->findOrFail($downloadId);
        $download->forceFill([
            'publish_status' => 'published',
            'published_at' => $download->published_at ?? now(),
        ])->save();

        $this->toastSuccess(__('downloads.admin.notifications.published'));
    }

    public function archive(int $downloadId): void
    {
        $download = Download::query()->findOrFail($downloadId);
        $download->forceFill([
            'publish_status' => 'archived',
            'published_at' => null,
        ])->save();

        $this->toastSuccess(__('downloads.admin.notifications.archived'));
    }

    public function markDraft(int $downloadId): void
    {
        $download = Download::query()->findOrFail($downloadId);
        $download->forceFill([
            'publish_status' => 'draft',
        ])->save();

        $this->toastSuccess(__('downloads.admin.notifications.drafted'));
    }

    public function deleteDownload(int $downloadId): void
    {
        $download = Download::query()->findOrFail($downloadId);

        if ($download->file) {
            \Storage::disk($download->file->disk)->delete($download->file->path);
            $download->file->delete();
        }

        $download->delete();
        $this->toastSuccess(__('downloads.admin.notifications.deleted'));
    }

    public function render(): View
    {
        $downloads = Download::query()
            ->with('file')
            ->when($this->search !== '', function (Builder $query): void {
                $search = '%'.$this->search.'%';
                $query->where(function (Builder $builder) use ($search): void {
                    $builder
                        ->where('title_en', 'like', $search)
                        ->orWhere('title_ne', 'like', $search);
                });
            })
            ->when($this->statusFilter !== 'all', function (Builder $query): void {
                $query->where('publish_status', $this->statusFilter);
            })
            ->orderBy('sort_order')
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->paginate(12);

        return view('livewire.admin.downloads.download-table', [
            'downloads' => $downloads,
        ]);
    }
}
