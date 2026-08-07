<?php

namespace App\Livewire\Admin\SavingSchemes;

use App\Models\SavingScheme;
use App\Models\SavingSchemeCategory;
use App\Support\Permissions\PermissionHelper;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class SavingSchemeTable extends Component
{
    use WithPagination;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(as: 'status', except: '')]
    public string $status = '';

    #[Url(as: 'cat', except: '')]
    public ?int $categoryId = null;

    public function mount(): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'saving_schemes.view'), 403);
    }

    public function updating(): void
    {
        $this->resetPage();
    }

    public function delete(int $id): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'saving_schemes.delete'), 403);
        SavingScheme::query()->whereKey($id)->first()?->delete();
        session()->flash('saving_schemes_status', __('saving_schemes.deleted'));
    }

    public function render(): View
    {
        $query = SavingScheme::query()->with('category')->ordered();

        if ($this->search !== '') {
            $query->search($this->search);
        }
        if ($this->status !== '') {
            $query->where('status', $this->status);
        }
        if ($this->categoryId) {
            $query->byCategory($this->categoryId);
        }

        $admin = auth('admin')->user();

        return view('livewire.admin.saving-schemes.saving-scheme-table', [
            'schemes' => $query->paginate(20),
            'categories' => SavingSchemeCategory::query()->active()->get(),
            'canCreate' => PermissionHelper::adminCan($admin, 'saving_schemes.create'),
            'canUpdate' => PermissionHelper::adminCan($admin, 'saving_schemes.update'),
            'canDelete' => PermissionHelper::adminCan($admin, 'saving_schemes.delete'),
        ]);
    }
}
