<div class="space-y-6">
    {{-- MOBILE (md:hidden): house style header --}}
    <x-admin.mobile.header :title="__('notes.heading')" :eyebrow="__('nav.bottom.home')" :eyebrow-href="route('admin.dashboard')" />

    <header class="hidden md:flex items-center justify-between">
        <h2 class="font-display text-2xl font-semibold text-text">{{ __('notes.heading') }}</h2>
        @if ($totalCount > 0)
            <span class="text-sm text-text-muted">
                {{ $totalCount }} {{ trans_choice('notes.count', $totalCount) }}
            </span>
        @endif
    </header>

    {{-- Add Note --}}
    <form wire:submit.prevent="addNote" class="space-y-3 border border-border bg-white p-4">
        <input type="text"
            wire:model="newTitle"
            placeholder="{{ __('notes.placeholder_title') }}"
            class="w-full border border-border bg-white px-4 py-2.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
            maxlength="255">
        @error('newTitle')
            <p class="text-xs text-status-danger">{{ $message }}</p>
        @enderror

        <textarea
            wire:model="newBody"
            placeholder="{{ __('notes.placeholder_body') }}"
            rows="3"
            class="w-full border border-border bg-white px-4 py-2.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40 resize-y"
            maxlength="5000"></textarea>
        @error('newBody')
            <p class="text-xs text-status-danger">{{ $message }}</p>
        @enderror

        <div class="flex justify-end">
            <button type="submit"
                class="inline-flex items-center gap-2 bg-brand-primary px-5 py-2.5 text-sm font-medium text-white transition hover:bg-brand-primary-hover focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                wire:loading.attr="disabled">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4">
                    <path d="M10.75 4.75a.75.75 0 0 0-1.5 0v4.5h-4.5a.75.75 0 0 0 0 1.5h4.5v4.5a.75.75 0 0 0 1.5 0v-4.5h4.5a.75.75 0 0 0 0-1.5h-4.5v-4.5Z" />
                </svg>
                {{ __('notes.add') }}
            </button>
        </div>
    </form>

    {{-- Notes List --}}
    <div class="space-y-1" id="notes-list">
        @forelse ($notes as $index => $note)
            <div class="border border-border bg-white transition hover:border-brand-primary/40 hover:bg-surface/50"
                wire:key="note-{{ $note->id }}"
                data-note-id="{{ $note->id }}">

                {{-- Note Header Row --}}
                <div class="flex items-center gap-3 px-4 py-3 cursor-pointer" wire:click="viewNote({{ $note->id }})">
                    {{-- S.N. --}}
                    <span class="w-6 flex-shrink-0 text-xs text-text-muted text-right">{{ $index + 1 }}.</span>

                    {{-- Note icon --}}
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4 flex-shrink-0 text-text-muted">
                        <path fill-rule="evenodd" d="M4.5 2A1.5 1.5 0 0 0 3 3.5v13A1.5 1.5 0 0 0 4.5 18h11a1.5 1.5 0 0 0 1.5-1.5V7.621a1.5 1.5 0 0 0-.44-1.06l-4.12-4.122A1.5 1.5 0 0 0 11.378 2H4.5Zm2.25 8.5a.75.75 0 0 0 0 1.5h6.5a.75.75 0 0 0 0-1.5h-6.5Zm0 3a.75.75 0 0 0 0 1.5h6.5a.75.75 0 0 0 0-1.5h-6.5Z" clip-rule="evenodd" />
                    </svg>

                    {{-- Title --}}
                    <span class="flex-1 text-sm font-medium text-text truncate">{{ $note->title }}</span>

                    {{-- Expand/Collapse indicator --}}
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor"
                        class="h-4 w-4 text-text-muted transition-transform {{ $viewingId === $note->id ? 'rotate-180' : '' }}">
                        <path fill-rule="evenodd" d="M5.22 8.22a.75.75 0 0 1 1.06 0L10 11.94l3.72-3.72a.75.75 0 1 1 1.06 1.06l-4.25 4.25a.75.75 0 0 1-1.06 0L5.22 9.28a.75.75 0 0 1 0-1.06Z" clip-rule="evenodd" />
                    </svg>

                    {{-- Actions --}}
                    <div class="flex items-center gap-1" onclick="event.stopPropagation()">
                        <button type="button" wire:click="moveUp({{ $note->id }})"
                            class="p-1 text-text-muted hover:text-text" title="{{ __('notes.move_up') }}">
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4">
                                <path fill-rule="evenodd" d="M10 17a.75.75 0 0 1-.75-.75V5.612L5.29 9.77a.75.75 0 0 1-1.08-1.04l5.25-5.5a.75.75 0 0 1 1.08 0l5.25 5.5a.75.75 0 1 1-1.08 1.04l-3.96-4.158V16.25A.75.75 0 0 1 10 17Z" clip-rule="evenodd" />
                            </svg>
                        </button>
                        <button type="button" wire:click="moveDown({{ $note->id }})"
                            class="p-1 text-text-muted hover:text-text" title="{{ __('notes.move_down') }}">
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4">
                                <path fill-rule="evenodd" d="M10 3a.75.75 0 0 1 .75.75v10.638l3.96-4.158a.75.75 0 1 1 1.08 1.04l-5.25 5.5a.75.75 0 0 1-1.08 0l-5.25-5.5a.75.75 0 1 1 1.08-1.04l3.96 4.158V3.75A.75.75 0 0 1 10 3Z" clip-rule="evenodd" />
                            </svg>
                        </button>
                        <button type="button"
                            onclick="document.getElementById('delete-note-modal-{{ $note->id }}').classList.remove('hidden')"
                            class="p-1 text-text-muted hover:text-status-danger" title="{{ __('notes.delete') }}">
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4">
                                <path fill-rule="evenodd" d="M6.28 5.22a.75.75 0 0 0-1.06 1.06L8.94 10l-3.72 3.72a.75.75 0 1 0 1.06 1.06L10 11.06l3.72 3.72a.75.75 0 1 0 1.06-1.06L11.06 10l3.72-3.72a.75.75 0 0 0-1.06-1.06L10 8.94 6.28 5.22Z" clip-rule="evenodd" />
                            </svg>
                        </button>
                    </div>
                </div>

                {{-- Expanded Note Body --}}
                @if ($viewingId === $note->id)
                    <div class="border-t border-border px-4 py-4" onclick="event.stopPropagation()">
                        @if ($editingId === $note->id)
                            {{-- Edit Form --}}
                            <form wire:submit.prevent="saveEdit" class="space-y-3">
                                <input type="text"
                                    wire:model="editingTitle"
                                    class="w-full border border-brand-primary bg-white px-3 py-2 text-sm font-medium focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                                    maxlength="255"
                                    autofocus>
                                @error('editingTitle')
                                    <p class="text-xs text-status-danger">{{ $message }}</p>
                                @enderror

                                <textarea
                                    wire:model="editingBody"
                                    rows="5"
                                    class="w-full border border-brand-primary bg-white px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-brand-primary/40 resize-y"
                                    maxlength="5000"
                                    placeholder="{{ __('notes.placeholder_body') }}"></textarea>
                                @error('editingBody')
                                    <p class="text-xs text-status-danger">{{ $message }}</p>
                                @enderror

                                <div class="flex gap-2">
                                    <button type="submit" class="px-4 py-1.5 text-xs font-medium text-white bg-brand-primary hover:bg-brand-primary-hover transition">{{ __('notes.save') }}</button>
                                    <button type="button" wire:click="cancelEdit" class="px-4 py-1.5 text-xs font-medium text-text-muted border border-border hover:bg-surface transition">{{ __('notes.cancel') }}</button>
                                </div>
                            </form>
                        @else
                            {{-- View Body --}}
                            <div class="text-sm text-text whitespace-pre-line">{{ $note->body ?: __('notes.no_content') }}</div>
                            <div class="mt-3">
                                <button type="button" wire:click="startEditing({{ $note->id }})"
                                    class="px-4 py-1.5 text-xs font-medium text-brand-primary border border-brand-primary/30 hover:bg-brand-primary/5 transition">
                                    {{ __('notes.edit') }}
                                </button>
                            </div>
                        @endif
                    </div>
                @endif

                {{-- Delete Confirmation Modal --}}
                <div id="delete-note-modal-{{ $note->id }}" class="hidden fixed inset-0 z-50 flex items-center justify-center bg-black/50 backdrop-blur-sm" role="dialog" aria-modal="true" aria-labelledby="delete-note-modal-title-{{ $note->id }}">
                    <div class="w-full max-w-sm mx-4 bg-white rounded-lg shadow-xl p-6 space-y-4">
                        <h3 id="delete-note-modal-title-{{ $note->id }}" class="text-base font-semibold text-text">{{ __('notes.delete_title') }}</h3>
                        <p class="text-sm text-text-muted">{{ __('notes.confirm_delete') }}</p>
                        <div class="flex justify-end gap-3">
                            <button type="button"
                                onclick="document.getElementById('delete-note-modal-{{ $note->id }}').classList.add('hidden')"
                                class="px-4 py-2 text-sm font-medium text-text-muted border border-border bg-white hover:bg-surface transition">
                                {{ __('notes.cancel') }}
                            </button>
                            <button type="button"
                                wire:click="deleteNote({{ $note->id }})"
                                onclick="document.getElementById('delete-note-modal-{{ $note->id }}').classList.add('hidden')"
                                class="px-4 py-2 text-sm font-medium text-white bg-status-danger hover:bg-status-danger/90 transition">
                                {{ __('notes.delete') }}
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        @empty
            <div class="py-12 text-center text-sm text-text-muted">
                {{ __('notes.empty') }}
            </div>
        @endforelse
    </div>

    {{-- Load More --}}
    @if ($hasMore)
        <div class="flex justify-center">
            <button type="button"
                wire:click="loadMore"
                class="px-6 py-2 text-sm font-medium text-brand-primary border border-brand-primary/30 bg-white hover:bg-brand-primary/5 transition">
                {{ __('notes.load_more') }}
            </button>
        </div>
    @endif
</div>
