<div @if(! $allDone && ! $hasFailure) wire:poll.2s="$refresh" @endif class="p-6 max-w-4xl">
    <a href="{{ route('superadmin.tenants.index') }}" class="text-sm text-gray-600">← Tenants</a>

    <div class="flex items-start justify-between mt-2">
        <div>
            <h1 class="text-2xl font-semibold">Provisioning {{ $tenant->name }}</h1>
            <p class="text-gray-600 text-sm mt-1">
                Sector: <span class="font-medium">{{ $tenant->sector?->name ?? '—' }}</span>
                · Status: <span @class([
                    'font-mono px-1.5 py-0.5 rounded text-xs',
                    'bg-green-100 text-green-800' => $tenant->status === 'active',
                    'bg-blue-100 text-blue-800'   => $tenant->status === 'provisioning',
                    'bg-gray-200 text-gray-700'   => $tenant->status === 'pending_deletion',
                    'bg-yellow-100 text-yellow-800' => $tenant->status === 'suspended',
                    'bg-purple-100 text-purple-800' => $tenant->status === 'trial',
                ])>{{ $tenant->status }}</span>
                · ID: <span class="font-mono">{{ $tenant->id }}</span>
            </p>
            @if ($tenant->suspended_reason)
                <p class="text-xs text-status-danger mt-1">{{ $tenant->suspended_reason }}</p>
            @endif
        </div>

        <div class="flex gap-2">
            @if ($canRetry)
                <button
                    wire:click="retry"
                    wire:loading.attr="disabled"
                    class="px-3 py-1.5 bg-brand-primary hover:bg-brand-primary disabled:opacity-50 text-white text-sm rounded">
                    <span wire:loading.remove wire:target="retry">↻ Retry from failed step</span>
                    <span wire:loading wire:target="retry">Queuing…</span>
                </button>
            @endif

            @if ($canPurge)
                <button
                    wire:click="confirmPurge"
                    class="px-3 py-1.5 bg-red-100 hover:bg-red-200 text-status-danger text-sm rounded">
                    🗑 Purge
                </button>
            @endif
        </div>
    </div>

    @if ($confirmingPurge)
        <div class="bg-red-50 border border-red-300 rounded p-4 mt-4 text-sm">
            <div class="font-semibold text-red-800">Purge tenant {{ $tenant->id }}?</div>
            <p class="mt-1 text-status-danger">
                This will <strong>drop the tenant database</strong>, <strong>delete its storage directory</strong>,
                and <strong>remove the tenant record</strong>. This action cannot be undone.
            </p>
            <div class="mt-3 flex gap-2">
                <button wire:click="purge" class="px-3 py-1.5 bg-status-danger hover:bg-status-danger text-white text-sm rounded">
                    Yes, purge
                </button>
                <button wire:click="cancelPurge" class="px-3 py-1.5 bg-white border border-gray-300 hover:bg-gray-50 text-sm rounded">
                    Cancel
                </button>
            </div>
        </div>
    @endif

    @if ($hasFailure)
        <div class="bg-red-50 border border-red-300 rounded p-3 mt-4 text-sm">
            <div class="font-semibold text-status-danger">Provisioning failed.</div>
            See the failed step below for details. The pipeline is idempotent — clicking
            <em>Retry from failed step</em> will resume work without re-running steps that already succeeded.
        </div>
    @endif

    @if ($allDone)
        <div class="bg-green-50 border border-green-300 rounded p-3 mt-4 text-sm text-green-800">
            All steps completed in {{ number_format($totalElapsedMs / 1000, 1) }} s.
        </div>
    @endif

    <div class="bg-white rounded shadow mt-4 divide-y">
        @foreach ($steps as $i => $step)
            <div class="p-3">
                <div class="flex items-start justify-between gap-3">
                    <div class="flex items-start gap-3 flex-1 min-w-0">
                        <div class="flex flex-col items-center mt-0.5">
                            <div @class([
                                'w-7 h-7 rounded-full flex items-center justify-center text-xs font-semibold',
                                'bg-green-100 text-status-success' => $step['status'] === 'done',
                                'bg-blue-100 text-brand-primary animate-pulse'  => $step['status'] === 'started',
                                'bg-red-100 text-status-danger'    => $step['status'] === 'failed',
                                'bg-gray-100 text-gray-500'  => in_array($step['status'], ['pending'], true),
                            ])>
                                @switch ($step['status'])
                                    @case('done')      ✓ @break
                                    @case('started')   {{ $i + 1 }} @break
                                    @case('failed')    ✗ @break
                                    @default            {{ $i + 1 }}
                                @endswitch
                            </div>
                        </div>
                        <div class="flex-1 min-w-0">
                            <div class="flex items-center gap-2 flex-wrap">
                                <div class="font-mono text-sm">{{ $step['label'] }}</div>
                                <span @class([
                                    'text-xs px-1.5 py-0.5 rounded font-medium',
                                    'bg-green-100 text-status-success' => $step['status'] === 'done',
                                    'bg-blue-100 text-brand-primary'   => $step['status'] === 'started',
                                    'bg-red-100 text-status-danger'     => $step['status'] === 'failed',
                                    'bg-gray-100 text-gray-500'   => $step['status'] === 'pending',
                                ])>
                                    {{ $step['status'] === 'started' ? 'running' : $step['status'] }}
                                </span>
                            </div>
                            <div class="text-xs text-gray-500 mt-0.5">{{ $step['description'] }}</div>

                            @if ($step['status'] === 'failed' && $step['message'])
                                <details class="mt-2">
                                    <summary class="text-xs text-status-danger cursor-pointer">
                                        {{ \Illuminate\Support\Str::limit($step['message'], 120) }}
                                    </summary>
                                    <div class="mt-1 bg-red-50 border border-red-200 rounded p-2 text-xs font-mono text-red-900 whitespace-pre-wrap break-all">
                                        @if (! empty($step['metadata']['exception']))
                                            <div><strong>Exception:</strong> {{ $step['metadata']['exception'] }}</div>
                                            <div><strong>At:</strong> {{ $step['metadata']['file'] ?? '?' }}:{{ $step['metadata']['line'] ?? '?' }}</div>
                                            <div class="mt-1"><strong>Message:</strong> {{ $step['metadata']['message'] ?? $step['message'] }}</div>
                                            @if (! empty($step['metadata']['trace']))
                                                <div class="mt-1"><strong>Trace:</strong></div>
                                                @foreach ($step['metadata']['trace'] as $frame)
                                                    <div>  {{ $frame }}</div>
                                                @endforeach
                                            @endif
                                        @else
                                            {{ $step['message'] }}
                                        @endif
                                    </div>
                                </details>
                            @elseif ($step['status'] === 'done' && ! empty($step['metadata']))
                                <details class="mt-1">
                                    <summary class="text-xs text-gray-500 cursor-pointer">details</summary>
                                    <div class="mt-1 bg-gray-50 border border-gray-200 rounded p-2 text-xs font-mono text-gray-700 whitespace-pre-wrap break-all">{{ json_encode($step['metadata'], JSON_PRETTY_PRINT) }}</div>
                                </details>
                            @endif
                        </div>
                    </div>
                    <div class="text-xs text-gray-500 whitespace-nowrap pt-1">
                        @if ($step['status'] === 'done')
                            {{ number_format(($step['duration_ms'] ?? 0) / 1000, 2) }} s
                        @elseif ($step['status'] === 'started' && $step['started_at'])
                            <span class="text-brand-primary">running… {{ $step['started_at']->diffForHumans() }}</span>
                        @elseif ($step['status'] === 'failed')
                            failed after {{ number_format(($step['duration_ms'] ?? 0) / 1000, 2) }} s
                        @else
                            <span class="text-gray-400">—</span>
                        @endif
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="flex justify-between mt-2 text-xs text-gray-500">
        <div>
            Pipeline: {{ $steps->where('status', 'done')->count() }} / {{ $steps->count() }} done
            @if ($currentStep) · running: <span class="font-mono">{{ $currentStep }}</span> @endif
        </div>
        <div>Elapsed: {{ number_format($totalElapsedMs / 1000, 1) }} s</div>
    </div>
</div>
