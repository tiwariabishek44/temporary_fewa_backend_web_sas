<div class="space-y-4">
    {{-- Header --}}
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div class="flex-1 max-w-md">
            <input type="search"
                wire:model.live.debounce.400ms="search"
                placeholder="{{ __('mailbox.contacts.search_placeholder') }}"
                class="w-full border border-border bg-surface px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
        </div>
        <button type="button" wire:click="openAdd"
            class="inline-flex items-center gap-2 bg-brand-primary px-4 py-2 text-sm font-semibold text-white transition hover:bg-brand-primary-hover">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4">
                <path d="M10.75 4.75a.75.75 0 00-1.5 0v4.5h-4.5a.75.75 0 000 1.5h4.5v4.5a.75.75 0 001.5 0v-4.5h4.5a.75.75 0 000-1.5h-4.5v-4.5z" />
            </svg>
            {{ __('mailbox.contacts.add') }}
        </button>
    </div>

    {{-- Add/Edit form --}}
    @if ($showAddForm)
        <div class="border border-border bg-white p-4 shadow-sm space-y-3">
            <h3 class="text-sm font-semibold text-text">
                {{ $editingContactId ? __('mailbox.contacts.edit_title') : __('mailbox.contacts.add_title') }}
            </h3>
            <div class="grid gap-4 sm:grid-cols-2">
                <div class="space-y-1">
                    <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('mailbox.contacts.name') }}</label>
                    <input type="text" wire:model="contactName"
                        class="w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                </div>
                <div class="space-y-1">
                    <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">
                        {{ __('mailbox.contacts.email') }} <span class="text-status-danger">*</span>
                    </label>
                    <input type="email" wire:model="contactEmail"
                        class="w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    @error('contactEmail') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
            </div>
            <div class="flex gap-2">
                <button type="button" wire:click="save"
                    class="bg-brand-primary px-4 py-2 text-sm font-medium text-white transition hover:bg-brand-primary-hover">
                    {{ $editingContactId ? __('mailbox.contacts.update') : __('mailbox.contacts.create') }}
                </button>
                <button type="button" wire:click="$set('showAddForm', false)"
                    class="border border-border px-4 py-2 text-sm text-text-muted transition hover:bg-surface">
                    {{ __('common.cancel') }}
                </button>
            </div>
        </div>
    @endif

    {{-- Contacts table --}}
    <div class="border border-border bg-white shadow-sm">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-border text-sm">
                <thead class="bg-surface text-left text-xs font-semibold uppercase tracking-wide text-text-muted">
                    <tr>
                        <th class="px-4 py-3">{{ __('mailbox.contacts.name') }}</th>
                        <th class="px-4 py-3">{{ __('mailbox.contacts.email') }}</th>
                        <th class="px-4 py-3">{{ __('mailbox.contacts.source') }}</th>
                        <th class="px-4 py-3">{{ __('mailbox.contacts.added') }}</th>
                        <th class="px-4 py-3 text-right">{{ __('mailbox.contacts.actions') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border bg-white">
                    @forelse ($contacts as $contact)
                        <tr class="hover:bg-surface/30 transition">
                            <td class="px-4 py-3 font-medium text-text">{{ $contact->name ?: '-' }}</td>
                            <td class="px-4 py-3 text-text">{{ $contact->email }}</td>
                            <td class="px-4 py-3">
                                @if ($contact->source === 'auto')
                                    <span class="inline-flex items-center rounded-full bg-brand-primary/10 px-2 py-0.5 text-xs font-medium text-brand-primary">{{ __('mailbox.contacts.source_auto') }}</span>
                                @else
                                    <span class="inline-flex items-center rounded-full bg-surface-alt px-2 py-0.5 text-xs font-medium text-text-muted">{{ __('mailbox.contacts.source_manual') }}</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-text-muted">{{ $contact->created_at?->diffForHumans() }}</td>
                            <td class="px-4 py-3 text-right">
                                <button type="button" wire:click="edit({{ $contact->id }})" class="text-brand-primary text-xs hover:underline">{{ __('common.edit') }}</button>
                                <button type="button" wire:click="delete({{ $contact->id }})"
                                    wire:confirm="{{ __('mailbox.contacts.confirm_delete') }}"
                                    class="text-status-danger text-xs hover:underline ml-2">{{ __('common.delete') }}</button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-4 py-8 text-center text-text-muted">
                                {{ __('mailbox.contacts.empty') }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="mt-4">
        {{ $contacts->links() }}
    </div>
</div>
