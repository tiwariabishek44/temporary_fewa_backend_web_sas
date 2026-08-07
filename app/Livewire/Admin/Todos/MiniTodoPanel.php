<?php

namespace App\Livewire\Admin\Todos;

use App\Models\AdminTodo;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class MiniTodoPanel extends Component
{
    public string $quickTitle = '';

    public bool $panelOpen = false;

    public function togglePanel(): void
    {
        $this->panelOpen = ! $this->panelOpen;
    }

    public function closePanel(): void
    {
        $this->panelOpen = false;
    }

    public function quickAdd(): void
    {
        $title = trim($this->quickTitle);
        if ($title === '' || mb_strlen($title) > 500) {
            return;
        }

        $adminId = auth('admin')->id();

        // Shift all existing todos down by 1
        AdminTodo::query()
            ->where('admin_user_id', $adminId)
            ->increment('order_index');

        AdminTodo::create([
            'admin_user_id' => $adminId,
            'title' => $title,
            'order_index' => 0,
            'status' => 'todo',
        ]);

        $this->quickTitle = '';
    }

    public function quickToggle(int $id): void
    {
        $todo = AdminTodo::query()
            ->where('id', $id)
            ->where('admin_user_id', auth('admin')->id())
            ->first();

        if ($todo) {
            $todo->update(['status' => $todo->isDone() ? 'todo' : 'done']);
        }
    }

    public function quickDelete(int $id): void
    {
        AdminTodo::query()
            ->where('id', $id)
            ->where('admin_user_id', auth('admin')->id())
            ->delete();
    }

    public function render(): View
    {
        $todos = AdminTodo::query()
            ->where('admin_user_id', auth('admin')->id())
            ->where('status', 'todo')
            ->where('created_at', '>=', now()->subDays(100))
            ->orderBy('order_index')
            ->limit(10)
            ->get();

        $pendingCount = AdminTodo::query()
            ->where('admin_user_id', auth('admin')->id())
            ->where('status', 'todo')
            ->where('created_at', '>=', now()->subDays(100))
            ->count();

        return view('livewire.admin.todos.mini-todo-panel', [
            'todos' => $todos,
            'pendingCount' => $pendingCount,
        ]);
    }
}
