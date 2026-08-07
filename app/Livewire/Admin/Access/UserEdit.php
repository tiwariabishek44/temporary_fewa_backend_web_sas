<?php

namespace App\Livewire\Admin\Access;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\AdminUser;
use App\Models\Role;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

class UserEdit extends Component
{
    use InteractsWithToasts;

    public AdminUser $adminUser;

    public string $name;

    public string $username;

    public ?string $email;

    public bool $is_active;

    public string $password = '';

    public string $password_confirmation = '';

    public ?int $selectedRole = null;

    public function mount(AdminUser $adminUser): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'rbac.manage'), 403);

        $this->adminUser = $adminUser->load(['roles', 'permissions']);
        $this->name = $adminUser->name;
        $this->username = $adminUser->username;
        $this->email = $adminUser->email;
        $this->is_active = (bool) $adminUser->is_active;
        $this->selectedRole = $adminUser->roles->pluck('id')->map(fn ($id) => (int) $id)->first();
    }

    public function save(): void
    {
        $validated = $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'username' => ['required', 'alpha_dash', 'max:120', Rule::unique('admin_users', 'username')->ignore($this->adminUser->id)],
            'email' => ['nullable', 'email', 'max:255', Rule::unique('admin_users', 'email')->ignore($this->adminUser->id)],
            'is_active' => ['boolean'],
            'password' => ['nullable', 'string', 'min:8', 'confirmed'],
            'selectedRole' => ['required', 'integer', Rule::exists('roles', 'id')],
        ]);

        $roleId = (int) $validated['selectedRole'];

        $this->guardSuperadminRetention($roleId, (bool) $validated['is_active']);

        $this->adminUser->forceFill([
            'name' => $validated['name'],
            'username' => $validated['username'],
            'email' => $validated['email'] ?? null,
            'is_active' => (bool) $validated['is_active'],
        ]);

        if (! empty($validated['password'])) {
            $this->adminUser->password = Hash::make($validated['password']);
        }

        $this->adminUser->save();

        $this->adminUser->roles()->sync([$roleId]);
        $this->adminUser->permissions()->sync([]);

        $this->toastSuccess(__('access.users.updated'));

        $this->redirect(route('admin.access.users.index'), navigate: true);
    }

    private function guardSuperadminRetention(int $roleId, bool $proposedActive): void
    {
        $superadminRole = Role::query()->where('name', 'superadmin')->first();

        if (! $superadminRole) {
            return;
        }

        $assigningSuperadmin = $roleId === $superadminRole->id;

        if (! $assigningSuperadmin) {
            $otherSuperadmins = $superadminRole->adminUsers()
                ->where('admin_users.id', '!=', $this->adminUser->id)
                ->count();

            if ($otherSuperadmins === 0) {
                throw ValidationException::withMessages([
                    'selectedRole' => __('access.users.validation.last_superadmin'),
                ]);
            }
        }

        if (! $proposedActive && $assigningSuperadmin) {
            $otherActiveSuperadmins = $superadminRole->adminUsers()
                ->where('admin_users.id', '!=', $this->adminUser->id)
                ->where('is_active', true)
                ->count();

            if ($otherActiveSuperadmins === 0) {
                throw ValidationException::withMessages([
                    'is_active' => __('access.users.validation.superadmin_inactive'),
                ]);
            }
        }
    }

    public function render(): View
    {
        $roles = Role::query()->orderBy('display_name')->orderBy('name')->get();

        return view('livewire.admin.access.user-edit', [
            'roles' => $roles,
        ])->layout('layouts.dashboard', [
            'title' => __('access.users.edit_title', ['name' => $this->adminUser->name]),
        ]);
    }
}
