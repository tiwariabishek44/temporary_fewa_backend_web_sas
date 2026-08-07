<div class="flex h-[400px] flex-col rounded-lg border border-border bg-white">
    <div class="flex h-[45px] shrink-0 items-center justify-between px-4">
        <div class="flex items-center gap-2">
            <x-icon name="nav-admin-notes" class="text-base text-text-muted" />
            <span class="text-sm font-semibold text-text-muted">{{ __('notes.heading') }}</span>
        </div>
        <div class="flex items-center gap-3">
            <button type="button"
                wire:click="openModal"
                aria-label="{{ __('notes.add') }}"
                class="flex h-6 w-6 items-center justify-center rounded-full bg-brand-primary text-white transition hover:bg-brand-primary-hover"
                title="{{ __('notes.add') }}">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-3.5 w-3.5" aria-hidden="true">
                    <path d="M10.75 4.75a.75.75 0 0 0-1.5 0v4.5h-4.5a.75.75 0 0 0 0 1.5h4.5v4.5a.75.75 0 0 0 1.5 0v-4.5h4.5a.75.75 0 0 0 0-1.5h-4.5v-4.5Z" />
                </svg>
            </button>
            <a href="{{ route('admin.notes.index') }}" class="text-xs text-brand-primary hover:underline">{{ __('todos.view_all') }}</a>
        </div>
    </div>
    <hr class="border-border/60">

    {{-- Notes List --}}
    <div class="flex-1 overflow-y-auto divide-y divide-border/40">
        @forelse ($notes as $note)
            <div class="px-4 py-2.5 transition hover:bg-surface/50" wire:key="dash-note-{{ $note->id }}">
                <p class="text-sm font-medium text-text truncate">{{ $note->title }}</p>
                @if ($note->body)
                    <p class="mt-0.5 text-xs text-text-muted truncate">{{ Str::limit($note->body, 60) }}</p>
                @endif
            </div>
        @empty
            <div class="flex flex-1 items-center justify-center h-full">
                <p class="text-xs text-text-muted">{{ __('notes.empty') }}</p>
            </div>
        @endforelse
    </div>

    {{-- Add Note Modal --}}
    @if ($showModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 backdrop-blur-sm" role="dialog" aria-modal="true" aria-labelledby="dashboard-add-note-modal-title" wire:click.self="closeModal">
            <div class="w-full max-w-lg mx-4 bg-white rounded-lg shadow-xl">
                {{-- Modal Header --}}
                <div class="flex items-center justify-between border-b border-border px-5 py-4">
                    <h3 id="dashboard-add-note-modal-title" class="text-base font-semibold text-text">{{ __('notes.add') }}</h3>
                    <button type="button" wire:click="closeModal" aria-label="{{ __('Close') }}" class="p-1 text-text-muted hover:text-text transition">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-5 w-5" aria-hidden="true">
                            <path d="M6.28 5.22a.75.75 0 0 0-1.06 1.06L8.94 10l-3.72 3.72a.75.75 0 1 0 1.06 1.06L10 11.06l3.72 3.72a.75.75 0 1 0 1.06-1.06L11.06 10l3.72-3.72a.75.75 0 0 0-1.06-1.06L10 8.94 6.28 5.22Z" />
                        </svg>
                    </button>
                </div>

                {{-- Modal Body --}}
                <form wire:submit.prevent="addNote" class="p-5 space-y-4">
                    <div>
                        <label class="block text-sm font-medium text-text mb-1">{{ __('notes.placeholder_title') }}</label>
                        <input type="text"
                            wire:model="newTitle"
                            class="w-full border border-border bg-white px-3 py-2.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                            maxlength="255"
                            autofocus>
                        @error('newTitle')
                            <p class="mt-1 text-xs text-status-danger">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-text mb-1">{{ __('notes.placeholder_body') }}</label>
                        <textarea
                            wire:model="newBody"
                            rows="5"
                            class="w-full border border-border bg-white px-3 py-2.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40 resize-y"
                            maxlength="5000"></textarea>
                        @error('newBody')
                            <p class="mt-1 text-xs text-status-danger">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- Modal Footer --}}
                    <div class="flex justify-end gap-3 pt-2">
                        <button type="button"
                            wire:click="closeModal"
                            class="px-4 py-2 text-sm font-medium text-text-muted border border-border bg-white hover:bg-surface transition">
                            {{ __('notes.cancel') }}
                        </button>
                        <button type="submit"
                            class="px-4 py-2 text-sm font-medium text-white bg-brand-primary hover:bg-brand-primary-hover transition"
                            wire:loading.attr="disabled">
                            {{ __('notes.add') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
