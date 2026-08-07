<div class="space-y-6">
    {{-- Page header --}}
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-white">Subscription Plans</h1>
            <p class="mt-1 text-sm text-gray-400">Catalog of plans tenants can subscribe to</p>
        </div>
        <a href="{{ route('superadmin.plans.create') }}"
            class="inline-flex items-center gap-2 rounded-lg bg-brand-primary px-4 py-2 text-sm font-semibold text-white transition hover:bg-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
            <i class="ph ph-plus text-base"></i>
            Create Plan
        </a>
    </div>

    {{-- Flash messages --}}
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

    {{-- Filters + Table --}}
    <div class="rounded-lg border border-gray-800 bg-gray-900">
        <div class="flex flex-wrap items-center gap-3 px-4 py-3">
            <input type="search" wire:model.live.debounce.300ms="search"
                placeholder="Search by name or slug..."
                class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200 placeholder-gray-500 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary md:w-72">

            <select wire:model.live="status"
                class="rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                <option value="">All Plans</option>
                <option value="active">Active</option>
                <option value="inactive">Inactive</option>
            </select>
        </div>

        <div class="overflow-x-auto border-t border-gray-800">
            <table class="min-w-full divide-y divide-gray-800 text-sm">
                <thead class="bg-gray-800/50 text-xs uppercase tracking-wide text-gray-500">
                    <tr>
                        <th class="px-4 py-3 text-left">Plan</th>
                        <th class="px-4 py-3 text-left">Monthly</th>
                        <th class="px-4 py-3 text-left">Yearly</th>
                        <th class="px-4 py-3 text-left">Limits</th>
                        <th class="px-4 py-3 text-left">Subscribers</th>
                        <th class="px-4 py-3 text-left">Status</th>
                        <th class="px-4 py-3 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-800/50">
                    @forelse ($plans as $plan)
                        <tr class="transition hover:bg-gray-800/30">
                            <td class="px-4 py-3">
                                <a href="{{ route('superadmin.plans.edit', $plan) }}" class="font-medium text-white hover:text-brand-primary">
                                    {{ $plan->name }}
                                    @if ($plan->is_featured)
                                        <i class="ph-fill ph-star ml-1 text-xs text-status-warning" title="Featured"></i>
                                    @endif
                                </a>
                                <div class="text-xs text-gray-500">{{ $plan->slug }}</div>
                            </td>
                            <td class="px-4 py-3 text-gray-200">
                                {{ $plan->currency }} {{ number_format((float) $plan->price_monthly, 2) }}
                            </td>
                            <td class="px-4 py-3 text-gray-200">
                                @if ($plan->price_yearly)
                                    {{ $plan->currency }} {{ number_format((float) $plan->price_yearly, 2) }}
                                @else
                                    <span class="text-gray-600">—</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-xs text-gray-400">
                                <div>{{ $plan->max_members ? number_format($plan->max_members) . ' members' : 'Unlimited members' }}</div>
                                <div>{{ $plan->max_storage_gb ? $plan->max_storage_gb . ' GB' : 'Unlimited storage' }}</div>
                            </td>
                            <td class="px-4 py-3 text-gray-200">{{ $plan->subscriptions_count }}</td>
                            <td class="px-4 py-3">
                                @if ($plan->is_active)
                                    <span class="inline-flex items-center rounded-full border border-status-success bg-emerald-900/40 px-2 py-0.5 text-xs font-medium text-status-success">
                                        Active
                                    </span>
                                @else
                                    <span class="inline-flex items-center rounded-full border border-gray-700 bg-gray-800 px-2 py-0.5 text-xs font-medium text-gray-400">
                                        Inactive
                                    </span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right">
                                <div class="flex items-center justify-end gap-2">
                                    <a href="{{ route('superadmin.plans.edit', $plan) }}"
                                        class="rounded p-1 text-gray-400 transition hover:bg-gray-800 hover:text-white" title="Edit">
                                        <i class="ph ph-pencil-simple text-base"></i>
                                    </a>
                                    <button wire:click="toggleActive({{ $plan->id }})"
                                        class="rounded p-1 text-gray-400 transition hover:bg-gray-800 hover:text-white"
                                        title="{{ $plan->is_active ? 'Deactivate' : 'Activate' }}">
                                        <i class="ph {{ $plan->is_active ? 'ph-pause' : 'ph-play' }} text-base"></i>
                                    </button>
                                    <button wire:click="delete({{ $plan->id }})"
                                        wire:confirm="Delete plan '{{ $plan->name }}'? This cannot be undone."
                                        class="rounded p-1 text-gray-400 transition hover:bg-red-900/30 hover:text-status-danger" title="Delete">
                                        <i class="ph ph-trash text-base"></i>
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-4 py-12 text-center">
                                <i class="ph ph-tag text-4xl text-gray-700"></i>
                                <p class="mt-2 text-sm text-gray-500">No plans yet — create the first one.</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($plans->hasPages())
            <div class="border-t border-gray-800 px-4 py-3">
                {{ $plans->links() }}
            </div>
        @endif
    </div>
</div>
