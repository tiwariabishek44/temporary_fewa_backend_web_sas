<?php

namespace App\Livewire\Admin\Todos;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\AdminTodo;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class TodoPage extends Component
{
    use InteractsWithToasts;

    private const PER_PAGE = 50;

    private const MAX_ITEMS = 100;

    private const MAX_AGE_DAYS = 100;

    public string $newTitle = '';

    public string $filter = 'todo'; // todo | done

    public ?int $editingId = null;

    public string $editingTitle = '';

    /** IDs toggled in current view — kept visible until tab switch */
    public array $recentlyToggled = [];

    /** How many items to show (lazy loading) */
    public int $visibleCount = self::PER_PAGE;

    public function addTodo(): void
    {
        $this->validate([
            'newTitle' => ['required', 'string', 'max:500'],
        ]);

        $adminId = auth('admin')->id();

        // Shift all existing todos down by 1 so new one goes to top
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
        $todo = $this->findOwnTodo($id);
        if (! $todo) {
            return;
        }

        $newStatus = $todo->isDone() ? 'todo' : 'done';
        $todo->update(['status' => $newStatus]);

        // On the "todo" tab: keep ticked items visible until tab switch
        // On the "done" tab: unticking sends it back to todo immediately (no keep)
        if ($this->filter === 'todo' && $newStatus === 'done') {
            $this->recentlyToggled[] = $id;
        }
    }

    public function startEditing(int $id): void
    {
        $todo = $this->findOwnTodo($id);
        if (! $todo) {
            return;
        }

        $this->editingId = $id;
        $this->editingTitle = $todo->title;
    }

    public function saveEdit(): void
    {
        if (! $this->editingId) {
            return;
        }

        $this->validate([
            'editingTitle' => ['required', 'string', 'max:500'],
        ]);

        $todo = $this->findOwnTodo($this->editingId);
        if ($todo) {
            $todo->update(['title' => trim($this->editingTitle)]);
        }

        $this->cancelEdit();
    }

    public function cancelEdit(): void
    {
        $this->editingId = null;
        $this->editingTitle = '';
    }

    public function deleteTodo(int $id): void
    {
        $todo = $this->findOwnTodo($id);
        $todo?->delete();

        $this->recentlyToggled = array_values(array_diff($this->recentlyToggled, [$id]));
    }

    public function moveUp(int $id): void
    {
        $this->reorder($id, -1);
    }

    public function moveDown(int $id): void
    {
        $this->reorder($id, 1);
    }

    public function loadMore(): void
    {
        $this->visibleCount = min($this->visibleCount + self::PER_PAGE, self::MAX_ITEMS);
    }

    public function setFilter(string $filter): void
    {
        if (in_array($filter, ['todo', 'done'], true)) {
            $this->filter = $filter;
            $this->recentlyToggled = [];
            $this->visibleCount = self::PER_PAGE;
        }
    }

    public function render(): View
    {
        $adminId = auth('admin')->id();
        $cutoff = now()->subDays(self::MAX_AGE_DAYS);

        // Get items matching the current filter + any recently toggled items
        // Limited to MAX_AGE_DAYS old and MAX_ITEMS total
        $todos = AdminTodo::query()
            ->where('admin_user_id', $adminId)
            ->where('created_at', '>=', $cutoff)
            ->where(function ($q) {
                $q->where('status', $this->filter);
                if (! empty($this->recentlyToggled)) {
                    $q->orWhereIn('id', $this->recentlyToggled);
                }
            })
            ->orderBy('order_index')
            ->limit(self::MAX_ITEMS)
            ->get();

        $totalInList = $todos->count();
        $visibleTodos = $todos->take($this->visibleCount);
        $hasMore = $totalInList > $this->visibleCount;

        $counts = AdminTodo::query()
            ->where('admin_user_id', $adminId)
            ->where('created_at', '>=', $cutoff)
            ->selectRaw("COUNT(*) as total, SUM(CASE WHEN status = 'done' THEN 1 ELSE 0 END) as done_count")
            ->first();

        return view('livewire.admin.todos.todo-page', [
            'todos' => $visibleTodos,
            'totalCount' => $counts->total ?? 0,
            'doneCount' => $counts->done_count ?? 0,
            'hasMore' => $hasMore,
        ])->layout('layouts.dashboard', [
            'title' => __('todos.heading'),
        ]);
    }

    private function findOwnTodo(int $id): ?AdminTodo
    {
        return AdminTodo::query()
            ->where('id', $id)
            ->where('admin_user_id', auth('admin')->id())
            ->first();
    }

    private function reorder(int $id, int $direction): void
    {
        $todos = AdminTodo::query()
            ->where('admin_user_id', auth('admin')->id())
            ->where('status', $this->filter)
            ->orderBy('order_index')
            ->get();

        $index = $todos->search(fn (AdminTodo $t) => $t->id === $id);
        if ($index === false) {
            return;
        }

        $swapIndex = $index + $direction;
        if ($swapIndex < 0 || $swapIndex >= $todos->count()) {
            return;
        }

        $currentOrder = $todos[$index]->order_index;
        $swapOrder = $todos[$swapIndex]->order_index;

        $todos[$index]->update(['order_index' => $swapOrder]);
        $todos[$swapIndex]->update(['order_index' => $currentOrder]);
    }
}
