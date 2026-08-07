<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-white">Domains</h1>
            <p class="mt-1 text-sm text-gray-400">Manage all domains across tenants</p>
        </div>
        <a href="{{ route('superadmin.domains.create') }}"
            class="inline-flex items-center gap-2 rounded-lg bg-brand-primary px-4 py-2 text-sm font-semibold text-white transition hover:bg-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
            <i class="ph ph-plus text-base"></i>
            Add Domain
        </a>
    </div>

    @if (session()->has('message'))
        <div class="rounded-lg border border-emerald-800 bg-emerald-900/30 px-4 py-3 text-sm text-status-success">
            {{ session('message') }}
        </div>
    @endif
    @if (session()->has('error'))
        <div class="rounded-lg border border-red-800 bg-red-900/30 px-4 py-3 text-sm text-status-danger">
            {{ session('error') }}
        </div>
    @endif

    <div class="rounded-lg border border-gray-800 bg-gray-900">
        <div class="px-4 py-3">
            <input type="search" wire:model.live.debounce.300ms="search"
                placeholder="Search domains..."
                class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200 placeholder-gray-500 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary md:w-72">
        </div>

        <div class="overflow-x-auto border-t border-gray-800">
            <table class="min-w-full divide-y divide-gray-800 text-sm">
                <thead class="bg-gray-800/50 text-xs uppercase tracking-wide text-gray-500">
                    <tr>
                        <th class="px-4 py-3 text-left">Domain</th>
                        <th class="px-4 py-3 text-left">Tenant</th>
                        <th class="px-4 py-3 text-left">Primary</th>
                        <th class="px-4 py-3 text-left">Verified</th>
                        <th class="px-4 py-3 text-left">SSL</th>
                        <th class="px-4 py-3 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-800/50">
                    @forelse ($domains as $domain)
                        <tr class="transition hover:bg-gray-800/30">
                            <td class="px-4 py-3 font-mono text-gray-200">
                                {{ $domain->domain }}.{{ config('app.domain', 'fewaoms.com') }}
                            </td>
                            <td class="px-4 py-3">
                                @if ($domain->tenant)
                                    <a href="{{ route('superadmin.tenants.show', $domain->tenant) }}" class="text-brand-primary hover:text-brand-primary">
                                        {{ $domain->tenant->name }}
                                    </a>
                                @else
                                    <span class="text-gray-600">—</span>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                @if ($domain->is_primary)
                                    <span class="text-status-success"><i class="ph-fill ph-check-circle"></i></span>
                                @else
                                    <span class="text-gray-600">—</span>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                @if ($domain->is_verified)
                                    <span class="text-status-success"><i class="ph-fill ph-check-circle"></i></span>
                                @else
                                    <span class="text-status-warning"><i class="ph ph-clock"></i></span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-xs text-gray-400">{{ $domain->ssl_status ?? '—' }}</td>
                            <td class="px-4 py-3 text-right">
                                <div class="flex items-center justify-end gap-2">
                                    <a href="{{ route('superadmin.domains.edit', $domain) }}"
                                        class="rounded p-1 text-gray-400 transition hover:bg-gray-800 hover:text-white" title="Edit">
                                        <i class="ph ph-pencil-simple text-base"></i>
                                    </a>
                                    @unless ($domain->is_primary)
                                        <button wire:click="deleteDomain({{ $domain->id }})"
                                            wire:confirm="Delete domain '{{ $domain->domain }}'?"
                                            class="rounded p-1 text-gray-400 transition hover:bg-red-900/30 hover:text-status-danger" title="Delete">
                                            <i class="ph ph-trash text-base"></i>
                                        </button>
                                    @endunless
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-12 text-center">
                                <i class="ph ph-globe text-4xl text-gray-700"></i>
                                <p class="mt-2 text-sm text-gray-500">No domains found</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($domains->hasPages())
            <div class="border-t border-gray-800 px-4 py-3">
                {{ $domains->links() }}
            </div>
        @endif
    </div>
</div>
