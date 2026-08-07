<?php

namespace App\Livewire\Admin\Access;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\Permission;
use App\Models\Role;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Component;

class RoleEdit extends Component
{
    use InteractsWithToasts;

    public Role $role;

    public string $name;

    public ?string $display_name;

    /**
     * @var array<int, int>
     */
    public array $selectedPermissions = [];

    public function mount(Role $role): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'rbac.manage'), 403);

        $this->role = $role->load(['permissions', 'adminUsers']);
        $this->name = $role->name;
        $this->display_name = $role->display_name;
        $this->selectedPermissions = $role->permissions->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    public function save(): void
    {
        $validated = $this->validate([
            'name' => ['required', 'alpha_dash', 'max:120', Rule::unique('roles', 'name')->ignore($this->role->id)],
            'display_name' => ['nullable', 'string', 'max:120'],
            'selectedPermissions' => ['array'],
            'selectedPermissions.*' => ['integer', Rule::exists('permissions', 'id')],
        ]);

        $this->role->forceFill([
            'name' => $validated['name'],
            'display_name' => $validated['display_name'] ?: null,
        ])->save();

        $permissionIds = collect($validated['selectedPermissions'] ?? [])->map(fn ($id) => (int) $id)->values()->all();
        $this->role->permissions()->sync($permissionIds);

        $this->toastSuccess(__('access.roles.saved'));

        $this->redirect(route('admin.access.roles.index'), navigate: true);
    }

    public function render(): View
    {
        $permissions = Permission::query()
            ->orderBy('group')
            ->orderBy('display_name')
            ->orderBy('name')
            ->get()
            ->groupBy(fn (Permission $permission) => $permission->group ?? 'general');

        return view('livewire.admin.access.role-edit', [
            'permissions' => $permissions,
            'assignedUsers' => $this->role->adminUsers()->orderBy('name')->get(),
        ])->layout('layouts.dashboard', [
            'title' => __('access.roles.edit_title'),
        ]);
    }
}
