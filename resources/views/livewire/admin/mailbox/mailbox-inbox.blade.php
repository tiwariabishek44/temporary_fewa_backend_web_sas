<div class="space-y-4">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        {{-- Search --}}
        <div class="flex-1 max-w-md">
            <input type="search"
                wire:model.live.debounce.400ms="search"
                placeholder="{{ __('mailbox.inbox.search_placeholder') }}"
                class="w-full border border-border bg-surface px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
        </div>

        @if ($direction === 'received')
            <button type="button" wire:click="refresh"
                class="inline-flex items-center gap-2 border border-border px-3 py-2 text-sm text-text-muted transition hover:bg-surface"
                wire:loading.attr="disabled">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4" wire:loading.class="animate-spin" wire:target="refresh">
                    <path fill-rule="evenodd" d="M15.312 11.424a5.5 5.5 0 01-9.201 2.466l-.312-.311h2.433a.75.75 0 000-1.5H4.598a.75.75 0 00-.75.75v3.634a.75.75 0 001.5 0v-2.033l.312.311a7 7 0 0011.712-3.138.75.75 0 00-1.449-.39zm-10.625-2.85a5.5 5.5 0 019.201-2.465l.312.31H11.767a.75.75 0 000 1.5h3.634a.75.75 0 00.75-.75V3.534a.75.75 0 00-1.5 0v2.033l-.312-.31A7 7 0 002.627 8.394a.75.75 0 001.449.39z" clip-rule="evenodd" />
                </svg>
                {{ __('mailbox.inbox.refresh') }}
            </button>
        @endif
    </div>

    <div class="flex flex-col gap-4 md:flex-row">
        {{-- Folder sidebar (only for received) --}}
        @if ($direction === 'received' && count($folders) > 0)
            <div class="w-full md:w-48 shrink-0 space-y-1">
                @foreach ($folders as $folder)
                    <button type="button"
                        wire:click="selectFolder('{{ $folder['full_name'] }}')"
                        class="w-full text-left px-3 py-2 text-sm rounded transition
                            {{ $currentFolder === $folder['full_name']
                                ? 'bg-brand-primary/10 text-brand-primary font-semibold'
                                : 'text-text-muted hover:bg-surface' }}">
                        {{ $folder['name'] }}
                    </button>
                @endforeach
            </div>
        @endif

        {{-- Message list --}}
        <div class="flex-1">
            <div class="border border-border bg-white shadow-sm">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-border text-sm">
                        <thead class="bg-surface text-left text-xs font-semibold uppercase tracking-wide text-text-muted">
                            <tr>
                                <th class="px-4 py-3">{{ $direction === 'sent' ? __('mailbox.inbox.to') : __('mailbox.inbox.from') }}</th>
                                <th class="px-4 py-3">{{ __('mailbox.inbox.subject') }}</th>
                                <th class="px-4 py-3 text-right">{{ __('mailbox.inbox.date') }}</th>
                                @if ($direction === 'sent')
                                    <th class="px-4 py-3 text-center">{{ __('mailbox.inbox.status') }}</th>
                                @endif
                                <th class="px-4 py-3 w-16"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border bg-white">
                            @forelse ($messages as $msg)
                                <tr class="hover:bg-surface/30 transition cursor-pointer"
                                    wire:click="$dispatch('open-message', { id: {{ $msg->id }} })">
                                    <td class="px-4 py-3 whitespace-nowrap">
                                        @if ($direction === 'sent')
                                            {{ collect($msg->to_json)->pluck('email')->implode(', ') }}
                                        @else
                                            <span class="font-medium text-text">{{ $msg->from_name ?: $msg->from_email }}</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3">
                                        <span class="text-text">{{ \Illuminate\Support\Str::limit($msg->subject, 60) ?: __('mailbox.message.no_subject') }}</span>
                                    </td>
                                    <td class="px-4 py-3 text-right whitespace-nowrap text-text-muted">
                                        {{ ($msg->sent_at ?? $msg->received_at ?? $msg->created_at)?->diffForHumans() }}
                                    </td>
                                    @if ($direction === 'sent')
                                        <td class="px-4 py-3 text-center">
                                            @if ($msg->status === 'sent')
                                                <span class="inline-flex items-center rounded-full bg-status-success/10 px-2 py-0.5 text-xs font-medium text-status-success">{{ __('mailbox.status.sent') }}</span>
                                            @elseif ($msg->status === 'failed')
                                                <span class="inline-flex items-center rounded-full bg-status-danger/10 px-2 py-0.5 text-xs font-medium text-status-danger">{{ __('mailbox.status.failed') }}</span>
                                            @elseif ($msg->status === 'queued' || $msg->status === 'sending')
                                                <span class="inline-flex items-center rounded-full bg-status-warning/10 px-2 py-0.5 text-xs font-medium text-status-warning">{{ __('mailbox.status.sending') }}</span>
                                            @else
                                                <span class="inline-flex items-center rounded-full bg-surface-alt px-2 py-0.5 text-xs font-medium text-text-muted">{{ $msg->status }}</span>
                                            @endif
                                        </td>
                                    @endif
                                    <td class="px-4 py-3 text-right">
                                        <a href="{{ route('admin.mailbox.message', $msg) }}"
                                            class="text-brand-primary hover:underline text-xs"
                                            wire:click.stop>
                                            {{ __('mailbox.inbox.view') }}
                                        </a>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="{{ $direction === 'sent' ? 5 : 4 }}" class="px-4 py-8 text-center text-text-muted">
                                        {{ __('mailbox.inbox.empty') }}
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="mt-4">
                {{ $messages->links() }}
            </div>
        </div>
    </div>
</div>
