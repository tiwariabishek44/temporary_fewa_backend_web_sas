<div class="grid gap-6 text-gray-200 lg:grid-cols-2">
    {{-- Request builder --}}
    {{-- data-skip-autosave on the PANEL, not per field: everything an operator types
         in here is request material that can carry a credential. `body` is scaffolded
         per endpoint (TryItTab.php:79,160) and the seeder registers POST
         api/v1/auth/login, api/v1/auth/password/reset and api/v2/auth/login
         (ApiEndpointDescriptionsSeeder.php:86,101,119) — so exercising those means
         typing a plaintext password, or pasting a reset token, straight into this
         panel. queryParams.N.value is the other natural place an API key gets pasted.
         isConfidentialKey() returns false for `body`, `queryParams.N.value` and
         `extraHeaders.N.value` alike.

         Marking the container rather than each input is deliberate: the next field
         added to this panel is then protected by default instead of silently
         reopening the hole. It costs nothing — this page never captures anyway, since
         layouts/superadmin-dashboard.blade.php omits data-autosave-root. The boundary
         is clean: this div is the request builder only; the response panel below is a
         sibling, and the sole non-secret control caught here is the `dryRun` checkbox.
         The per-field marker on extraHeaders.N.value is left in place as redundant
         documentation of intent. --}}
    <div class="space-y-5" data-skip-autosave>
        {{-- Auth (auto) --}}
        @php($authMode = $this->authMode)
        <div class="flex items-center gap-2 rounded-md border border-gray-800 bg-gray-950 px-2.5 py-2 text-xs">
            @if ($authMode === 'none')
                <i class="ph ph-lock-open text-sm text-status-success"></i>
                <span class="text-gray-300">Public endpoint — no auth sent</span>
            @elseif ($authMode === 'auto')
                <i class="ph ph-shield-check text-sm text-brand-primary"></i>
                <span class="text-gray-300">
                    Auth: <span class="font-mono text-brand-primary">{{ $runAs }}</span>
                    <span class="text-gray-500">— Bearer token auto-injected</span>
                </span>
            @else
                <i class="ph ph-warning text-sm text-status-warning"></i>
                <span class="text-amber-200">
                    Endpoint requires auth but no test credential is configured for
                    <span class="font-mono">{{ $targetDomain }}</span>.
                </span>
            @endif
        </div>

        {{-- Path parameters --}}
        @if (! empty($endpoint->path_params))
            <fieldset class="space-y-1">
                <legend class="flex items-center gap-1.5 text-xs font-medium uppercase tracking-wider text-gray-400">
                    <i class="ph ph-link-simple text-sm"></i>
                    Path parameters
                </legend>
                @foreach ($endpoint->path_params as $p)
                    <div class="mt-1 flex items-center gap-2">
                        <span class="w-28 truncate font-mono text-xs text-gray-400">{{ $p['name'] }}</span>
                        <input
                            type="text"
                            wire:model.live="pathParams.{{ $p['name'] }}"
                            class="flex-1 rounded-md border border-gray-800 bg-gray-950 px-2 py-1.5 text-sm text-gray-100 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary"
                        />
                    </div>
                @endforeach
            </fieldset>
        @endif

        {{-- Query parameters --}}
        <fieldset class="space-y-1">
            <legend class="flex items-center gap-1.5 text-xs font-medium uppercase tracking-wider text-gray-400">
                <i class="ph ph-funnel text-sm"></i>
                Query parameters
            </legend>
            @foreach ($queryParams as $i => $row)
                <div class="mt-1 flex items-center gap-2" wire:key="query-{{ $i }}">
                    <input
                        type="text"
                        wire:model="queryParams.{{ $i }}.key"
                        placeholder="key"
                        class="w-1/3 rounded-md border border-gray-800 bg-gray-950 px-2 py-1.5 font-mono text-xs text-gray-100 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary"
                    />
                    <input
                        type="text"
                        wire:model="queryParams.{{ $i }}.value"
                        placeholder="value"
                        class="flex-1 rounded-md border border-gray-800 bg-gray-950 px-2 py-1.5 text-xs text-gray-100 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary"
                    />
                    <button
                        type="button"
                        wire:click="removeQueryParam({{ $i }})"
                        class="rounded p-1 text-gray-500 transition hover:bg-status-danger/10 hover:text-status-danger"
                        aria-label="Remove query parameter"
                    >
                        <i class="ph ph-trash text-sm"></i>
                    </button>
                </div>
            @endforeach
            <button
                type="button"
                wire:click="addQueryParam"
                class="mt-2 inline-flex items-center gap-1 text-xs text-brand-primary transition hover:text-brand-primary"
            >
                <i class="ph ph-plus text-sm"></i>
                Add query parameter
            </button>
        </fieldset>

        {{-- Body editor --}}
        @if (in_array($endpoint->method, ['POST', 'PUT', 'PATCH', 'DELETE'], true))
            <div>
                <label class="flex items-center justify-between gap-1.5 text-xs font-medium uppercase tracking-wider text-gray-400">
                    <span class="flex items-center gap-1.5">
                        <i class="ph ph-brackets-curly text-sm"></i>
                        Request body (JSON)
                    </span>
                    <button
                        type="button"
                        wire:click="resetBody"
                        class="text-[10px] normal-case tracking-normal text-brand-primary transition hover:text-brand-primary"
                    >
                        <i class="ph ph-arrow-counter-clockwise text-xs"></i>
                        Reset to placeholders
                    </button>
                </label>
                <p class="mt-1 text-[10px] text-gray-500">
                    Placeholders auto-filled from validation rules — edit before sending.
                </p>
                <textarea
                    wire:model.blur="body"
                    rows="12"
                    spellcheck="false"
                    placeholder="{}"
                    class="mt-1 block w-full resize-y rounded-md border border-gray-800 bg-gray-950 px-3 py-2 font-mono text-xs leading-relaxed text-gray-100 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary"
                ></textarea>
            </div>
        @endif

        {{-- Extra headers --}}
        <fieldset class="space-y-1">
            <legend class="flex items-center gap-1.5 text-xs font-medium uppercase tracking-wider text-gray-400">
                <i class="ph ph-list-plus text-sm"></i>
                Extra headers
            </legend>
            <p class="text-[10px] text-gray-500">
                Authorization, Accept, X-Tester-Run-Id, and X-Tester-Signature are auto-injected.
            </p>
            @foreach ($extraHeaders as $i => $row)
                <div class="mt-1 flex items-center gap-2" wire:key="header-{{ $i }}">
                    <input
                        type="text"
                        wire:model="extraHeaders.{{ $i }}.key"
                        placeholder="header"
                        class="w-1/3 rounded-md border border-gray-800 bg-gray-950 px-2 py-1.5 font-mono text-xs text-gray-100 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary"
                    />
                    {{-- data-skip-autosave: PRE-EMPTIVE — free-text header VALUES are
                         where an operator pastes a bearer token. Not captured today
                         (the superadmin layout omits data-autosave-root), but the key
                         `extraHeaders.N.value` defeats every CONFIDENTIAL_* check, so
                         this is the only guard if that ever changes. The paired
                         `.key` input above is left capturable: header NAMES are not
                         secrets. --}}
                    <input
                        type="text"
                        wire:model="extraHeaders.{{ $i }}.value"
                        data-skip-autosave
                        placeholder="value"
                        class="flex-1 rounded-md border border-gray-800 bg-gray-950 px-2 py-1.5 text-xs text-gray-100 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary"
                    />
                    <button
                        type="button"
                        wire:click="removeHeader({{ $i }})"
                        class="rounded p-1 text-gray-500 transition hover:bg-status-danger/10 hover:text-status-danger"
                        aria-label="Remove header"
                    >
                        <i class="ph ph-trash text-sm"></i>
                    </button>
                </div>
            @endforeach
            <button
                type="button"
                wire:click="addHeader"
                class="mt-2 inline-flex items-center gap-1 text-xs text-brand-primary transition hover:text-brand-primary"
            >
                <i class="ph ph-plus text-sm"></i>
                Add header
            </button>
        </fieldset>

        {{-- Dry run --}}
        <label class="inline-flex items-center gap-2 text-sm text-gray-300">
            <input
                type="checkbox"
                wire:model.live="dryRun"
                class="h-4 w-4 rounded border-gray-700 bg-gray-950 text-brand-primary focus:ring-1 focus:ring-brand-primary focus:ring-offset-0"
            />
            <span class="flex items-center gap-1">
                <i class="ph ph-test-tube text-sm text-status-warning"></i>
                Dry run (rolls back DB writes)
            </span>
        </label>

        {{-- Send button --}}
        <button
            type="button"
            wire:click="send"
            wire:loading.attr="disabled"
            wire:target="send"
            class="inline-flex w-full items-center justify-center gap-2 rounded-md bg-brand-primary px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-brand-primary disabled:cursor-not-allowed disabled:opacity-60"
        >
            <i class="ph ph-paper-plane-tilt text-base" wire:loading.remove wire:target="send"></i>
            <i class="ph ph-circle-notch animate-spin text-base" wire:loading wire:target="send"></i>
            <span wire:loading.remove wire:target="send">Send</span>
            <span wire:loading wire:target="send">Sending...</span>
        </button>

        {{-- Equivalent cURL --}}
        <details class="rounded-md border border-gray-800 bg-gray-950 p-3 text-xs">
            <summary class="flex cursor-pointer items-center gap-1.5 font-medium text-gray-300">
                <i class="ph ph-terminal-window text-sm"></i>
                Equivalent cURL
            </summary>
            <pre class="scrollbar-thin mt-2 overflow-auto whitespace-pre-wrap font-mono text-[11px] text-gray-100">{{ $this->curl }}</pre>
            <div class="mt-2">
                <x-copy-button :text="$this->curl" label="Copy as cURL" variant="outline" />
            </div>
        </details>
    </div>

    {{-- Response panel --}}
    <div>
        @if ($responseStatus !== null)
            <div class="space-y-3">
                <div class="flex flex-wrap items-center gap-2">
                    <span @class([
                        'inline-flex items-center gap-1 rounded px-2 py-1 text-xs font-bold',
                        'bg-status-success/15 text-status-success' => $responseStatus >= 200 && $responseStatus < 300,
                        'bg-brand-primary/15 text-blue-300' => $responseStatus >= 300 && $responseStatus < 400,
                        'bg-status-warning/15 text-status-warning' => $responseStatus >= 400 && $responseStatus < 500,
                        'bg-status-danger/15 text-status-danger' => $responseStatus >= 500 || $responseStatus === 0,
                    ])>
                        <i class="ph ph-arrow-bend-down-right text-xs"></i>
                        {{ $responseStatus ?: 'ERR' }}
                    </span>
                    <span class="text-xs text-gray-400">
                        {{ $responseDurationMs }} ms · {{ number_format(strlen((string) $responseBody)) }} bytes
                    </span>
                </div>

                @if ($responseError)
                    <div class="rounded-md border border-rose-900/60 bg-status-danger/10 px-3 py-2 text-xs text-rose-200">
                        <strong>Error:</strong> {{ $responseError }}
                    </div>
                @endif

                <nav class="flex gap-1 border-b border-gray-800 text-sm">
                    @foreach (['body' => 'Body', 'headers' => 'Headers', 'raw' => 'Raw'] as $key => $label)
                        <button
                            type="button"
                            wire:click="$set('activeResponseTab', '{{ $key }}')"
                            @class([
                                '-mb-px border-b-2 px-3 py-1.5 text-xs transition',
                                'border-brand-primary text-brand-primary' => $activeResponseTab === $key,
                                'border-transparent text-gray-400 hover:text-gray-200' => $activeResponseTab !== $key,
                            ])
                        >{{ $label }}</button>
                    @endforeach
                </nav>

                @switch ($activeResponseTab)
                    @case('body')
                        <pre class="scrollbar-thin max-h-[32rem] overflow-auto whitespace-pre-wrap break-words rounded-md border border-gray-800 bg-gray-950 p-3 font-mono text-xs leading-relaxed text-gray-100">{{ $this->prettyResponseBody }}</pre>
                        @break
                    @case('headers')
                        <div class="overflow-hidden rounded-md border border-gray-800">
                            <table class="w-full text-xs">
                                <tbody class="divide-y divide-gray-800">
                                    @foreach ($responseHeaders as $k => $v)
                                        <tr>
                                            <td class="bg-gray-900/40 px-3 py-1.5 align-top font-mono text-gray-300">{{ $k }}</td>
                                            <td class="px-3 py-1.5 font-mono text-gray-100">{{ is_array($v) ? implode(', ', $v) : $v }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        @break
                    @case('raw')
                        <pre class="scrollbar-thin max-h-[32rem] overflow-auto whitespace-pre-wrap break-words rounded-md border border-gray-800 bg-gray-950 p-3 font-mono text-xs leading-relaxed text-gray-100">{{ $responseBody }}</pre>
                        @break
                @endswitch

                <div class="flex flex-wrap gap-2">
                    <x-copy-button :text="(string) $responseBody" label="Copy body" variant="outline" />
                    <button
                        type="button"
                        wire:click="pinLastRunToHistory"
                        class="inline-flex items-center gap-1 rounded-md border border-gray-700 px-2 py-1 text-xs text-gray-200 transition hover:border-brand-primary hover:text-brand-primary"
                    >
                        <i class="ph ph-push-pin text-sm"></i>
                        Pin run
                    </button>
                    <button
                        type="button"
                        x-data
                        @click="
                            const name = prompt('Fixture name', 'success_' + Date.now());
                            if (name) $wire.saveAsFixture(name);
                        "
                        class="inline-flex items-center gap-1 rounded-md border border-gray-700 px-2 py-1 text-xs text-gray-200 transition hover:border-brand-primary hover:text-brand-primary"
                    >
                        <i class="ph ph-bookmark-simple text-sm"></i>
                        Save as fixture
                    </button>
                </div>
            </div>
        @else
            <div class="flex h-full min-h-[200px] flex-col items-center justify-center rounded-md border border-dashed border-gray-800 bg-gray-950/50 px-6 text-center">
                <i class="ph ph-paper-plane-tilt text-3xl text-gray-600"></i>
                <p class="mt-2 text-sm text-gray-400">
                    Click <strong class="text-gray-200">Send</strong> to fire the request.
                </p>
                <p class="mt-1 text-xs text-gray-500">
                    The runner auto-injects auth, run-id, and HMAC signature headers.
                </p>
            </div>
        @endif
    </div>

</div>
