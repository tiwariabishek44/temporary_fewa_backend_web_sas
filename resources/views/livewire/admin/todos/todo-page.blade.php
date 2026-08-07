<div class="space-y-6">
    <header class="flex items-center justify-between">
        <h2 class="font-display text-2xl font-semibold text-text">{{ __('todos.heading') }}</h2>
        @if ($totalCount > 0)
            <span class="text-sm text-text-muted">
                {{ $doneCount }}/{{ $totalCount }} {{ __('todos.completed') }}
            </span>
        @endif
    </header>

    {{-- Add Todo --}}
    <form wire:submit.prevent="addTodo" class="flex gap-3">
        <input type="text"
            wire:model="newTitle"
            placeholder="{{ __('todos.placeholder') }}"
            class="flex-1 border border-border bg-white px-4 py-2.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
            maxlength="500">
        <button type="submit"
            class="inline-flex items-center gap-2 bg-brand-primary px-5 py-2.5 text-sm font-medium text-white transition hover:bg-brand-primary-hover focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
            wire:loading.attr="disabled">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4">
                <path d="M10.75 4.75a.75.75 0 0 0-1.5 0v4.5h-4.5a.75.75 0 0 0 0 1.5h4.5v4.5a.75.75 0 0 0 1.5 0v-4.5h4.5a.75.75 0 0 0 0-1.5h-4.5v-4.5Z" />
            </svg>
            {{ __('todos.add') }}
        </button>
    </form>
    @error('newTitle')
        <p class="text-xs text-status-danger">{{ $message }}</p>
    @enderror

    {{-- Filter Tabs --}}
    <nav class="flex gap-1 border-b border-border">
        @foreach (['todo' => __('todos.filter.todo'), 'done' => __('todos.filter.done')] as $key => $label)
            <button type="button"
                wire:click="setFilter('{{ $key }}')"
                class="px-4 py-2 text-sm font-medium border-b-2 transition-colors
                    {{ $filter === $key
                        ? 'border-brand-primary text-brand-primary'
                        : 'border-transparent text-text-muted hover:text-text hover:border-border' }}">
                {{ $label }}
            </button>
        @endforeach
    </nav>

    {{-- Todo List --}}
    <div class="space-y-1" id="todo-list">
        @forelse ($todos as $index => $todo)
            <div class="flex items-center gap-3 border border-border bg-white px-4 py-3 transition hover:border-brand-primary/40 hover:bg-surface/50 cursor-grab active:cursor-grabbing"
                wire:key="todo-{{ $todo->id }}"
                data-todo-id="{{ $todo->id }}"
                draggable="true">
                {{-- S.N. --}}
                <span class="w-6 flex-shrink-0 text-xs text-text-muted text-right">{{ $index + 1 }}.</span>

                {{-- Checkbox --}}
                <button type="button"
                    wire:click="toggleStatus({{ $todo->id }})"
                    class="flex h-5 w-5 flex-shrink-0 items-center justify-center rounded border transition
                        {{ $todo->isDone()
                            ? 'border-status-success bg-status-success text-white'
                            : 'border-border hover:border-brand-primary' }}">
                    @if ($todo->isDone())
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-3.5 w-3.5">
                            <path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 0 1 .143 1.052l-7.25 9a.75.75 0 0 1-1.127.075l-4.25-4.25a.75.75 0 1 1 1.06-1.06l3.686 3.686 6.725-8.35a.75.75 0 0 1 1.013-.153Z" clip-rule="evenodd" />
                        </svg>
                    @endif
                </button>

                {{-- Title --}}
                @if ($editingId === $todo->id)
                    <form wire:submit.prevent="saveEdit" class="flex flex-1 gap-2">
                        <input type="text"
                            wire:model="editingTitle"
                            class="flex-1 border border-brand-primary bg-white px-3 py-1 text-sm focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                            maxlength="500"
                            autofocus>
                        <button type="submit" class="text-xs font-medium text-brand-primary hover:underline">{{ __('todos.save') }}</button>
                        <button type="button" wire:click="cancelEdit" class="text-xs font-medium text-text-muted hover:underline">{{ __('todos.cancel') }}</button>
                    </form>
                @else
                    <span class="flex-1 text-sm {{ $todo->isDone() ? 'text-text-muted line-through' : 'text-text' }}"
                        wire:click="startEditing({{ $todo->id }})"
                        role="button"
                        title="{{ __('todos.click_to_edit') }}">
                        {{ $todo->title }}
                    </span>
                @endif

                {{-- Actions --}}
                <div class="flex items-center gap-1">
                    <button type="button" wire:click="moveUp({{ $todo->id }})"
                        class="p-1 text-text-muted hover:text-text" title="{{ __('todos.move_up') }}">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4">
                            <path fill-rule="evenodd" d="M10 17a.75.75 0 0 1-.75-.75V5.612L5.29 9.77a.75.75 0 0 1-1.08-1.04l5.25-5.5a.75.75 0 0 1 1.08 0l5.25 5.5a.75.75 0 1 1-1.08 1.04l-3.96-4.158V16.25A.75.75 0 0 1 10 17Z" clip-rule="evenodd" />
                        </svg>
                    </button>
                    <button type="button" wire:click="moveDown({{ $todo->id }})"
                        class="p-1 text-text-muted hover:text-text" title="{{ __('todos.move_down') }}">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4">
                            <path fill-rule="evenodd" d="M10 3a.75.75 0 0 1 .75.75v10.638l3.96-4.158a.75.75 0 1 1 1.08 1.04l-5.25 5.5a.75.75 0 0 1-1.08 0l-5.25-5.5a.75.75 0 1 1 1.08-1.04l3.96 4.158V3.75A.75.75 0 0 1 10 3Z" clip-rule="evenodd" />
                        </svg>
                    </button>
                    {{-- Delete button only on Todo tab --}}
                    @if ($filter === 'todo')
                        <button type="button"
                            onclick="document.getElementById('delete-modal-{{ $todo->id }}').classList.remove('hidden')"
                            class="p-1 text-text-muted hover:text-status-danger" title="{{ __('todos.delete') }}">
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4">
                                <path fill-rule="evenodd" d="M6.28 5.22a.75.75 0 0 0-1.06 1.06L8.94 10l-3.72 3.72a.75.75 0 1 0 1.06 1.06L10 11.06l3.72 3.72a.75.75 0 1 0 1.06-1.06L11.06 10l3.72-3.72a.75.75 0 0 0-1.06-1.06L10 8.94 6.28 5.22Z" clip-rule="evenodd" />
                            </svg>
                        </button>
                    @endif
                </div>

                {{-- Delete Confirmation Modal (only rendered on Todo tab) --}}
                @if ($filter === 'todo')
                    <div id="delete-modal-{{ $todo->id }}" class="hidden fixed inset-0 z-50 flex items-center justify-center bg-black/50 backdrop-blur-sm" role="dialog" aria-modal="true" aria-labelledby="delete-todo-modal-title-{{ $todo->id }}">
                        <div class="w-full max-w-sm mx-4 bg-white rounded-lg shadow-xl p-6 space-y-4">
                            <h3 id="delete-todo-modal-title-{{ $todo->id }}" class="text-base font-semibold text-text">{{ __('todos.delete_title') }}</h3>
                            <p class="text-sm text-text-muted">{{ __('todos.confirm_delete') }}</p>
                            <div class="flex justify-end gap-3">
                                <button type="button"
                                    onclick="document.getElementById('delete-modal-{{ $todo->id }}').classList.add('hidden')"
                                    class="px-4 py-2 text-sm font-medium text-text-muted border border-border bg-white hover:bg-surface transition">
                                    {{ __('todos.cancel') }}
                                </button>
                                <button type="button"
                                    wire:click="deleteTodo({{ $todo->id }})"
                                    onclick="document.getElementById('delete-modal-{{ $todo->id }}').classList.add('hidden')"
                                    class="px-4 py-2 text-sm font-medium text-white bg-status-danger hover:bg-status-danger/90 transition">
                                    {{ __('todos.delete') }}
                                </button>
                            </div>
                        </div>
                    </div>
                @endif
            </div>
        @empty
            <div class="py-12 text-center text-sm text-text-muted">
                {{ $filter === 'done' ? __('todos.empty.done') : __('todos.empty.todo') }}
            </div>
        @endforelse
    </div>

    {{-- Load More --}}
    @if ($hasMore)
        <div class="flex justify-center">
            <button type="button"
                wire:click="loadMore"
                class="px-6 py-2 text-sm font-medium text-brand-primary border border-brand-primary/30 bg-white hover:bg-brand-primary/5 transition">
                {{ __('todos.load_more') }}
            </button>
        </div>
    @endif
</div>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    const list = document.getElementById('todo-list');
    if (!list) return;

    let draggedEl = null;
    let longPressTimer = null;

    list.addEventListener('dragstart', (e) => {
        const row = e.target.closest('[data-todo-id]');
        if (!row) return;
        draggedEl = row;
        row.style.opacity = '0.5';
        e.dataTransfer.effectAllowed = 'move';
    });

    list.addEventListener('dragend', () => {
        if (draggedEl) draggedEl.style.opacity = '';
        draggedEl = null;
        list.querySelectorAll('[data-todo-id]').forEach(el => el.classList.remove('border-brand-primary'));
    });

    list.addEventListener('dragover', (e) => {
        e.preventDefault();
        const target = e.target.closest('[data-todo-id]');
        if (!target || target === draggedEl) return;
        list.querySelectorAll('[data-todo-id]').forEach(el => el.classList.remove('border-brand-primary'));
        target.classList.add('border-brand-primary');
    });

    list.addEventListener('drop', (e) => {
        e.preventDefault();
        const target = e.target.closest('[data-todo-id]');
        if (!target || !draggedEl || target === draggedEl) return;

        const draggedId = parseInt(draggedEl.dataset.todoId);
        const rows = [...list.querySelectorAll('[data-todo-id]')];
        const draggedIdx = rows.indexOf(draggedEl);
        const targetIdx = rows.indexOf(target);
        const direction = targetIdx > draggedIdx ? 1 : -1;
        const steps = Math.abs(targetIdx - draggedIdx);

        for (let i = 0; i < steps; i++) {
            @this.call(direction > 0 ? 'moveDown' : 'moveUp', draggedId);
        }
    });

    list.addEventListener('touchstart', (e) => {
        const row = e.target.closest('[data-todo-id]');
        if (!row) return;
        longPressTimer = setTimeout(() => {
            row.style.opacity = '0.5';
            draggedEl = row;
        }, 500);
    }, { passive: true });

    list.addEventListener('touchend', () => {
        clearTimeout(longPressTimer);
        if (draggedEl) draggedEl.style.opacity = '';
        draggedEl = null;
    }, { passive: true });

    list.addEventListener('touchmove', () => {
        clearTimeout(longPressTimer);
    }, { passive: true });
});
</script>
@endpush
