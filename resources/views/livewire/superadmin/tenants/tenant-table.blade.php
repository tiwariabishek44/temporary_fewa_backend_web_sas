<div class="space-y-6">
    {{-- Page header --}}
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-white">Tenants</h1>
            <p class="mt-1 text-sm text-gray-400">Manage all organizations on the platform</p>
        </div>
        <a href="{{ route('superadmin.tenants.create') }}"
            class="inline-flex items-center gap-2 rounded-lg bg-brand-primary px-4 py-2 text-sm font-semibold text-white transition hover:bg-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
            <i class="ph ph-plus text-base"></i>
            Create Tenant
        </a>
    </div>

    {{-- Flash message --}}
    @if (session()->has('message'))
        <div class="rounded-lg border border-emerald-800 bg-emerald-900/30 px-4 py-3 text-sm text-status-success">
            {{ session('message') }}
        </div>
    @endif

    {{-- Filters --}}
    <div class="rounded-lg border border-gray-800 bg-gray-900">
        <div class="flex flex-wrap items-center gap-3 px-4 py-3">
            <input type="search" wire:model.live.debounce.300ms="search"
                placeholder="Search by name, slug, or email..."
                class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200 placeholder-gray-500 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary md:w-72">

            <select wire:model.live="status"
                class="rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                <option value="">All Statuses</option>
                <option value="active">Active</option>
                <option value="trial">Trial</option>
                <option value="suspended">Suspended</option>
                <option value="pending_deletion">Pending Deletion</option>
            </select>
        </div>

        {{-- Table --}}
        <div class="overflow-x-auto border-t border-gray-800">
            <table class="min-w-full divide-y divide-gray-800 text-sm">
                <thead class="bg-gray-800/50 text-xs uppercase tracking-wide text-gray-500">
                    <tr>
                        <th class="px-4 py-3 text-left">Organization</th>
                        <th class="px-4 py-3 text-left">Sector</th>
                        <th class="px-4 py-3 text-left">Domain</th>
                        <th class="px-4 py-3 text-left">Admin</th>
                        <th class="px-4 py-3 text-left">Status</th>
                        <th class="px-4 py-3 text-left">Modules</th>
                        <th class="px-4 py-3 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-800/50">
                    @forelse ($tenants as $tenant)
                        <tr class="transition hover:bg-gray-800/30">
                            <td class="px-4 py-3">
                                <a href="{{ route('superadmin.tenants.show', $tenant) }}" class="font-medium text-white hover:text-brand-primary">
                                    {{ $tenant->name }}
                                </a>
                                <div class="text-xs text-gray-500">{{ $tenant->slug }}</div>
                            </td>
                            <td class="px-4 py-3">
                                @if ($tenant->sector)
                                    <span class="inline-flex items-center gap-1.5 rounded-full border border-gray-700 bg-gray-800/60 px-2 py-0.5 text-xs font-medium text-gray-300">
                                        @if ($tenant->sector->icon)
                                            <i class="ph ph-{{ $tenant->sector->icon }} text-xs"></i>
                                        @endif
                                        {{ $tenant->sector->name }}
                                    </span>
                                @else
                                    <span class="text-xs text-gray-600">—</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-gray-300">
                                @if ($tenant->domains->isNotEmpty())
                                    <span class="text-xs">{{ $tenant->domains->first()->domain }}.{{ config('app.domain', 'fewaoms.com') }}</span>
                                @else
                                    <span class="text-xs text-gray-600">No domain</span>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                <div class="text-gray-300">{{ $tenant->admin_name }}</div>
                                <div class="text-xs text-gray-500">{{ $tenant->admin_email }}</div>
                            </td>
                            <td class="px-4 py-3">
                                @php
                                    $statusColors = [
                                        'active' => 'bg-emerald-900/40 text-status-success border-status-success',
                                        'trial' => 'bg-amber-900/40 text-status-warning border-status-warning',
                                        'suspended' => 'bg-red-900/40 text-status-danger border-status-danger',
                                        'pending_deletion' => 'bg-gray-800 text-gray-400 border-gray-700',
                                    ];
                                @endphp
                                <span class="inline-flex items-center rounded-full border px-2 py-0.5 text-xs font-medium {{ $statusColors[$tenant->status] ?? 'bg-gray-800 text-gray-400 border-gray-700' }}">
                                    {{ ucfirst(str_replace('_', ' ', $tenant->status)) }}
                                </span>
                            </td>
                            <td class="px-4 py-3">
                                @php($installed = (int) ($installedCounts[$tenant->id] ?? 0))
                                <a href="{{ route('superadmin.tenants.show', $tenant) }}?tab=modules"
                                    class="inline-flex items-center gap-1 rounded-md border border-gray-700 bg-gray-800/60 px-2 py-0.5 text-xs font-medium text-gray-300 hover:border-brand-primary hover:text-brand-primary"
                                    title="Installed modules">
                                    <i class="ph ph-puzzle-piece text-xs"></i>
                                    {{ $installed }} {{ Str::plural('module', $installed) }}
                                </a>
                            </td>
                            <td class="px-4 py-3 text-right">
                                <div class="flex items-center justify-end gap-2">
                                    @if ($tenant->isSystem())
                                        <span data-tenant-id="{{ $tenant->id }}" data-system-badge
                                              class="inline-flex items-center gap-1 rounded-full border border-status-warning bg-amber-900/30 px-2 py-0.5 text-xs font-medium text-status-warning"
                                              title="System tenant — managed by platform, cannot be suspended or deleted from admin">
                                            <i class="ph ph-lock-key text-xs"></i>
                                            System
                                        </span>
                                        <a href="{{ route('superadmin.tenants.show', $tenant) }}"
                                            class="rounded p-1 text-gray-400 transition hover:bg-gray-800 hover:text-white" title="View">
                                            <i class="ph ph-eye text-base"></i>
                                        </a>
                                    @else
                                        <a href="{{ route('superadmin.tenants.show', $tenant) }}"
                                            class="rounded p-1 text-gray-400 transition hover:bg-gray-800 hover:text-white" title="View">
                                            <i class="ph ph-eye text-base"></i>
                                        </a>
                                        <a href="{{ route('superadmin.tenants.edit', $tenant) }}"
                                            class="rounded p-1 text-gray-400 transition hover:bg-gray-800 hover:text-white" title="Edit">
                                            <i class="ph ph-pencil-simple text-base"></i>
                                        </a>
                                        @if ($tenant->isActive() || $tenant->isTrial())
                                            <form method="POST" action="{{ route('superadmin.tenants.impersonate', $tenant) }}" class="inline"
                                                onsubmit="return confirm('Open an impersonation session as the primary admin of {{ addslashes($tenant->name) }}? This action will be logged.');">
                                                @csrf
                                                <button type="submit" data-tenant-id="{{ $tenant->id }}" data-action="impersonate"
                                                    class="rounded p-1 text-gray-400 transition hover:bg-status-warning/10 hover:text-status-warning" title="Impersonate">
                                                    <i class="ph ph-user-switch text-base"></i>
                                                </button>
                                            </form>
                                        @endif
                                        @if ($tenant->isActive())
                                            <button wire:click="suspend('{{ $tenant->id }}')"
                                                wire:confirm="Are you sure you want to suspend '{{ $tenant->name }}'?"
                                                data-tenant-id="{{ $tenant->id }}" data-action="suspend"
                                                class="rounded p-1 text-gray-400 transition hover:bg-red-900/30 hover:text-status-danger" title="Suspend">
                                                <i class="ph ph-pause text-base"></i>
                                            </button>
                                        @elseif ($tenant->isSuspended())
                                            <button wire:click="reactivate('{{ $tenant->id }}')"
                                                class="rounded p-1 text-gray-400 transition hover:bg-emerald-900/30 hover:text-status-success" title="Reactivate">
                                                <i class="ph ph-play text-base"></i>
                                            </button>
                                        @endif
                                        @if (! $tenant->isPendingDeletion())
                                            <button wire:click="requestDeletion('{{ $tenant->id }}')"
                                                wire:confirm="This will schedule '{{ $tenant->name }}' for deletion in 30 days. Continue?"
                                                data-tenant-id="{{ $tenant->id }}" data-action="delete"
                                                class="rounded p-1 text-gray-400 transition hover:bg-red-900/30 hover:text-status-danger" title="Delete">
                                                <i class="ph ph-trash text-base"></i>
                                            </button>
                                        @else
                                            <button wire:click="cancelDeletion('{{ $tenant->id }}')"
                                                class="rounded p-1 text-gray-400 transition hover:bg-emerald-900/30 hover:text-status-success" title="Cancel Deletion">
                                                <i class="ph ph-arrow-counter-clockwise text-base"></i>
                                            </button>
                                        @endif
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-4 py-12 text-center">
                                <i class="ph ph-buildings text-4xl text-gray-700"></i>
                                <p class="mt-2 text-sm text-gray-500">No tenants found</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{-- Pagination --}}
        @if ($tenants->hasPages())
            <div class="border-t border-gray-800 px-4 py-3">
                {{ $tenants->links() }}
            </div>
        @endif
    </div>
</div>
