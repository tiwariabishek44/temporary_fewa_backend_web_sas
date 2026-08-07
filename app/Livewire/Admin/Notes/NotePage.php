<?php

namespace App\Livewire\Admin\Notes;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\AdminNote;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class NotePage extends Component
{
    use InteractsWithToasts;

    private const PER_PAGE = 50;

    private const MAX_ITEMS = 100;

    public string $newTitle = '';

    public string $newBody = '';

    public ?int $editingId = null;

    public string $editingTitle = '';

    public string $editingBody = '';

    public ?int $viewingId = null;

    public int $visibleCount = self::PER_PAGE;

    public function addNote(): void
    {
        $this->validate([
            'newTitle' => ['required', 'string', 'max:255'],
            'newBody' => ['nullable', 'string', 'max:5000'],
        ]);

        $adminId = auth('admin')->id();

        AdminNote::query()
            ->where('admin_user_id', $adminId)
            ->increment('order_index');

        AdminNote::create([
            'admin_user_id' => $adminId,
            'title' => trim($this->newTitle),
            'body' => trim($this->newBody) ?: null,
            'order_index' => 0,
        ]);

        $this->newTitle = '';
        $this->newBody = '';
    }

    public function viewNote(int $id): void
    {
        $note = $this->findOwnNote($id);
        if (! $note) {
            return;
        }

        $this->viewingId = $this->viewingId === $id ? null : $id;
        $this->cancelEdit();
    }

    public function startEditing(int $id): void
    {
        $note = $this->findOwnNote($id);
        if (! $note) {
            return;
        }

        $this->editingId = $id;
        $this->editingTitle = $note->title;
        $this->editingBody = $note->body ?? '';
        $this->viewingId = $id;
    }

    public function saveEdit(): void
    {
        if (! $this->editingId) {
            return;
        }

        $this->validate([
            'editingTitle' => ['required', 'string', 'max:255'],
            'editingBody' => ['nullable', 'string', 'max:5000'],
        ]);

        $note = $this->findOwnNote($this->editingId);
        if ($note) {
            $note->update([
                'title' => trim($this->editingTitle),
                'body' => trim($this->editingBody) ?: null,
            ]);
        }

        $this->cancelEdit();
    }

    public function cancelEdit(): void
    {
        $this->editingId = null;
        $this->editingTitle = '';
        $this->editingBody = '';
    }

    public function deleteNote(int $id): void
    {
        $note = $this->findOwnNote($id);
        $note?->delete();

        if ($this->viewingId === $id) {
            $this->viewingId = null;
        }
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

    public function render(): View
    {
        $adminId = auth('admin')->id();

        $notes = AdminNote::query()
            ->where('admin_user_id', $adminId)
            ->orderBy('order_index')
            ->limit(self::MAX_ITEMS)
            ->get();

        $totalInList = $notes->count();
        $visibleNotes = $notes->take($this->visibleCount);
        $hasMore = $totalInList > $this->visibleCount;

        return view('livewire.admin.notes.note-page', [
            'notes' => $visibleNotes,
            'totalCount' => $totalInList,
            'hasMore' => $hasMore,
        ])->layout('layouts.dashboard', [
            'title' => __('notes.heading'),
        ]);
    }

    private function findOwnNote(int $id): ?AdminNote
    {
        return AdminNote::query()
            ->where('id', $id)
            ->where('admin_user_id', auth('admin')->id())
            ->first();
    }

    private function reorder(int $id, int $direction): void
    {
        $notes = AdminNote::query()
            ->where('admin_user_id', auth('admin')->id())
            ->orderBy('order_index')
            ->get();

        $index = $notes->search(fn (AdminNote $n) => $n->id === $id);
        if ($index === false) {
            return;
        }

        $swapIndex = $index + $direction;
        if ($swapIndex < 0 || $swapIndex >= $notes->count()) {
            return;
        }

        $currentOrder = $notes[$index]->order_index;
        $swapOrder = $notes[$swapIndex]->order_index;

        $notes[$index]->update(['order_index' => $swapOrder]);
        $notes[$swapIndex]->update(['order_index' => $currentOrder]);
    }
}
