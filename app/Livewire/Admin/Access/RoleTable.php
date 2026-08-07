<?php

namespace App\Livewire\Admin\Access;

use App\Models\Role;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Log;
use Livewire\Component;
use Livewire\WithPagination;
use Throwable;

class RoleTable extends Component
{
    use WithPagination;

    public string $search = '';

    public bool $hasLoadError = false;

    protected $paginationTheme = 'tailwind';

    public function mount(): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'rbac.manage'), 403);
    }

    public function updating(string $property): void
    {
        if ($property === 'search') {
            $this->resetPage();
        }
    }

    public function render(): View
    {
        $this->hasLoadError = false;

        try {
            $roles = Role::query()
                ->withCount(['adminUsers', 'permissions'])
                ->when($this->search !== '', function ($query): void {
                    $query->where(function ($sub): void {
                        $sub->where('name', 'like', '%'.$this->search.'%')
                            ->orWhere('display_name', 'like', '%'.$this->search.'%');
                    });
                })
                ->orderByRaw('COALESCE(display_name, name) asc')
                ->paginate(10);
        } catch (Throwable $e) {
            Log::error('RoleTable load failed', ['exception' => $e]);
            $this->hasLoadError = true;
            $roles = new LengthAwarePaginator([], 0, 10);
        }

        return view('livewire.admin.access.role-table', [
            'roles' => $roles,
        ])->layout('layouts.dashboard', [
            'title' => __('access.roles.title'),
        ]);
    }
}
