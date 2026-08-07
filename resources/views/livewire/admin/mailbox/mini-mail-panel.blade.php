<div class="relative" x-data="{ }" @click.outside="$wire.closePanel()" @keydown.escape.window="$wire.closePanel()">
    {{-- Toggle Button --}}
    <button type="button" wire:click="togglePanel" class="text-white focus:outline-none relative" title="{{ __('mailbox.page_title') }}">
        <i aria-hidden="true" class="ph ph-envelope-simple text-[18px] h-[18px]"></i>
        @if ($unreadCount > 0)
            <span class="absolute -top-1.5 -right-1.5 flex h-4 min-w-4 items-center justify-center rounded-full bg-status-danger px-1 text-[10px] font-bold text-white">{{ $unreadCount > 99 ? '99+' : $unreadCount }}</span>
        @endif
    </button>

    {{-- Dropdown Panel --}}
    @if ($panelOpen)
        <div class="absolute left-0 top-full z-[9999] mt-2 border border-border bg-white rounded-xl shadow-2xl overflow-hidden" style="width: 416px;">
            {{-- Header --}}
            <div class="flex items-center justify-between px-4 py-2.5 border-b border-border bg-surface">
                <div class="flex items-center gap-2 text-text-muted">
                    <i class="ph ph-envelope-simple text-[14px]"></i>
                    <span class="text-xs font-semibold tracking-wide uppercase">{{ __('mailbox.page_title') }}</span>
                </div>
                <a href="{{ route('admin.mailbox.index') }}" class="text-[10px] text-brand-primary hover:underline uppercase tracking-wider font-medium">
                    {{ __('View All') }}
                </a>
            </div>

            {{-- Mail List --}}
            <div style="max-height: 384px; overflow-y: auto; scrollbar-width: none; -ms-overflow-style: none;" class="[&::-webkit-scrollbar]:hidden">
                @forelse ($unreadMails as $mail)
                    <a href="{{ route('admin.mailbox.message', $mail) }}"
                        class="flex flex-col gap-1 px-4 py-2.5 border-b border-border/50 hover:bg-surface/50 transition"
                        wire:key="mini-mail-{{ $mail->id }}">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-xs font-semibold text-text truncate">{{ $mail->from_name ?: $mail->from_email }}</span>
                            <span class="text-[10px] text-text-muted flex-shrink-0">{{ $mail->received_at?->diffForHumans(short: true) }}</span>
                        </div>
                        <span class="text-xs text-text truncate">{{ $mail->subject ?: __('(No Subject)') }}</span>
                        <span class="text-[11px] text-text-muted truncate">{{ Str::limit(strip_tags($mail->body_text ?: $mail->body_html), 80) }}</span>
                    </a>
                @empty
                    <div class="px-4 py-8 text-center text-xs text-text-muted">{{ __('No unread messages') }}</div>
                @endforelse
            </div>

            @if ($unreadCount > 10)
                <div class="border-t border-border px-4 py-2 text-center bg-surface/50">
                    <a href="{{ route('admin.mailbox.index') }}" class="text-[11px] text-brand-primary hover:underline font-medium">
                        +{{ $unreadCount - 10 }} {{ __('more messages') }}
                    </a>
                </div>
            @endif
        </div>
    @endif
</div>
