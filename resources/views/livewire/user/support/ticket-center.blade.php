<section class="grid gap-6 lg:grid-cols-[280px_1fr]">
    <aside class="space-y-4" wire:poll.60s="$refresh">
        <div class="rounded-2xl border border-border bg-white p-4 shadow-sm">
            <h2 class="text-sm font-semibold text-text">{{ __('support.list_heading') }}</h2>
            <ul class="mt-3 space-y-2 text-sm">
                @forelse ($tickets as $ticket)
                    <li>
                        <button type="button" wire:click="selectTicket({{ $ticket['id'] }})" class="w-full rounded-xl border px-3 py-2 text-left {{ $selectedTicketId === $ticket['id'] ? 'border-brand-primary bg-brand-primary/10 text-brand-primary' : 'border-border hover:border-brand-primary/60' }}">
                            <div class="flex flex-col gap-1">
                                <span class="font-semibold">{{ $ticket['subject'] }}</span>
                                <span class="text-xs text-text-muted">{{ $ticket['reference'] }} • {{ $ticket['updated_human'] }}</span>
                                <div class="flex flex-wrap items-center gap-2 text-[11px] font-semibold uppercase tracking-wide">
                                    <span class="inline-flex items-center rounded-full px-2 py-0.5 {{ $ticket['status_class'] }}">
                                        {{ $ticket['status_label'] }}
                                    </span>
                                </div>
                            </div>
                        </button>
                    </li>
                @empty
                    <li class="text-xs text-text-muted">{{ __('support.empty_list') }}</li>
                @endforelse
            </ul>
            <x-pagination.summary :paginator="$tickets" class="mt-4" />
        </div>

        <div class="rounded-2xl border border-border bg-white p-4 shadow-sm">
            <h2 class="text-sm font-semibold text-text">{{ __('support.new_ticket_heading') }}</h2>
            <form wire:submit.prevent="createTicket" class="mt-3 space-y-3 text-sm">
                <div>
                    <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('support.fields.subject') }}</label>
                    <input type="text" wire:model.defer="newSubject" class="mt-1 w-full rounded-xl border border-border px-3 py-2 focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/30">
                    @error('newSubject')
                        <p class="text-xs text-danger">{{ $message }}</p>
                    @enderror
                </div>
                <div>
                    <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('support.fields.category') }}</label>
                    <select wire:model.defer="newCategory" class="mt-1 w-full rounded-xl border border-border px-3 py-2 focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/30">
                        <option value="general">{{ __('support.categories.general') }}</option>
                        <option value="billing">{{ __('support.categories.billing') }}</option>
                        <option value="technical">{{ __('support.categories.technical') }}</option>
                    </select>
                </div>
                <div>
                    <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('support.fields.message') }}</label>
                    <textarea rows="3" wire:model.defer="newMessage" class="mt-1 w-full rounded-xl border border-border px-3 py-2 focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/30"></textarea>
                    @error('newMessage')
                        <p class="text-xs text-danger">{{ $message }}</p>
                    @enderror
                </div>
                <button type="submit" class="btn-primary w-full" wire:loading.attr="disabled">
                    <span wire:loading.remove>{{ __('support.actions.submit_ticket') }}</span>
                    <span wire:loading>{{ __('support.actions.submit_ticket_loading') }}</span>
                </button>
            </form>
        </div>
    </aside>

    <div class="rounded-2xl border border-border bg-white p-6 shadow-sm">
        <h2 class="text-lg font-semibold text-text">{{ __('support.conversation_heading') }}</h2>

        @if ($selectedTicketId && ! empty($messages))
            <div class="mt-4 space-y-4 text-sm">
                @foreach ($messages as $message)
                    <div class="rounded-xl border border-border px-4 py-3 {{ $message['sender_type'] === 'user' ? 'bg-brand-primary/5 border-brand-primary/30' : 'bg-surface' }}">
                        <div class="flex items-center justify-between">
                            <span class="font-semibold text-text">{{ $message['sender_label'] }}</span>
                            <span class="text-xs text-text-muted" title="{{ $message['sent_at'] }}">{{ $message['sent_human'] }}</span>
                        </div>
                        <p class="mt-2 text-text">{{ $message['body'] }}</p>
                    </div>
                @endforeach
            </div>

            <form wire:submit.prevent="sendReply" class="mt-6 space-y-3 text-sm">
                <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('support.fields.reply') }}</label>
                <textarea rows="3" wire:model.defer="replyMessage" class="w-full rounded-xl border border-border px-3 py-2 focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/30"></textarea>
                @error('replyMessage')
                    <p class="text-xs text-danger">{{ $message }}</p>
                @enderror
                <button type="submit" class="btn-primary" wire:loading.attr="disabled">
                    <span wire:loading.remove>{{ __('support.actions.send_message') }}</span>
                    <span wire:loading>{{ __('support.actions.send_message_loading') }}</span>
                </button>
            </form>
        @elseif ($selectedTicketId)
            <p class="mt-4 text-sm text-text-muted">{{ __('support.messages.no_messages') }}</p>
            <form wire:submit.prevent="sendReply" class="mt-6 space-y-3 text-sm">
                <textarea rows="3" wire:model.defer="replyMessage" class="w-full rounded-xl border border-border px-3 py-2 focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/30"></textarea>
                <button type="submit" class="btn-primary" wire:loading.attr="disabled">
                    <span wire:loading.remove>{{ __('support.actions.send_message') }}</span>
                    <span wire:loading>{{ __('support.actions.send_message_loading') }}</span>
                </button>
            </form>
        @else
            <p class="mt-4 text-sm text-text-muted">{{ __('support.select_prompt') }}</p>
        @endif
    </div>
</section>
