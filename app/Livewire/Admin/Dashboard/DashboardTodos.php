<?php

namespace App\Livewire\Admin\Dashboard;

use App\Models\AdminTodo;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class DashboardTodos extends Component
{
    public string $newTitle = '';

    public function addTodo(): void
    {
        $this->validate([
            'newTitle' => ['required', 'string', 'max:500'],
        ]);

        $adminId = auth('admin')->id();

        AdminTodo::query()
            ->where('admin_user_id', $adminId)
            ->increment('order_index');

        AdminTodo::create([
            'admin_user_id' => $adminId,
            'title' => trim($this->newTitle),
            'order_index' => 0,
            'status' => 'todo',
        ]);

        $this->newTitle = '';
    }

    public function toggleStatus(int $id): void
    {
        $todo = AdminTodo::query()
            ->where('id', $id)
            ->where('admin_user_id', auth('admin')->id())
            ->first();

        if (! $todo) {
            return;
        }

        $todo->update(['status' => $todo->isDone() ? 'todo' : 'done']);
    }

    public function render(): View
    {
        $todos = AdminTodo::query()
            ->where('admin_user_id', auth('admin')->id())
            ->where('status', 'todo')
            ->orderBy('order_index')
            ->take(8)
            ->get();

        return view('livewire.admin.dashboard.dashboard-todos', [
            'todos' => $todos,
        ]);
    }
}
