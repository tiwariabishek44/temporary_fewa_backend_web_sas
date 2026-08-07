<div class="flex h-full flex-col bg-gray-900 text-gray-100">
    <header class="sticky top-0 z-10 border-b border-gray-800 bg-gray-900/95 px-6 py-4 backdrop-blur">
        <div class="flex flex-wrap items-center gap-3">
            <span @class([
                'inline-block rounded px-2 py-1 text-xs font-bold',
                'bg-brand-primary/15 text-blue-300' => $endpoint->method === 'GET',
                'bg-status-success/15 text-status-success' => $endpoint->method === 'POST',
                'bg-status-warning/15 text-status-warning' => in_array($endpoint->method, ['PUT', 'PATCH'], true),
                'bg-status-danger/15 text-status-danger' => $endpoint->method === 'DELETE',
                'bg-gray-700/40 text-gray-300' => ! in_array($endpoint->method, ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'], true),
            ])>{{ $endpoint->method }}</span>

            <code class="font-mono text-sm text-gray-100 md:text-base">{{ $endpoint->uri }}</code>
            <x-copy-button :text="$endpoint->uri" label="Copy URI" />

            <div class="ml-auto flex items-center gap-2">
                @if ($endpoint->auth_required)
                    <span class="inline-flex items-center gap-1 rounded bg-gray-800 px-2 py-1 text-xs text-gray-300">
                        <i class="ph ph-lock-key text-sm"></i>
                        Auth required
                    </span>
                @endif

                @if ($endpoint->is_orphaned)
                    <span class="inline-flex items-center gap-1 rounded bg-status-danger/15 px-2 py-1 text-xs text-status-danger">
                        <i class="ph ph-warning-circle text-sm"></i>
                        Orphaned
                    </span>
                @endif

                @if ($lastRun)
                    <span @class([
                        'inline-flex items-center gap-1 rounded px-2 py-1 text-xs',
                        'bg-status-success/15 text-status-success' => $lastRun->response_status >= 200 && $lastRun->response_status < 300,
                        'bg-status-warning/15 text-status-warning' => $lastRun->response_status >= 400 && $lastRun->response_status < 500,
                        'bg-status-danger/15 text-status-danger' => $lastRun->response_status >= 500 || (int) $lastRun->response_status === 0,
                        'bg-gray-700/40 text-gray-300' => $lastRun->response_status >= 300 && $lastRun->response_status < 400,
                    ])>
                        <i class="ph ph-clock-counter-clockwise text-sm"></i>
                        {{ $lastRun->response_status ?: 'ERR' }}
                        @isset($lastRun->duration_ms)
                            · {{ $lastRun->duration_ms }}ms
                        @endisset
                        · {{ $lastRun->created_at?->diffForHumans() }}
                    </span>
                @endif
            </div>
        </div>

        <nav class="mt-4 flex gap-1 border-b border-gray-800">
            @foreach (['docs' => 'Docs', 'try' => 'Try It', 'history' => 'History', 'fixtures' => 'Fixtures', 'tokens' => 'Tokens'] as $key => $label)
                <button
                    type="button"
                    wire:click="setTab('{{ $key }}')"
                    @class([
                        '-mb-px border-b-2 px-3 py-2 text-sm font-medium transition',
                        'border-brand-primary text-brand-primary' => $tab === $key,
                        'border-transparent text-gray-400 hover:text-gray-200' => $tab !== $key,
                    ])
                >{{ $label }}</button>
            @endforeach
        </nav>
    </header>

    <div class="scrollbar-thin flex-1 overflow-y-auto p-6">
        @switch ($tab)
            @case('docs')
                <livewire:superadmin.system.apis.tabs.docs-tab
                    :endpointId="$endpoint->id"
                    :key="'docs-tab-'.$endpoint->id"
                />
                @break
            @case('try')
                <livewire:superadmin.system.apis.tabs.try-it-tab
                    :endpointId="$endpoint->id"
                    :key="'try-it-tab-'.$endpoint->id"
                />
                @break
            @case('history')
                <livewire:superadmin.system.apis.tabs.history-tab
                    :endpointId="$endpoint->id"
                    :key="'history-tab-'.$endpoint->id"
                />
                @break
            @case('fixtures')
                <livewire:superadmin.system.apis.tabs.fixtures-tab
                    :endpointId="$endpoint->id"
                    :key="'fixtures-tab-'.$endpoint->id"
                />
                @break
            @case('tokens')
                <livewire:superadmin.system.apis.tabs.tokens-tab
                    :key="'tokens-tab-'.$endpoint->id"
                />
                @break
        @endswitch
    </div>
</div>
