<?php

namespace App\Livewire\Admin\Access;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\Permission;
use App\Models\Role;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Component;

class RoleCreate extends Component
{
    use InteractsWithToasts;

    public string $name = '';

    public string $display_name = '';

    /**
     * @var array<int, int>
     */
    public array $selectedPermissions = [];

    public function mount(): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'rbac.manage'), 403);
    }

    public function save(): mixed
    {
        $validated = $this->validate([
            'name' => ['required', 'alpha_dash', 'max:120', Rule::unique('roles', 'name')],
            'display_name' => ['nullable', 'string', 'max:120'],
            'selectedPermissions' => ['array'],
            'selectedPermissions.*' => ['integer', Rule::exists('permissions', 'id')],
        ]);

        $role = Role::query()->create([
            'name' => $validated['name'],
            'display_name' => $validated['display_name'] ?: null,
        ]);

        $permissionIds = collect($validated['selectedPermissions'] ?? [])->map(fn ($id) => (int) $id)->values()->all();
        $role->permissions()->sync($permissionIds);

        // Toast + flash together — see the note in UserCreate::save(): a toast
        // dispatched alongside a `navigate: true` redirect is appended to the
        // outgoing body and destroyed by the body swap, so the flash rendered
        // by the roles list is what the admin actually sees.
        $this->toastSuccess(__('access.roles.saved'));
        session()->flash('status', __('access.roles.saved'));

        return $this->redirect(route('admin.access.roles.index'), navigate: true);
    }

    public function render(): View
    {
        $permissions = Permission::query()
            ->orderBy('group')
            ->orderBy('display_name')
            ->orderBy('name')
            ->get()
            ->groupBy(fn (Permission $permission) => $permission->group ?? 'general');

        return view('livewire.admin.access.role-create', [
            'permissions' => $permissions,
        ])->layout('layouts.dashboard', [
            'title' => __('access.roles.create_title'),
        ]);
    }
}
