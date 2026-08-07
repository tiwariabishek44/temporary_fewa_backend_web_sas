<div class="relative" x-data="{ }" @click.outside="$wire.closePanel()" @keydown.escape.window="$wire.closePanel()">
    {{-- Toggle Button --}}
    <button type="button" wire:click="togglePanel" class="text-white focus:outline-none relative" title="{{ __('todos.heading') }}">
        <i aria-hidden="true" class="ph ph-check-square text-[18px] h-[18px]"></i>
        @if ($pendingCount > 0)
            <span class="absolute -top-1.5 -right-1.5 flex h-4 min-w-4 items-center justify-center rounded-full bg-status-danger px-1 text-[10px] font-bold text-white">{{ $pendingCount > 99 ? '99+' : $pendingCount }}</span>
        @endif
    </button>

    {{-- Dropdown Panel --}}
    @if ($panelOpen)
        <div id="mini-todo-panel" class="absolute left-0 top-full z-[9999] mt-2 border border-border bg-white rounded-xl shadow-2xl overflow-hidden" style="width: 416px;">
            {{-- Header --}}
            <div class="flex items-center justify-between px-4 py-2.5 border-b border-border bg-surface">
                <div class="flex items-center gap-2 text-text-muted">
                    <i class="ph ph-check-square text-[14px]"></i>
                    <span class="text-xs font-semibold tracking-wide uppercase">{{ __('todos.heading') }}</span>
                </div>
                <a href="{{ route('admin.todos.index') }}" class="text-[10px] text-brand-primary hover:underline uppercase tracking-wider font-medium">
                    {{ __('todos.view_all') }}
                </a>
            </div>

            {{-- Quick Add --}}
            <form wire:submit.prevent="quickAdd" class="flex border-b border-border">
                <input type="text"
                    wire:model="quickTitle"
                    id="mini-todo-input"
                    placeholder="{{ __('todos.placeholder') }}"
                    class="flex-1 bg-white px-4 py-2.5 text-xs text-text placeholder-text-muted focus:outline-none"
                    maxlength="500"
                    autofocus>
                <button type="submit" aria-label="{{ __('todos.add') }}" class="px-3 text-text-muted hover:text-brand-primary transition">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4" aria-hidden="true">
                        <path d="M10.75 4.75a.75.75 0 0 0-1.5 0v4.5h-4.5a.75.75 0 0 0 0 1.5h4.5v4.5a.75.75 0 0 0 1.5 0v-4.5h4.5a.75.75 0 0 0 0-1.5h-4.5v-4.5Z" />
                    </svg>
                </button>
            </form>

            {{-- Todo List --}}
            <div style="max-height: 384px; overflow-y: auto; scrollbar-width: none; -ms-overflow-style: none;" class="[&::-webkit-scrollbar]:hidden" id="mini-todo-list">
                @forelse ($todos as $index => $todo)
                    <div class="mini-todo-row flex items-center gap-2.5 px-4 py-2.5 border-b border-border/50 hover:bg-surface/50 transition cursor-pointer"
                        wire:key="mini-{{ $todo->id }}"
                        data-todo-id="{{ $todo->id }}"
                        tabindex="0">
                        <span class="w-5 flex-shrink-0 text-[10px] text-text-muted text-right">{{ $index + 1 }}.</span>
                        <button type="button" wire:click="quickToggle({{ $todo->id }})"
                            aria-label="{{ __('Toggle todo') }} {{ $todo->title }}"
                            class="flex h-4 w-4 flex-shrink-0 items-center justify-center rounded border border-border hover:border-brand-primary transition">
                        </button>
                        <span class="flex-1 text-xs text-text truncate">{{ $todo->title }}</span>
                        <button type="button" wire:click="quickDelete({{ $todo->id }})"
                            aria-label="{{ __('common.delete') }}"
                            class="p-0.5 text-text-muted/50 hover:text-status-danger transition flex-shrink-0">
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="currentColor" class="h-3 w-3" aria-hidden="true">
                                <path fill-rule="evenodd" d="M5.28 4.22a.75.75 0 0 0-1.06 1.06L6.94 8l-2.72 2.72a.75.75 0 1 0 1.06 1.06L8 9.06l2.72 2.72a.75.75 0 1 0 1.06-1.06L9.06 8l2.72-2.72a.75.75 0 0 0-1.06-1.06L8 6.94 5.28 4.22Z" clip-rule="evenodd" />
                            </svg>
                        </button>
                    </div>
                @empty
                    <div class="px-4 py-8 text-center text-xs text-text-muted">{{ __('todos.empty.todo') }}</div>
                @endforelse
            </div>

            @if ($pendingCount > 10)
                <div class="border-t border-border px-4 py-2 text-center bg-surface/50">
                    <a href="{{ route('admin.todos.index') }}" class="text-[11px] text-brand-primary hover:underline font-medium">
                        +{{ $pendingCount - 10 }} {{ __('todos.more_items') }}
                    </a>
                </div>
            @endif
        </div>
    @endif
</div>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    // Arrow/Enter/Delete keyboard navigation for mini todo rows
    document.addEventListener('keydown', (e) => {
        const panel = document.getElementById('mini-todo-panel');
        if (!panel) return;

        const input = document.getElementById('mini-todo-input');
        const list = document.getElementById('mini-todo-list');
        if (!list) return;

        const rows = [...list.querySelectorAll('.mini-todo-row')];
        if (!rows.length) return;

        // If focus is in the input, only ArrowDown moves to first row
        if (document.activeElement === input) {
            if (e.key === 'ArrowDown') {
                e.preventDefault();
                rows[0].focus();
            }
            return;
        }

        const focused = document.activeElement;
        const currentIdx = rows.indexOf(focused?.closest('.mini-todo-row'));
        if (currentIdx < 0) return;

        if (e.key === 'ArrowDown') {
            e.preventDefault();
            rows[currentIdx < rows.length - 1 ? currentIdx + 1 : 0].focus();
        } else if (e.key === 'ArrowUp') {
            e.preventDefault();
            if (currentIdx === 0) {
                if (input) input.focus();
            } else {
                rows[currentIdx - 1].focus();
            }
        } else if (e.key === 'Enter') {
            e.preventDefault();
            const btn = rows[currentIdx].querySelector('button[wire\\:click^="quickToggle"]');
            if (btn) btn.click();
        } else if (e.key === 'Delete') {
            e.preventDefault();
            const btn = rows[currentIdx].querySelector('button[wire\\:click^="quickDelete"]');
            if (btn) btn.click();
            const next = currentIdx < rows.length - 1 ? rows[currentIdx + 1] : (rows[currentIdx - 1] || null);
            if (next) setTimeout(() => next.focus(), 100);
        }
    });
});
</script>
@endpush
