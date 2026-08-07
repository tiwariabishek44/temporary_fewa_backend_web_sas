<div class="space-y-8">
    <div>
        <h1 class="text-2xl font-bold text-white">Dashboard</h1>
        <p class="mt-1 text-sm text-gray-400">Welcome back, {{ auth('superadmin')->user()->name }}</p>
    </div>

    {{-- Stats Cards --}}
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <div class="rounded-lg border border-gray-800 bg-gray-900 p-5">
            <div class="flex items-center gap-3">
                <span class="flex h-10 w-10 items-center justify-center rounded-lg bg-brand-primary/15">
                    <i class="ph ph-buildings text-xl text-brand-primary"></i>
                </span>
                <div>
                    <p class="text-xs font-medium uppercase tracking-wide text-gray-500">Tenants</p>
                    <p class="text-2xl font-bold text-white">{{ number_format($stats['tenants']) }}</p>
                </div>
            </div>
            <div class="mt-3 flex items-center gap-3 text-xs text-gray-500">
                <span class="text-status-success">{{ $stats['active_tenants'] }} active</span>
                <span>&middot;</span>
                <span class="text-status-warning">{{ $stats['trial_tenants'] }} trial</span>
                @if ($stats['suspended_tenants'] > 0)
                    <span>&middot;</span>
                    <span class="text-status-danger">{{ $stats['suspended_tenants'] }} suspended</span>
                @endif
            </div>
        </div>

        <div class="rounded-lg border border-gray-800 bg-gray-900 p-5">
            <div class="flex items-center gap-3">
                <span class="flex h-10 w-10 items-center justify-center rounded-lg bg-status-success/15">
                    <i class="ph ph-users text-xl text-status-success"></i>
                </span>
                <div>
                    <p class="text-xs font-medium uppercase tracking-wide text-gray-500">Total Members</p>
                    <p class="text-2xl font-bold text-white">{{ number_format($stats['total_members']) }}</p>
                </div>
            </div>
            <p class="mt-3 text-xs text-gray-500">Across all active tenants</p>
        </div>

        <div class="rounded-lg border border-gray-800 bg-gray-900 p-5">
            <div class="flex items-center gap-3">
                <span class="flex h-10 w-10 items-center justify-center rounded-lg bg-status-warning/15">
                    <i class="ph ph-chart-line-up text-xl text-status-warning"></i>
                </span>
                <div>
                    <p class="text-xs font-medium uppercase tracking-wide text-gray-500">MRR</p>
                    <p class="text-2xl font-bold text-white">—</p>
                </div>
            </div>
            <p class="mt-3 text-xs text-gray-500">Billing enabled in Phase 4</p>
        </div>

        <div class="rounded-lg border border-gray-800 bg-gray-900 p-5">
            <div class="flex items-center gap-3">
                <span class="flex h-10 w-10 items-center justify-center rounded-lg bg-purple-600/15">
                    <i class="ph ph-globe text-xl text-purple-400"></i>
                </span>
                <div>
                    <p class="text-xs font-medium uppercase tracking-wide text-gray-500">Domains</p>
                    <p class="text-2xl font-bold text-white">{{ number_format($stats['domains']) }}</p>
                </div>
            </div>
            <p class="mt-3 text-xs text-gray-500">Across all tenants</p>
        </div>
    </div>

    {{-- Recent Tenants --}}
    <div class="rounded-lg border border-gray-800 bg-gray-900">
        <div class="flex items-center justify-between px-4 py-3">
            <h2 class="text-sm font-semibold text-white">Recent Tenants</h2>
            <a href="{{ route('superadmin.tenants.index') }}" class="text-xs text-brand-primary hover:text-brand-primary">View all</a>
        </div>
        <div class="overflow-x-auto border-t border-gray-800">
            <table class="min-w-full divide-y divide-gray-800 text-sm">
                <thead class="bg-gray-800/50 text-xs uppercase tracking-wide text-gray-500">
                    <tr>
                        <th class="px-4 py-2 text-left">Organization</th>
                        <th class="px-4 py-2 text-left">Domain</th>
                        <th class="px-4 py-2 text-left">Status</th>
                        <th class="px-4 py-2 text-left">Created</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-800/50">
                    @forelse ($recentTenants as $tenant)
                        <tr class="transition hover:bg-gray-800/30">
                            <td class="px-4 py-2.5">
                                <a href="{{ route('superadmin.tenants.show', $tenant) }}" class="font-medium text-white hover:text-brand-primary">
                                    {{ $tenant->name }}
                                </a>
                            </td>
                            <td class="px-4 py-2.5 font-mono text-xs text-gray-400">
                                {{ $tenant->domains->first()?->domain }}.{{ config('app.domain', 'fewaoms.com') }}
                            </td>
                            <td class="px-4 py-2.5">
                                @php
                                    $sc = [
                                        'active' => 'text-status-success',
                                        'trial' => 'text-status-warning',
                                        'suspended' => 'text-status-danger',
                                        'pending_deletion' => 'text-gray-500',
                                    ];
                                @endphp
                                <span class="text-xs font-medium {{ $sc[$tenant->status] ?? 'text-gray-500' }}">
                                    {{ ucfirst(str_replace('_', ' ', $tenant->status)) }}
                                </span>
                            </td>
                            <td class="px-4 py-2.5 text-xs text-gray-500">{{ $tenant->created_at->diffForHumans() }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="px-4 py-8 text-center text-gray-500">No tenants yet</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Quick Actions --}}
    <div class="grid gap-4 sm:grid-cols-3">
        <a href="{{ route('superadmin.tenants.create') }}"
            class="flex items-center gap-3 rounded-lg border border-gray-800 bg-gray-900 p-4 transition hover:border-brand-primary/40 hover:bg-gray-800/50">
            <span class="flex h-10 w-10 items-center justify-center rounded-lg bg-brand-primary/15">
                <i class="ph ph-plus text-xl text-brand-primary"></i>
            </span>
            <div>
                <p class="text-sm font-medium text-white">Create Tenant</p>
                <p class="text-xs text-gray-500">Provision a new organization</p>
            </div>
        </a>
        <a href="{{ route('superadmin.domains.index') }}"
            class="flex items-center gap-3 rounded-lg border border-gray-800 bg-gray-900 p-4 transition hover:border-brand-primary/40 hover:bg-gray-800/50">
            <span class="flex h-10 w-10 items-center justify-center rounded-lg bg-purple-600/15">
                <i class="ph ph-globe text-xl text-purple-400"></i>
            </span>
            <div>
                <p class="text-sm font-medium text-white">Manage Domains</p>
                <p class="text-xs text-gray-500">Configure tenant domains</p>
            </div>
        </a>
        <a href="{{ route('superadmin.users.index') }}"
            class="flex items-center gap-3 rounded-lg border border-gray-800 bg-gray-900 p-4 transition hover:border-brand-primary/40 hover:bg-gray-800/50">
            <span class="flex h-10 w-10 items-center justify-center rounded-lg bg-status-success/15">
                <i class="ph ph-users-three text-xl text-status-success"></i>
            </span>
            <div>
                <p class="text-sm font-medium text-white">Superadmin Users</p>
                <p class="text-xs text-gray-500">Manage admin accounts</p>
            </div>
        </a>
    </div>
</div>
