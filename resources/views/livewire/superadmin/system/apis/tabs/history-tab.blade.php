<div class="text-gray-200">
    @if ($runs->isEmpty())
        <div class="flex flex-col items-center justify-center rounded-md border border-dashed border-gray-800 bg-gray-950/50 px-6 py-12 text-center">
            <i class="ph ph-clock-counter-clockwise text-3xl text-gray-600"></i>
            <p class="mt-2 text-sm text-gray-400">No runs yet.</p>
            <p class="mt-1 text-xs text-gray-500">
                Use the <strong class="text-gray-300">Try It</strong> tab to make a request.
            </p>
        </div>
    @else
        <div class="overflow-hidden rounded-md border border-gray-800">
            <table class="w-full text-sm">
                <thead class="bg-gray-900/50 text-left text-[10px] uppercase tracking-wider text-gray-500">
                    <tr>
                        <th class="px-3 py-2">Status</th>
                        <th class="px-3 py-2">When</th>
                        <th class="px-3 py-2">By</th>
                        <th class="px-3 py-2">Run as</th>
                        <th class="px-3 py-2">Duration</th>
                        <th class="px-3 py-2">Flags</th>
                        <th class="px-3 py-2 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-800">
                    @foreach ($runs as $run)
                        <tr wire:key="run-{{ $run->id }}" class="text-sm">
                            <td class="px-3 py-2">
                                <span @class([
                                    'inline-flex rounded px-1.5 py-0.5 text-[10px] font-bold',
                                    'bg-status-success/15 text-status-success' => $run->response_status >= 200 && $run->response_status < 300,
                                    'bg-brand-primary/15 text-blue-300' => $run->response_status >= 300 && $run->response_status < 400,
                                    'bg-status-warning/15 text-status-warning' => $run->response_status >= 400 && $run->response_status < 500,
                                    'bg-status-danger/15 text-status-danger' => $run->response_status >= 500 || (int) $run->response_status === 0,
                                ])>{{ $run->response_status ?: 'ERR' }}</span>
                            </td>
                            <td class="px-3 py-2 text-xs text-gray-400" title="{{ $run->created_at?->toDateTimeString() }}">
                                {{ $run->created_at?->diffForHumans() }}
                            </td>
                            <td class="px-3 py-2 text-xs text-gray-300">{{ $run->actor?->name ?? '—' }}</td>
                            <td class="px-3 py-2 font-mono text-xs text-gray-300">{{ $run->run_as }}</td>
                            <td class="px-3 py-2 text-xs text-gray-400">{{ $run->duration_ms }} ms</td>
                            <td class="px-3 py-2">
                                <span class="flex items-center gap-1">
                                    @if ($run->dry_run)
                                        <span title="Dry run" class="inline-flex items-center rounded bg-status-warning/15 p-0.5 text-status-warning">
                                            <i class="ph ph-test-tube text-xs"></i>
                                        </span>
                                    @endif
                                    @if ($run->pinned)
                                        <span title="Pinned" class="inline-flex items-center rounded bg-brand-primary/15 p-0.5 text-brand-primary">
                                            <i class="ph ph-push-pin-fill text-xs"></i>
                                        </span>
                                    @endif
                                </span>
                            </td>
                            <td class="px-3 py-2 text-right">
                                <div class="inline-flex items-center gap-1">
                                    <button
                                        type="button"
                                        wire:click="expand({{ $run->id }})"
                                        class="inline-flex items-center gap-1 rounded border border-gray-800 px-2 py-0.5 text-[11px] text-gray-300 transition hover:border-brand-primary hover:text-brand-primary"
                                    >
                                        <i @class([
                                            'ph text-xs',
                                            'ph-caret-up' => $expandedId === $run->id,
                                            'ph-caret-down' => $expandedId !== $run->id,
                                        ])></i>
                                        {{ $expandedId === $run->id ? 'Hide' : 'View' }}
                                    </button>
                                    <button
                                        type="button"
                                        wire:click="togglePin({{ $run->id }})"
                                        class="inline-flex items-center gap-1 rounded border border-gray-800 px-2 py-0.5 text-[11px] text-gray-300 transition hover:border-brand-primary hover:text-brand-primary"
                                    >
                                        <i @class([
                                            'ph text-xs',
                                            'ph-push-pin-fill' => $run->pinned,
                                            'ph-push-pin' => ! $run->pinned,
                                        ])></i>
                                        {{ $run->pinned ? 'Unpin' : 'Pin' }}
                                    </button>
                                </div>
                            </td>
                        </tr>

                        @if ($expandedId === $run->id)
                            <tr wire:key="run-{{ $run->id }}-detail">
                                <td colspan="7" class="bg-gray-950/50 px-3 py-3">
                                    <div class="grid gap-3 lg:grid-cols-2">
                                        <div>
                                            <h4 class="flex items-center gap-1 text-xs font-semibold uppercase tracking-wider text-gray-400">
                                                <i class="ph ph-arrow-up-right text-sm"></i>
                                                Request
                                            </h4>
                                            <pre class="scrollbar-thin mt-1 max-h-64 overflow-auto rounded-md border border-gray-800 bg-gray-950 p-3 text-[11px] text-gray-100">{{ json_encode([
                                                'method' => $run->request_method,
                                                'uri' => $run->request_uri,
                                                'headers' => $run->request_headers,
                                                'body' => $run->request_body
                                                    ? (json_decode((string) $run->request_body, true) ?: $run->request_body)
                                                    : null,
                                            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>
                                        </div>
                                        <div>
                                            <h4 class="flex items-center gap-1 text-xs font-semibold uppercase tracking-wider text-gray-400">
                                                <i class="ph ph-arrow-down-left text-sm"></i>
                                                Response
                                            </h4>
                                            <pre class="scrollbar-thin mt-1 max-h-64 overflow-auto rounded-md border border-gray-800 bg-gray-950 p-3 text-[11px] text-gray-100">{{ json_encode(json_decode((string) $run->response_body), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) ?: $run->response_body }}</pre>
                                        </div>
                                    </div>
                                    @if ($run->error_message)
                                        <div class="mt-2 rounded-md border border-rose-900/60 bg-status-danger/10 px-3 py-2 text-xs text-rose-200">
                                            <strong>Error:</strong> {{ $run->error_message }}
                                        </div>
                                    @endif
                                    <div class="mt-2 flex flex-wrap gap-2">
                                        <button
                                            type="button"
                                            x-data
                                            @click="
                                                const name = prompt('Fixture name', 'fixture_' + Date.now());
                                                if (name) $wire.promoteToFixture({{ $run->id }}, name);
                                            "
                                            class="inline-flex items-center gap-1 rounded-md border border-gray-700 px-2 py-1 text-[11px] text-gray-200 transition hover:border-brand-primary hover:text-brand-primary"
                                        >
                                            <i class="ph ph-bookmark-simple text-sm"></i>
                                            Set as fixture
                                        </button>
                                        <x-copy-button :text="(string) $run->response_body" label="Copy response" variant="outline" />
                                    </div>
                                </td>
                            </tr>
                        @endif
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
