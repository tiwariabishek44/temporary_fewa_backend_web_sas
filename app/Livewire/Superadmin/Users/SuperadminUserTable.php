<?php

namespace App\Livewire\Superadmin\Users;

use App\Models\SuperadminUser;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\WithPagination;

class SuperadminUserTable extends Component
{
    use WithPagination;

    public string $search = '';

    protected $paginationTheme = 'tailwind';

    public function updating(string $property): void
    {
        if ($property === 'search') {
            $this->resetPage();
        }
    }

    public function toggleActive(int $userId): void
    {
        $user = SuperadminUser::findOrFail($userId);

        // Prevent deactivating yourself
        if ($user->id === auth('superadmin')->id()) {
            session()->flash('error', 'You cannot deactivate your own account.');
            return;
        }

        $user->update(['is_active' => ! $user->is_active]);
        session()->flash('message', "User '{$user->name}' " . ($user->is_active ? 'activated' : 'deactivated') . '.');
    }

    public function render(): View
    {
        $users = SuperadminUser::query()
            ->when($this->search !== '', function ($query): void {
                $query->where(function ($sub): void {
                    $sub->where('name', 'like', '%' . $this->search . '%')
                        ->orWhere('email', 'like', '%' . $this->search . '%');
                });
            })
            ->orderBy('name')
            ->paginate(15);

        return view('livewire.superadmin.users.superadmin-user-table', [
            'users' => $users,
        ])->layout('layouts.superadmin-dashboard', [
            'title' => 'Superadmin Users',
        ]);
    }
}
