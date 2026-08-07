<div class="space-y-6">
    {{-- MOBILE (md:hidden): house style detail header --}}
    <x-admin.mobile.header :title="$chat->name ?? __('chat.types.' . $chat->type) . ' #' . $chat->id"
                           :eyebrow="__('chat.page.dashboard_heading')"
                           :eyebrow-href="route('admin.chats.index')">
        <p class="-mt-2 text-sm text-text-muted">
            {{ __('chat.types.' . $chat->type) }}
            &middot;
            {{ $chat->activeParticipants->count() }} {{ __('chat.labels.participants') }}
        </p>
    </x-admin.mobile.header>

    <div class="border border-border bg-white p-4 shadow-sm md:p-6">
        {{-- Header --}}
        <div class="hidden md:flex flex-col gap-4 md:flex-row md:items-start md:justify-between">
            <div>
                <h1 class="font-display text-xl font-semibold text-text">
                    {{ $chat->name ?? __('chat.types.' . $chat->type) . ' #' . $chat->id }}
                </h1>
                <p class="mt-1 text-sm text-text-muted">
                    {{ __('chat.types.' . $chat->type) }}
                    &middot;
                    {{ $chat->activeParticipants->count() }} {{ __('chat.labels.participants') }}
                </p>
            </div>
            <a href="{{ route('admin.chats.index') }}"
                class="text-sm text-brand-primary hover:underline">
                &larr; {{ __('chat.page.dashboard_heading') }}
            </a>
        </div>

        {{-- Participants --}}
        <div class="mt-4 flex flex-wrap gap-2">
            @foreach ($chat->activeParticipants as $participant)
                <span class="inline-flex items-center rounded-full bg-surface px-3 py-1 text-xs font-medium text-text">
                    {{ $participant->participant_type === 'user' ? $participant->user?->name : $participant->adminUser?->name }}
                    <span class="ml-1 text-text-muted">({{ __('chat.roles.' . $participant->role) }})</span>
                </span>
            @endforeach
        </div>

        {{-- Messages --}}
        @php
            $canManageChats = \App\Support\Permissions\PermissionHelper::adminCan(auth('admin')->user(), 'chats.manage');
        @endphp
        <div class="mt-6 space-y-4 max-h-[500px] overflow-y-auto" id="chat-messages">
            @forelse ($chat->messages as $message)
                <div class="border border-border px-4 py-3 {{ $message->isRemoved() ? 'bg-surface-alt border-dashed' : ($message->sender_type === 'admin' ? 'bg-brand-primary/5 border-brand-primary/30' : 'bg-surface') }}">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-sm font-semibold text-text">
                            {{ $message->sender_type === 'admin'
                                ? ($message->senderAdmin?->name ?? __('chat.labels.admin'))
                                : ($message->senderUser?->name ?? __('chat.labels.member')) }}
                        </span>
                        <div class="flex items-center gap-3">
                            <span class="text-xs text-text-muted">{{ optional($message->created_at)->format('Y-m-d H:i') }}</span>
                            {{-- AC-UGC-6: per-message admin removal. --}}
                            @if ($canManageChats && ! $message->isRemoved())
                                <button type="button" wire:click="removeMessage({{ $message->id }})"
                                    wire:confirm="{{ __('chat.actions.remove_message') }}?"
                                    class="text-xs text-status-danger hover:underline">
                                    {{ __('chat.actions.remove_message') }}
                                </button>
                            @endif
                        </div>
                    </div>
                    @if ($message->isRemoved())
                        <p class="mt-2 text-sm italic text-text-muted">{{ __('chat.removed_placeholder') }}</p>
                    @else
                        <p class="mt-2 text-sm text-text whitespace-pre-line">{{ $message->body }}</p>
                    @endif
                </div>
            @empty
                <p class="py-8 text-center text-sm text-text-muted">{{ __('chat.labels.no_messages') }}</p>
            @endforelse
        </div>

        {{-- Reply form --}}
        <form wire:submit.prevent="sendReply" class="mt-6 space-y-3">
            <label for="reply" class="text-xs font-semibold uppercase tracking-wide text-text-muted">
                {{ __('chat.fields.reply') }}
            </label>
            <textarea id="reply" rows="3" wire:model.defer="reply"
                placeholder="{{ __('chat.fields.type_message') }}"
                class="w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:ring-brand-primary/40"></textarea>
            @error('reply')
                <p class="text-xs text-status-danger">{{ $message }}</p>
            @enderror
            <button type="submit"
                class="inline-flex items-center gap-2 bg-brand-primary px-6 py-2.5 text-sm font-medium text-white transition hover:bg-brand-primary-hover focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                wire:loading.attr="disabled">
                <span wire:loading.remove wire:target="sendReply">{{ __('chat.actions.send') }}</span>
                <span wire:loading wire:target="sendReply">{{ __('chat.actions.send_loading') }}</span>
            </button>
        </form>
    </div>
</div>
