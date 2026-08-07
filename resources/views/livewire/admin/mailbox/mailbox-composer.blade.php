<div class="space-y-6">
    <div class="flex items-center justify-between">
        <h1 class="text-xl font-bold text-text">{{ __('mailbox.composer.title') }}</h1>
        <a href="{{ route('admin.mailbox.index') }}"
            class="text-sm text-text-muted hover:text-text transition">
            &larr; {{ __('mailbox.composer.back') }}
        </a>
    </div>

    <form wire:submit.prevent="send" class="space-y-4 border border-border bg-white p-6 shadow-sm">
        {{-- To field --}}
        <div class="space-y-2" x-data="{ toInput: '' }">
            <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">
                {{ __('mailbox.composer.to') }} <span class="text-status-danger">*</span>
            </label>
            <div class="flex flex-wrap gap-1 border border-border px-2 py-1.5 min-h-[38px] focus-within:border-brand-primary focus-within:ring-2 focus-within:ring-brand-primary/40"
                 @click="$refs.toInput.focus()">
                @foreach ($to as $index => $recipient)
                    <span class="inline-flex items-center gap-1 bg-brand-primary/10 text-brand-primary rounded px-2 py-0.5 text-xs">
                        {{ $recipient['name'] ?: $recipient['email'] }}
                        <button type="button" wire:click="removeRecipient('to', {{ $index }})" class="hover:text-status-danger">&times;</button>
                    </span>
                @endforeach
                <input type="text"
                    x-ref="toInput"
                    x-model="toInput"
                    wire:model.live.debounce.300ms="recipientSearch"
                    @keydown.enter.prevent="if(toInput.trim()) { $wire.addTypedRecipient('to', toInput); toInput = ''; }"
                    @keydown.comma.prevent="if(toInput.trim()) { $wire.addTypedRecipient('to', toInput); toInput = ''; }"
                    @keydown.tab="if(toInput.trim()) { $event.preventDefault(); $wire.addTypedRecipient('to', toInput); toInput = ''; }"
                    @blur="if(toInput.trim()) { $wire.addTypedRecipient('to', toInput); toInput = ''; }"
                    placeholder="{{ empty($to) ? __('mailbox.composer.to_placeholder') : '' }}"
                    class="flex-1 min-w-[200px] border-0 p-1 text-sm focus:outline-none focus:ring-0">
            </div>
            @error('to') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror

            {{-- Search results dropdown --}}
            @if (!empty($searchResults))
                <div class="border border-border bg-white shadow-lg max-h-48 overflow-y-auto">
                    @foreach ($searchResults as $result)
                        <button type="button"
                            wire:click="addRecipient('to', '{{ $result['email'] }}', '{{ addslashes($result['name'] ?? '') }}')"
                            x-on:click="toInput = ''"
                            class="w-full text-left px-3 py-2 text-sm hover:bg-surface transition flex items-center justify-between">
                            <div>
                                @if ($result['name'])
                                    <span class="font-medium text-text">{{ $result['name'] }}</span>
                                    <span class="text-text-muted">&lt;{{ $result['email'] }}&gt;</span>
                                @else
                                    <span class="text-text">{{ $result['email'] }}</span>
                                @endif
                            </div>
                            <span class="text-xs text-text-muted capitalize">{{ $result['type'] }}</span>
                        </button>
                    @endforeach
                </div>
            @endif
        </div>

        {{-- CC/BCC toggles --}}
        <div class="flex gap-4 text-xs">
            @if (!$showCc)
                <button type="button" wire:click="$set('showCc', true)" class="text-brand-primary hover:underline">+ CC</button>
            @endif
            @if (!$showBcc)
                <button type="button" wire:click="$set('showBcc', true)" class="text-brand-primary hover:underline">+ BCC</button>
            @endif
        </div>

        {{-- CC field --}}
        @if ($showCc)
            <div class="space-y-2" x-data="{ ccInput: '' }">
                <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">CC</label>
                <div class="flex flex-wrap gap-1 border border-border px-2 py-1.5 min-h-[38px]"
                     @click="$refs.ccInput.focus()">
                    @foreach ($cc as $index => $recipient)
                        <span class="inline-flex items-center gap-1 bg-surface text-text rounded px-2 py-0.5 text-xs">
                            {{ $recipient['name'] ?: $recipient['email'] }}
                            <button type="button" wire:click="removeRecipient('cc', {{ $index }})" class="hover:text-status-danger">&times;</button>
                        </span>
                    @endforeach
                    <input type="text"
                        x-ref="ccInput"
                        x-model="ccInput"
                        placeholder="{{ __('mailbox.composer.cc_placeholder') }}"
                        @keydown.enter.prevent="if(ccInput.trim()) { $wire.addTypedRecipient('cc', ccInput); ccInput = ''; }"
                        @keydown.comma.prevent="if(ccInput.trim()) { $wire.addTypedRecipient('cc', ccInput); ccInput = ''; }"
                        @blur="if(ccInput.trim()) { $wire.addTypedRecipient('cc', ccInput); ccInput = ''; }"
                        class="flex-1 min-w-[200px] border-0 p-1 text-sm focus:outline-none focus:ring-0">
                </div>
            </div>
        @endif

        {{-- BCC field --}}
        @if ($showBcc)
            <div class="space-y-2" x-data="{ bccInput: '' }">
                <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">BCC</label>
                <div class="flex flex-wrap gap-1 border border-border px-2 py-1.5 min-h-[38px]"
                     @click="$refs.bccInput.focus()">
                    @foreach ($bcc as $index => $recipient)
                        <span class="inline-flex items-center gap-1 bg-surface text-text rounded px-2 py-0.5 text-xs">
                            {{ $recipient['name'] ?: $recipient['email'] }}
                            <button type="button" wire:click="removeRecipient('bcc', {{ $index }})" class="hover:text-status-danger">&times;</button>
                        </span>
                    @endforeach
                    <input type="text"
                        x-ref="bccInput"
                        x-model="bccInput"
                        placeholder="{{ __('mailbox.composer.bcc_placeholder') }}"
                        @keydown.enter.prevent="if(bccInput.trim()) { $wire.addTypedRecipient('bcc', bccInput); bccInput = ''; }"
                        @keydown.comma.prevent="if(bccInput.trim()) { $wire.addTypedRecipient('bcc', bccInput); bccInput = ''; }"
                        @blur="if(bccInput.trim()) { $wire.addTypedRecipient('bcc', bccInput); bccInput = ''; }"
                        class="flex-1 min-w-[200px] border-0 p-1 text-sm focus:outline-none focus:ring-0">
                </div>
            </div>
        @endif

        {{-- Subject --}}
        <div class="space-y-2">
            <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">
                {{ __('mailbox.composer.subject') }} <span class="text-status-danger">*</span>
            </label>
            <input type="text"
                wire:model="subject"
                class="w-full border border-border bg-surface px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
            @error('subject') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
        </div>

        {{-- Body --}}
        <div class="space-y-2">
            <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">
                {{ __('mailbox.composer.body') }}
            </label>
            <textarea
                wire:model="bodyHtml"
                rows="12"
                class="w-full border border-border bg-surface px-3 py-2 text-sm font-mono focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                placeholder="{{ __('mailbox.composer.body_placeholder') }}"></textarea>
        </div>

        {{-- Attachments --}}
        <div class="space-y-2">
            <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">
                {{ __('mailbox.composer.attachments') }}
            </label>
            <input type="file"
                wire:model="newAttachments"
                multiple
                class="w-full text-sm text-text-muted file:mr-4 file:py-2 file:px-4 file:border-0 file:text-sm file:font-semibold file:bg-brand-primary/10 file:text-brand-primary hover:file:bg-brand-primary/20">
            @error('newAttachments.*') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
            <p class="text-xs text-text-muted">{{ __('mailbox.composer.attachment_hint') }}</p>
        </div>

        {{-- Actions --}}
        <div class="flex items-center gap-3 pt-2 border-t border-border">
            <button type="submit"
                class="inline-flex items-center gap-2 bg-brand-primary px-6 py-2.5 text-sm font-medium text-white transition hover:bg-brand-primary-hover focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                wire:loading.attr="disabled"
                wire:target="send">
                <span wire:loading.remove wire:target="send">{{ __('mailbox.composer.send') }}</span>
                <span wire:loading wire:target="send">{{ __('mailbox.composer.sending') }}...</span>
            </button>

            <button type="button"
                wire:click="saveDraft"
                class="inline-flex items-center gap-2 border border-border px-4 py-2.5 text-sm font-medium text-text transition hover:bg-surface"
                wire:loading.attr="disabled"
                wire:target="saveDraft">
                <span wire:loading.remove wire:target="saveDraft">{{ __('mailbox.composer.save_draft') }}</span>
                <span wire:loading wire:target="saveDraft">{{ __('common.saving') }}...</span>
            </button>
        </div>
    </form>
</div>
