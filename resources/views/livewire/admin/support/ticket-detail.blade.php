<div class="space-y-6">
    {{-- MOBILE (md:hidden): house style detail header --}}
    <x-admin.mobile.header :title="$ticket->subject"
                           :eyebrow="__('support.title')"
                           :eyebrow-href="route('admin.support.tickets.index')">
        <p class="-mt-2 text-sm text-text-muted">{{ $ticket->reference }} • {{ $ticket->user?->name ?? __('Unknown member') }}</p>
        <p class="text-xs text-text-muted">{{ $ticket->user?->email ?? __('No email on file') }}</p>
    </x-admin.mobile.header>

    <div class=" border border-border bg-white p-4 shadow-sm md:p-6">
        <div class="flex flex-col gap-4 md:flex-row md:items-start md:justify-between">
            <div class="hidden md:block">
                <h1 class="font-display text-xl font-semibold text-text">{{ $ticket->subject }}</h1>
                <p class="text-sm text-text-muted">{{ $ticket->reference }} • {{ $ticket->user?->name ?? __('Unknown member') }}</p>
                <p class="text-xs text-text-muted">{{ $ticket->user?->email ?? __('No email on file') }}</p>
            </div>
            <div class="flex flex-wrap items-center gap-3">
                <div class="space-y-1">
                    <label class="text-xs font-semibold uppercase tracking-wide text-text-muted" for="ticket-status">{{ __('Status') }}</label>
                    <x-admin.select id="ticket-status" wire:model="status" class=" border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/30">
                        <option value="open">{{ __('Open') }}</option>
                        <option value="pending_admin">{{ __('Pending admin') }}</option>
                        <option value="waiting_member">{{ __('Waiting member') }}</option>
                        <option value="resolved">{{ __('Resolved') }}</option>
                        <option value="closed">{{ __('Closed') }}</option>
                    </x-admin.select>
                </div>
                <div class="space-y-1">
                    <label class="text-xs font-semibold uppercase tracking-wide text-text-muted" for="ticket-assignee">{{ __('Assigned to') }}</label>
                    <x-admin.select id="ticket-assignee" wire:model="assignedAdminId" class=" border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/30">
                        <option value="">{{ __('Unassigned') }}</option>
                        @foreach ($adminOptions as $adminId => $name)
                            <option value="{{ $adminId }}">{{ $name }}</option>
                        @endforeach
                    </x-admin.select>
                </div>
            </div>
        </div>

        <div class="mt-6 space-y-4">
            @foreach ($ticket->messages as $message)
                <div class=" border border-border px-4 py-3 {{ $message->sender_type === 'admin' ? 'bg-brand-primary/5 border-brand-primary/30' : 'bg-surface' }}">
                    <div class="flex items-center justify-between">
                    <span class="text-sm font-semibold text-text">{{ $message->sender_type === 'admin' ? __('Admin') : __('Member') }}</span>
                        <span class="text-xs text-text-muted">{{ optional($message->created_at)->format('Y-m-d H:i') }}</span>
                    </div>
                    <p class="mt-2 text-sm text-text">{{ $message->body }}</p>
                </div>
            @endforeach
        </div>

        <form wire:submit.prevent="sendReply" class="mt-6 space-y-3">
            <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Reply to member') }}</label>
            <textarea rows="4" wire:model.defer="reply" class="w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/30"></textarea>
            @error('reply')
                <p class="text-xs text-danger">{{ $message }}</p>
            @enderror
            <button type="submit" class="btn-primary" wire:loading.attr="disabled">
                <span wire:loading.remove>{{ __('Send reply') }}</span>
                <span wire:loading>{{ __('Sending…') }}</span>
            </button>
        </form>
    </div>
</div>
