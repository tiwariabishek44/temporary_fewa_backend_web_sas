<div class="flex h-[400px] flex-col rounded-lg border border-border bg-white">
    <div class="flex h-[45px] shrink-0 items-center justify-between px-4">
        <div class="flex items-center gap-2">
            <x-icon name="nav-admin-todos" class="text-base text-text-muted" />
            <span class="text-sm font-semibold text-text-muted">{{ __('todos.heading') }}</span>
        </div>
        <a href="{{ route('admin.todos.index') }}" class="text-xs text-brand-primary hover:underline">{{ __('todos.view_all') }}</a>
    </div>
    <hr class="border-border/60">

    {{-- Quick Add --}}
    <form wire:submit.prevent="addTodo" class="flex items-center gap-2 border-b border-border/40 px-4 py-2.5">
        <input type="text"
            wire:model="newTitle"
            placeholder="{{ __('todos.placeholder') }}"
            class="flex-1 border-0 bg-transparent px-0 py-1 text-sm text-text placeholder:text-text-muted/60 focus:outline-none focus:ring-0"
            maxlength="500">
        <button type="submit"
            aria-label="{{ __('todos.add') }}"
            class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-brand-primary text-white transition hover:bg-brand-primary-hover"
            wire:loading.attr="disabled"
            title="{{ __('todos.add') }}">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-3.5 w-3.5" aria-hidden="true">
                <path d="M10.75 4.75a.75.75 0 0 0-1.5 0v4.5h-4.5a.75.75 0 0 0 0 1.5h4.5v4.5a.75.75 0 0 0 1.5 0v-4.5h4.5a.75.75 0 0 0 0-1.5h-4.5v-4.5Z" />
            </svg>
        </button>
    </form>
    @error('newTitle')
        <p class="px-4 pt-1 text-xs text-status-danger">{{ $message }}</p>
    @enderror

    {{-- Todo List --}}
    <div class="flex-1 overflow-y-auto divide-y divide-border/40">
        @forelse ($todos as $todo)
            <div class="flex items-center gap-3 px-4 py-2.5 transition hover:bg-surface/50" wire:key="dash-todo-{{ $todo->id }}">
                <button type="button"
                    wire:click="toggleStatus({{ $todo->id }})"
                    aria-label="{{ __('Toggle todo') }} {{ $todo->title }}"
                    class="flex h-4.5 w-4.5 shrink-0 items-center justify-center rounded border border-border transition hover:border-brand-primary">
                </button>
                <p class="flex-1 text-sm text-text truncate">{{ $todo->title }}</p>
            </div>
        @empty
            <div class="flex flex-1 items-center justify-center h-full">
                <p class="text-xs text-text-muted">{{ __('todos.empty.todo') }}</p>
            </div>
        @endforelse
    </div>
</div>
