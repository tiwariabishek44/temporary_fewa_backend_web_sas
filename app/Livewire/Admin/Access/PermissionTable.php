<?php

namespace App\Livewire\Admin\Access;

use App\Models\Permission;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class PermissionTable extends Component
{
    public function mount(): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'rbac.manage'), 403);
    }

    public function render(): View
    {
        $permissions = Permission::query()
            ->orderBy('group')
            ->orderBy('display_name')
            ->orderBy('name')
            ->get()
            ->groupBy(fn (Permission $permission) => $permission->group ?? 'general');

        return view('livewire.admin.access.permission-table', [
            'permissions' => $permissions,
        ])->layout('layouts.dashboard', [
            'title' => __('access.permissions.title'),
        ]);
    }
}
