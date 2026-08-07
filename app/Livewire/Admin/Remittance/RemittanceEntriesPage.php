<?php

namespace App\Livewire\Admin\Remittance;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\RemittanceEntry;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Storage;
use Livewire\Component;
use Livewire\WithPagination;

class RemittanceEntriesPage extends Component
{
    use InteractsWithToasts;
    use WithPagination;

    public function mount(): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'remittance.view')) {
            abort(403);
        }
    }

    public function delete(int $id): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'remittance.manage')) {
            abort(403);
        }

        $entry = RemittanceEntry::findOrFail($id);

        // Clean up this provider's uploaded images so they don't orphan on disk.
        Storage::disk('public')->deleteDirectory("remittance-providers/{$entry->id}");

        $entry->delete();

        $this->toastSuccess(__('remittance.entry_deleted'));
    }

    public function render(): View
    {
        $entries = RemittanceEntry::query()
            ->orderBy('sort_order')
            ->orderByDesc('id')
            ->paginate(20);

        return view('livewire.admin.remittance.remittance-entries-page', [
            'entries' => $entries,
        ])->layout('layouts.dashboard');
    }
}
