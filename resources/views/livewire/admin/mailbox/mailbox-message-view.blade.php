<div class="space-y-6">
    {{-- Header --}}
    <div class="flex items-center justify-between">
        <a href="{{ route('admin.mailbox.index') }}"
            class="text-sm text-text-muted hover:text-text transition">
            &larr; {{ __('mailbox.message.back') }}
        </a>
        <div class="flex items-center gap-2">
            @if ($message->direction === 'received')
                <a href="{{ route('admin.mailbox.compose', ['replyTo' => $message->id]) }}"
                    class="inline-flex items-center gap-1 border border-border px-3 py-1.5 text-sm transition hover:bg-surface">
                    {{ __('mailbox.message.reply') }}
                </a>
            @endif
            <a href="{{ route('admin.mailbox.compose', ['forward' => $message->id]) }}"
                class="inline-flex items-center gap-1 border border-border px-3 py-1.5 text-sm transition hover:bg-surface">
                {{ __('mailbox.message.forward') }}
            </a>
        </div>
    </div>

    {{-- Message --}}
    <div class="border border-border bg-white shadow-sm">
        {{-- Subject & meta --}}
        <div class="border-b border-border p-6 space-y-3">
            <h2 class="text-lg font-bold text-text">{{ $message->subject ?: __('mailbox.message.no_subject') }}</h2>

            <div class="space-y-1 text-sm">
                <div class="flex gap-2">
                    <span class="text-text-muted w-12 shrink-0">{{ __('mailbox.message.from') }}:</span>
                    <span class="text-text font-medium">
                        {{ $message->from_name ? $message->from_name . ' <' . $message->from_email . '>' : $message->from_email }}
                    </span>
                </div>
                <div class="flex gap-2">
                    <span class="text-text-muted w-12 shrink-0">{{ __('mailbox.message.to_label') }}:</span>
                    <span class="text-text">
                        {{ collect($message->to_json)->map(fn($r) => $r['name'] ? $r['name'] . ' <' . $r['email'] . '>' : $r['email'])->implode(', ') }}
                    </span>
                </div>
                @if (!empty($message->cc_json))
                    <div class="flex gap-2">
                        <span class="text-text-muted w-12 shrink-0">CC:</span>
                        <span class="text-text">
                            {{ collect($message->cc_json)->map(fn($r) => $r['name'] ? $r['name'] . ' <' . $r['email'] . '>' : $r['email'])->implode(', ') }}
                        </span>
                    </div>
                @endif
                <div class="flex gap-2">
                    <span class="text-text-muted w-12 shrink-0">{{ __('mailbox.message.date') }}:</span>
                    <span class="text-text">
                        {{ ($message->sent_at ?? $message->received_at ?? $message->created_at)?->format('M d, Y \a\t H:i') }}
                    </span>
                </div>
            </div>

            {{-- Tracking info (sent messages only) --}}
            @if ($message->direction === 'sent')
                <div class="flex flex-wrap gap-3 pt-2">
                    <span class="inline-flex items-center gap-1.5 text-xs">
                        @if ($message->status === 'sent')
                            <span class="h-2 w-2 rounded-full bg-status-success"></span>
                            <span class="text-status-success font-medium">{{ __('mailbox.status.sent') }}</span>
                        @elseif ($message->status === 'failed')
                            <span class="h-2 w-2 rounded-full bg-status-danger"></span>
                            <span class="text-status-danger font-medium">{{ __('mailbox.status.failed') }}</span>
                        @else
                            <span class="h-2 w-2 rounded-full bg-status-warning"></span>
                            <span class="text-status-warning font-medium">{{ $message->status }}</span>
                        @endif
                    </span>

                    @if ($message->opened_at)
                        <span class="inline-flex items-center gap-1 text-xs text-text-muted">
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="currentColor" class="h-3.5 w-3.5">
                                <path d="M8 9.5a1.5 1.5 0 100-3 1.5 1.5 0 000 3z" />
                                <path fill-rule="evenodd" d="M1.38 8.28a.87.87 0 010-.566 7.003 7.003 0 0113.24.002.87.87 0 010 .566A7.003 7.003 0 011.38 8.28zM11 8a3 3 0 11-6 0 3 3 0 016 0z" clip-rule="evenodd" />
                            </svg>
                            {{ __('mailbox.tracking.opened', ['count' => $openCount]) }} &middot; {{ $message->opened_at->diffForHumans() }}
                        </span>
                    @endif

                    @if ($message->clicked_at)
                        <span class="inline-flex items-center gap-1 text-xs text-text-muted">
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="currentColor" class="h-3.5 w-3.5">
                                <path fill-rule="evenodd" d="M8.914 6.025a.75.75 0 01.536.914.75.75 0 01-.914.536l-5-1.5a.75.75 0 01.378-1.45l5 1.5z" clip-rule="evenodd" />
                            </svg>
                            {{ __('mailbox.tracking.clicked', ['count' => $clickCount]) }} &middot; {{ $message->clicked_at->diffForHumans() }}
                        </span>
                    @endif

                    @if ($message->error_message)
                        <p class="text-xs text-status-danger mt-1">{{ $message->error_message }}</p>
                    @endif
                </div>
            @endif
        </div>

        {{-- Body --}}
        <div class="p-6">
            @if ($message->body_html)
                @php($sanitizedBodyHtml = \App\Support\Mail\EmailHtmlSanitizer::sanitize($message->body_html))
                {{-- SECURITY: inbound email HTML is fully attacker-controlled
                     (anyone can email the connected inbox). Defense in depth:
                     (1) EmailHtmlSanitizer runs it through the strict `email`
                         HTMLPurifier profile, stripping <script>, all on*
                         handlers, <iframe>/<object>/<embed> and javascript:/data:
                         URLs; and
                     (2) the sanitized result is rendered inside a sandboxed
                         <iframe srcdoc> WITHOUT `allow-scripts`, so even a
                         Purifier miss cannot run script or navigate the parent.
                     The `srcdoc` value is attribute-escaped by Blade's {{ }} and
                     un-escaped back to HTML by the browser inside the sandbox.
                     TODO(security): a tested global Content-Security-Policy
                     (script-src) in App\Http\Middleware\SecurityHeaders is a
                     separate follow-up — NOT added here because a strict
                     script-src would break Livewire/Alpine/Vite app-wide. --}}
                <iframe sandbox referrerpolicy="no-referrer" loading="lazy"
                    title="{{ __('mailbox.message.body') }}"
                    class="w-full min-h-[24rem] border-0 bg-white"
                    srcdoc="{{ $sanitizedBodyHtml }}"></iframe>
            @elseif ($message->body_text)
                <pre class="whitespace-pre-wrap text-sm text-text font-sans">{{ $message->body_text }}</pre>
            @else
                <p class="text-sm text-text-muted italic">{{ __('mailbox.message.no_body') }}</p>
            @endif
        </div>

        {{-- Attachments --}}
        @if ($message->attachments->isNotEmpty())
            <div class="border-t border-border p-6">
                <h3 class="text-xs font-semibold uppercase tracking-wide text-text-muted mb-3">
                    {{ __('mailbox.message.attachments') }} ({{ $message->attachments->count() }})
                </h3>
                <div class="flex flex-wrap gap-2">
                    @foreach ($message->attachments as $attachment)
                        <button type="button"
                            wire:click="downloadAttachment({{ $attachment->id }})"
                            class="inline-flex items-center gap-2 border border-border rounded px-3 py-2 text-sm transition hover:bg-surface">
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4 text-text-muted">
                                <path d="M10.75 2.75a.75.75 0 00-1.5 0v8.614L6.295 8.235a.75.75 0 10-1.09 1.03l4.25 4.5a.75.75 0 001.09 0l4.25-4.5a.75.75 0 00-1.09-1.03l-2.955 3.129V2.75z" />
                                <path d="M3.5 12.75a.75.75 0 00-1.5 0v2.5A2.75 2.75 0 004.75 18h10.5A2.75 2.75 0 0018 15.25v-2.5a.75.75 0 00-1.5 0v2.5c0 .69-.56 1.25-1.25 1.25H4.75c-.69 0-1.25-.56-1.25-1.25v-2.5z" />
                            </svg>
                            <span class="text-text">{{ $attachment->filename }}</span>
                            <span class="text-text-muted text-xs">({{ number_format($attachment->size_bytes / 1024, 1) }} KB)</span>
                        </button>
                    @endforeach
                </div>
            </div>
        @endif
    </div>
</div>
