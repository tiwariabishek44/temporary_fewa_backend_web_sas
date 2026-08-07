<?php

namespace App\Livewire\Admin\Access;

use App\Models\AdminUser;
use App\Models\Role;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\WithPagination;

class UserTable extends Component
{
    use WithPagination;

    public string $search = '';

    public ?int $role = null;

    protected $paginationTheme = 'tailwind';

    public function mount(): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'rbac.manage'), 403);
    }

    public function updating(string $property): void
    {
        if (in_array($property, ['search', 'role'], true)) {
            $this->resetPage();
        }
    }

    public function render(): View
    {
        $users = AdminUser::query()
            ->with(['roles'])
            ->when($this->search !== '', function ($query): void {
                $query->where(function ($sub): void {
                    $sub->where('name', 'like', '%'.$this->search.'%')
                        ->orWhere('username', 'like', '%'.$this->search.'%')
                        ->orWhere('email', 'like', '%'.$this->search.'%');
                });
            })
            ->when($this->role, function ($query): void {
                $query->whereHas('roles', function ($roleQuery): void {
                    $roleQuery->where('roles.id', $this->role);
                });
            })
            ->orderBy('name')
            ->paginate(10);

        return view('livewire.admin.access.user-table', [
            'users' => $users,
            'roles' => Role::query()->orderBy('display_name')->orderBy('name')->get(),
        ])->layout('layouts.dashboard', [
            'title' => __('access.users.title'),
        ]);
    }
}
