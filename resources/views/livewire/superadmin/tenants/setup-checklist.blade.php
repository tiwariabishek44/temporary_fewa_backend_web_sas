<div class="rounded border p-4">
    <h3 class="font-semibold">Setup checklist</h3>
    <p class="text-sm text-gray-600">Tenant goes live only when all items are green.</p>
    <ul class="mt-3 space-y-1">
        @foreach ($items as $key => $ok)
            <li class="flex items-center gap-2 text-sm">
                <span @class([
                    'size-2 rounded-full',
                    'bg-status-success' => $ok,
                    'bg-status-danger' => ! $ok,
                ])></span>
                <code class="text-xs">{{ $key }}</code>
                <span class="ml-auto text-xs text-gray-500">{{ $ok ? 'ok' : 'missing' }}</span>
            </li>
        @endforeach
    </ul>
    @if (! $complete)
        <div class="mt-3 text-status-warning text-sm">Status: <strong>provisioning</strong> until all items complete.</div>
    @else
        <div class="mt-3 text-status-success text-sm">Status: <strong>active</strong> — ready to use.</div>
    @endif
</div>
