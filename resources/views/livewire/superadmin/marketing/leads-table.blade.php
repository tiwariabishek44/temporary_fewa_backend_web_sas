<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-white">Marketing Leads</h1>
            <p class="mt-1 text-sm text-gray-400">Inbound contact-form submissions from the public site.</p>
        </div>
    </div>

    @if (session()->has('message'))
        <div class="rounded-lg border border-emerald-800 bg-emerald-900/30 px-4 py-3 text-sm text-status-success">
            {{ session('message') }}
        </div>
    @endif

    <div class="rounded-lg border border-gray-800 bg-gray-900">
        <div class="flex flex-wrap items-center gap-3 px-4 py-3">
            <input type="search" wire:model.live.debounce.300ms="search" placeholder="Search name, email, organization…"
                class="flex-1 min-w-[200px] rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200">
            <select wire:model.live="status"
                class="rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200">
                <option value="">All statuses</option>
                @foreach($statuses as $key => $label)
                    <option value="{{ $key }}">{{ $label }}</option>
                @endforeach
            </select>
        </div>

        <table class="w-full text-left text-sm">
            <thead class="bg-gray-800/50 text-xs uppercase tracking-wider text-gray-400">
                <tr>
                    <th class="px-4 py-3">Received</th>
                    <th class="px-4 py-3">Name / Email</th>
                    <th class="px-4 py-3">Message</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3 text-right">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-800">
                @forelse($leads as $lead)
                    <tr class="text-gray-300">
                        <td class="px-4 py-3 text-xs text-gray-500">{{ $lead->created_at->diffForHumans() }}</td>
                        <td class="px-4 py-3">
                            <div class="font-medium text-white">{{ $lead->name }}</div>
                            <div class="text-xs text-gray-500">{{ $lead->email }}</div>
                            @if($lead->organization)<div class="text-xs text-gray-500">{{ $lead->organization }}</div>@endif
                        </td>
                        <td class="px-4 py-3 text-gray-400 max-w-md">{{ \Illuminate\Support\Str::limit($lead->message ?? '', 150) }}</td>
                        <td class="px-4 py-3">
                            <span class="rounded px-2 py-0.5 text-xs
                                {{ $lead->status === 'new' ? 'bg-blue-900/40 text-blue-300' : '' }}
                                {{ $lead->status === 'contacted' ? 'bg-yellow-900/40 text-status-warning' : '' }}
                                {{ $lead->status === 'converted' ? 'bg-emerald-900/40 text-status-success' : '' }}
                                {{ $lead->status === 'dismissed' ? 'bg-gray-700 text-gray-400' : '' }}">
                                {{ $statuses[$lead->status] ?? $lead->status }}
                            </span>
                        </td>
                        <td class="px-4 py-3 text-right">
                            @if($lead->status === 'new')
                                <button wire:click="setStatus({{ $lead->id }}, 'contacted')" class="text-status-warning hover:text-status-warning">Mark contacted</button>
                            @elseif($lead->status === 'contacted')
                                <button wire:click="setStatus({{ $lead->id }}, 'converted')" class="text-status-success hover:text-status-success">Mark converted</button>
                            @endif
                            @if($lead->status !== 'dismissed')
                                <button wire:click="setStatus({{ $lead->id }}, 'dismissed')" class="ml-3 text-gray-400 hover:text-gray-300">Dismiss</button>
                            @endif
                            <button wire:click="delete({{ $lead->id }})" wire:confirm="Delete lead?" class="ml-3 text-status-danger hover:text-status-danger">Delete</button>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-4 py-12 text-center text-gray-500">No leads yet.</td></tr>
                @endforelse
            </tbody>
        </table>

        <div class="border-t border-gray-800 px-4 py-3">{{ $leads->links() }}</div>
    </div>
</div>
