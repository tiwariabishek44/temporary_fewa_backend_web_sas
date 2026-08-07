<?php

namespace App\Livewire\Admin\Legal;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\LegalCategory;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Log;
use Livewire\Component;
use Livewire\WithPagination;
use Throwable;

class LegalCategoryTable extends Component
{
    use InteractsWithToasts;
    use WithPagination;

    public bool $hasLoadError = false;

    public function mount(): void
    {
        $admin = auth('admin')->user();
        abort_unless(PermissionHelper::adminCan($admin, 'legal.view'), 403);
    }

    public function delete(int $id): void
    {
        // Read access (legal.view) renders the table; deletion is a mutation
        // and must be gated by legal.manage. The blade also hides the delete
        // button from view-only admins, but enforce server-side too.
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'legal.manage'), 403);

        $category = LegalCategory::query()->findOrFail($id);

        if ($category->documents()->exists()) {
            $this->toastError(__('legal.admin.toasts.category_in_use'));

            return;
        }

        $category->delete();
        $this->toastSuccess(__('legal.admin.toasts.category_deleted'));
    }

    public function render(): View
    {
        $this->hasLoadError = false;

        try {
            $categories = LegalCategory::query()
                ->withCount('documents')
                ->orderBy('sort_order')
                ->orderBy('id')
                ->paginate(20);
        } catch (Throwable $e) {
            Log::error('LegalCategoryTable load failed', ['exception' => $e]);
            $this->hasLoadError = true;
            $categories = new LengthAwarePaginator([], 0, 20);
        }

        return view('livewire.admin.legal.legal-category-table', [
            'categories' => $categories,
        ]);
    }
}
