<?php

namespace App\Livewire\Admin\Legal;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\LegalCategory;
use App\Models\LegalDocument;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class LegalDocumentTable extends Component
{
    use InteractsWithToasts;
    use WithPagination;

    #[Url(as: 'status')]
    public string $statusFilter = '';

    #[Url(as: 'category')]
    public ?int $categoryFilter = null;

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

        $document = LegalDocument::query()->findOrFail($id);

        foreach ($document->attachments()->with('file')->get() as $att) {
            if ($att->file) {
                Storage::disk($att->file->disk)->delete($att->file->path);
                $att->file->delete();
            }
            $att->delete();
        }

        $document->delete();
        $this->toastSuccess(__('legal.admin.toasts.document_deleted'));
    }

    public function render(): View
    {
        $documents = LegalDocument::query()
            ->with('category')
            ->when($this->statusFilter !== '', fn ($q) => $q->where('status', $this->statusFilter))
            ->when($this->categoryFilter, fn ($q) => $q->where('legal_category_id', $this->categoryFilter))
            ->orderByDesc('updated_at')
            ->paginate(20);

        return view('livewire.admin.legal.legal-document-table', [
            'documents' => $documents,
            'categories' => LegalCategory::query()->ordered()->get(),
        ]);
    }
}
