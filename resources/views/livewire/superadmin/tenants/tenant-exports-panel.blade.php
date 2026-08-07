<div class="space-y-4">
    <div class="rounded-lg border border-gray-800 bg-gray-900 p-5">
        <h3 class="text-sm font-semibold text-white">Request a new export</h3>
        <p class="mt-1 text-xs text-gray-400">
            Generates a SQL dump and zips the tenant's storage folder. Bundles expire {{ \App\Services\Tenancy\TenantExportService::RETENTION_DAYS_ADHOC }} days after completion.
        </p>
        <div class="mt-3 flex items-end gap-3">
            <div class="flex-1">
                <label class="block text-xs text-gray-400" for="export-reason">Reason (optional)</label>
                <input id="export-reason" type="text" wire:model="reason"
                    placeholder="e.g. customer request"
                    class="mt-1 w-full rounded border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-100 focus:border-brand-primary focus:outline-none" />
            </div>
            <button wire:click="requestExport"
                class="inline-flex items-center gap-2 rounded-lg bg-brand-primary px-4 py-2 text-sm font-medium text-white transition hover:bg-brand-primary">
                <i class="ph ph-package text-base"></i> Queue export
            </button>
        </div>
    </div>

    @if (session()->has('message'))
        <div class="rounded-lg border border-emerald-800 bg-emerald-900/30 px-4 py-3 text-sm text-status-success">
            {{ session('message') }}
        </div>
    @endif

    <div class="overflow-x-auto rounded-lg border border-gray-800 bg-gray-900">
        <table class="min-w-full divide-y divide-gray-800 text-sm">
            <thead class="bg-gray-950 text-xs uppercase tracking-wide text-gray-400">
                <tr>
                    <th class="px-4 py-2 text-left">#</th>
                    <th class="px-4 py-2 text-left">Status</th>
                    <th class="px-4 py-2 text-left">Requested</th>
                    <th class="px-4 py-2 text-left">Size</th>
                    <th class="px-4 py-2 text-left">Expires</th>
                    <th class="px-4 py-2 text-left">Reason</th>
                    <th class="px-4 py-2 text-right">Action</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-800 text-gray-300">
                @forelse ($exports as $export)
                    <tr>
                        <td class="px-4 py-2 font-mono text-xs">#{{ $export->id }}</td>
                        <td class="px-4 py-2">
                            @php
                                $tone = match ($export->status) {
                                    'completed' => 'bg-emerald-900/40 text-status-success border-status-success',
                                    'failed' => 'bg-red-900/40 text-status-danger border-status-danger',
                                    'running' => 'bg-blue-900/40 text-blue-300 border-brand-primary',
                                    default => 'bg-gray-800 text-gray-300 border-gray-700',
                                };
                            @endphp
                            <span class="inline-flex items-center rounded-full border px-2 py-0.5 text-xs {{ $tone }}">
                                {{ ucfirst($export->status) }}
                            </span>
                            @if ($export->status === 'failed' && $export->error_message)
                                <div class="mt-1 max-w-xs truncate text-xs text-status-danger" title="{{ $export->error_message }}">
                                    {{ $export->error_message }}
                                </div>
                            @endif
                        </td>
                        <td class="px-4 py-2 text-xs text-gray-400">{{ $export->created_at?->diffForHumans() }}</td>
                        <td class="px-4 py-2 text-xs">{{ $export->sizeMb() !== null ? $export->sizeMb() . ' MB' : '—' }}</td>
                        <td class="px-4 py-2 text-xs text-gray-400">
                            {{ $export->expires_at?->format('M d, Y H:i') ?? '—' }}
                        </td>
                        <td class="px-4 py-2 text-xs text-gray-400">{{ $export->reason ?? '—' }}</td>
                        <td class="px-4 py-2 text-right">
                            @if ($export->isDownloadable())
                                <a href="{{ $this->downloadUrl($export) }}"
                                    class="inline-flex items-center gap-1.5 rounded bg-status-success px-2.5 py-1 text-xs font-medium text-white hover:bg-status-success">
                                    <i class="ph ph-download-simple"></i> Download
                                </a>
                            @elseif ($export->isCompleted() && $export->isExpired())
                                <span class="text-xs text-gray-500">Expired</span>
                            @elseif ($export->status === 'pending' || $export->status === 'running')
                                <span class="text-xs text-brand-primary">In progress…</span>
                            @else
                                <span class="text-xs text-gray-500">—</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="px-4 py-6 text-center text-xs text-gray-500">No exports yet.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
