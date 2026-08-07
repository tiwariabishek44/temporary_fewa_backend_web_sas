<?php

namespace App\Livewire\Admin\Access;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\AdminUser;
use App\Models\Role;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Livewire\Component;

class UserCreate extends Component
{
    use InteractsWithToasts;

    public string $name = '';

    public string $username = '';

    public ?string $email = null;

    public string $password = '';

    public string $password_confirmation = '';

    public bool $is_active = true;

    public ?int $selectedRole = null;

    public function mount(): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'rbac.manage'), 403);
    }

    public function save(): mixed
    {
        $validated = $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'username' => ['required', 'alpha_dash', 'max:120', Rule::unique('admin_users', 'username')],
            'email' => ['nullable', 'email', 'max:255', Rule::unique('admin_users', 'email')],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'is_active' => ['boolean'],
            'selectedRole' => ['required', 'integer', Rule::exists('roles', 'id')],
        ]);

        $adminUser = AdminUser::query()->create([
            'name' => $validated['name'],
            'username' => $validated['username'],
            'email' => $validated['email'] ?? null,
            'password' => Hash::make($validated['password']),
            'is_active' => (bool) $validated['is_active'],
        ]);

        $adminUser->roles()->sync([(int) $validated['selectedRole']]);

        // BOTH channels on purpose. The toast alone is invisible across a
        // `navigate: true` redirect: Livewire's dispatch hook runs BEFORE its
        // redirect hook, so the toast is appended to the CURRENT body, which
        // `Alpine.navigate()` then destroys via `document.body.replaceWith()`.
        // The app re-inits its toast root only on DOMContentLoaded and nothing
        // listens for `livewire:navigated`, so the toast never reappears.
        // The flash survives because the destination is genuinely re-fetched
        // from the server, and the users list renders `session('status')`.
        $this->toastSuccess(__('access.users.created'));
        session()->flash('status', __('access.users.created'));

        return $this->redirect(route('admin.access.users.index'), navigate: true);
    }

    public function render(): View
    {
        $roles = Role::query()->orderBy('display_name')->orderBy('name')->get();

        return view('livewire.admin.access.user-create', [
            'roles' => $roles,
        ])->layout('layouts.dashboard', [
            'title' => __('access.users.create_title'),
        ]);
    }
}
