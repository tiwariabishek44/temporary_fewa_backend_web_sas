<div class="space-y-6">
    {{-- Page header --}}
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div class="flex items-center gap-4">
            <a href="{{ route('superadmin.tenants.index') }}"
                class="rounded-lg p-2 text-gray-400 transition hover:bg-gray-800 hover:text-white">
                <i class="ph ph-arrow-left text-lg"></i>
            </a>
            <div>
                <h1 class="text-2xl font-bold text-white">{{ $tenant->name }}</h1>
                <p class="mt-1 text-sm text-gray-400">{{ $tenant->slug }}.{{ config('app.domain', 'fewaoms.com') }}</p>
            </div>
        </div>
        <div class="flex items-center gap-2">
            @php
                $statusColors = [
                    'active' => 'bg-emerald-900/40 text-status-success border-status-success',
                    'trial' => 'bg-amber-900/40 text-status-warning border-status-warning',
                    'suspended' => 'bg-red-900/40 text-status-danger border-status-danger',
                    'pending_deletion' => 'bg-gray-800 text-gray-400 border-gray-700',
                ];
            @endphp
            <span class="inline-flex items-center rounded-full border px-3 py-1 text-xs font-medium {{ $statusColors[$tenant->status] ?? '' }}">
                {{ ucfirst(str_replace('_', ' ', $tenant->status)) }}
            </span>
            @if ($tenant->isSystem())
                <span class="inline-flex items-center gap-1 rounded-full border border-status-warning bg-amber-900/30 px-3 py-1 text-xs font-medium text-status-warning"
                      title="System tenant — managed by platform, cannot be suspended or deleted from admin">
                    <i class="ph ph-lock-key text-xs"></i>
                    System
                </span>
            @endif
            <a href="{{ route('superadmin.tenants.edit', $tenant) }}"
                class="inline-flex items-center gap-2 rounded-lg border border-gray-700 px-3 py-1.5 text-sm font-medium text-gray-300 transition hover:bg-gray-800">
                <i class="ph ph-pencil-simple text-base"></i> Edit
            </a>
            @if (! $tenant->isSystem() && ($tenant->isActive() || $tenant->isTrial()))
                <form method="POST" action="{{ route('superadmin.tenants.impersonate', $tenant) }}"
                    onsubmit="return confirm('Open an impersonation session as the primary admin of {{ addslashes($tenant->name) }}? This action will be logged.');">
                    @csrf
                    <button type="submit"
                        class="inline-flex items-center gap-2 rounded-lg border border-status-warning bg-status-warning/10 px-3 py-1.5 text-sm font-medium text-status-warning transition hover:bg-status-warning/20">
                        <i class="ph ph-user-switch text-base"></i> Impersonate
                    </button>
                </form>
            @endif
            @if (! $tenant->isSystem())
                @if ($tenant->isActive())
                    <button wire:click="suspend" wire:confirm="Suspend '{{ $tenant->name }}'?"
                        class="inline-flex items-center gap-2 rounded-lg border border-red-800 px-3 py-1.5 text-sm font-medium text-status-danger transition hover:bg-red-900/30">
                        <i class="ph ph-pause text-base"></i> Suspend
                    </button>
                @elseif ($tenant->isSuspended())
                    <button wire:click="reactivate"
                        class="inline-flex items-center gap-2 rounded-lg border border-emerald-800 px-3 py-1.5 text-sm font-medium text-status-success transition hover:bg-emerald-900/30">
                        <i class="ph ph-play text-base"></i> Reactivate
                    </button>
                @endif
            @endif
        </div>
    </div>

    {{-- Flash message --}}
    @if (session()->has('message'))
        <div class="rounded-lg border border-emerald-800 bg-emerald-900/30 px-4 py-3 text-sm text-status-success">
            {{ session('message') }}
        </div>
    @endif

    {{-- Tab Navigation --}}
    <div class="border-b border-gray-800">
        <nav class="flex gap-6">
            @foreach (['overview' => 'Overview', 'subscription' => 'Subscription', 'modules' => 'Modules', 'mobile-ui' => 'Mobile UI', 'app-layout' => 'App Layout', 'theme' => 'Theme', 'colors' => 'Colors', 'id-card' => 'ID Card', 'menu' => 'Menu', 'domains' => 'Domains', 'secrets' => 'Secrets', 'exports' => 'Exports', 'settings' => 'Settings', 'legal' => 'Legal', 'pages' => 'Pages', 'member-types' => 'Member Types'] as $tab => $label)
                <button wire:click="switchTab('{{ $tab }}')"
                    class="border-b-2 px-1 pb-3 text-sm font-medium transition {{ $activeTab === $tab ? 'border-brand-primary text-white' : 'border-transparent text-gray-400 hover:text-gray-200' }}">
                    {{ $label }}
                </button>
            @endforeach
        </nav>
    </div>

    {{-- Tab Content --}}
    @if ($activeTab === 'overview')
        {{-- Stats Cards --}}
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
            <div class="rounded-lg border border-gray-800 bg-gray-900 p-5">
                <div class="flex items-center gap-3">
                    <span class="flex h-10 w-10 items-center justify-center rounded-lg bg-brand-primary/15">
                        <i class="ph ph-users text-xl text-brand-primary"></i>
                    </span>
                    <div>
                        <p class="text-xs font-medium uppercase tracking-wide text-gray-500">Members</p>
                        <p class="text-2xl font-bold text-white">{{ number_format($stats['members']) }}</p>
                    </div>
                </div>
            </div>
            <div class="rounded-lg border border-gray-800 bg-gray-900 p-5">
                <div class="flex items-center gap-3">
                    <span class="flex h-10 w-10 items-center justify-center rounded-lg bg-status-success/15">
                        <i class="ph ph-user-circle-gear text-xl text-status-success"></i>
                    </span>
                    <div>
                        <p class="text-xs font-medium uppercase tracking-wide text-gray-500">Admins</p>
                        <p class="text-2xl font-bold text-white">{{ number_format($stats['admins']) }}</p>
                    </div>
                </div>
            </div>
            <div class="rounded-lg border border-gray-800 bg-gray-900 p-5">
                <div class="flex items-center gap-3">
                    <span class="flex h-10 w-10 items-center justify-center rounded-lg bg-status-warning/15">
                        <i class="ph ph-hard-drives text-xl text-status-warning"></i>
                    </span>
                    <div>
                        <p class="text-xs font-medium uppercase tracking-wide text-gray-500">Storage</p>
                        <p class="text-2xl font-bold text-white">{{ $stats['storage_mb'] }} MB</p>
                    </div>
                </div>
            </div>
        </div>

        {{-- Details Grid --}}
        <div class="grid gap-6 lg:grid-cols-2">
            <div class="rounded-lg border border-gray-800 bg-gray-900 p-6">
                <h3 class="mb-4 text-sm font-semibold uppercase tracking-wide text-gray-400">Organization Info</h3>
                <dl class="space-y-3 text-sm">
                    <div class="flex justify-between">
                        <dt class="text-gray-500">Name</dt>
                        <dd class="text-gray-200">{{ $tenant->name }}</dd>
                    </div>
                    <div class="flex justify-between">
                        <dt class="text-gray-500">Slug</dt>
                        <dd class="font-mono text-gray-200">{{ $tenant->slug }}</dd>
                    </div>
                    <div class="flex justify-between">
                        <dt class="text-gray-500">Database</dt>
                        <dd class="font-mono text-gray-200">{{ $tenant->tenancy_db_name ?? 'tenant' . $tenant->id }}</dd>
                    </div>
                    <div class="flex justify-between">
                        <dt class="text-gray-500">Created</dt>
                        <dd class="text-gray-200">{{ $tenant->created_at->format('M d, Y H:i') }}</dd>
                    </div>
                    @if ($tenant->trial_ends_at)
                        <div class="flex justify-between">
                            <dt class="text-gray-500">Trial Ends</dt>
                            <dd class="text-gray-200">{{ $tenant->trial_ends_at->format('M d, Y') }}</dd>
                        </div>
                    @endif
                    @if ($tenant->suspended_at)
                        <div class="flex justify-between">
                            <dt class="text-gray-500">Suspended At</dt>
                            <dd class="text-status-danger">{{ $tenant->suspended_at->format('M d, Y H:i') }}</dd>
                        </div>
                        <div class="flex justify-between">
                            <dt class="text-gray-500">Reason</dt>
                            <dd class="text-status-danger">{{ $tenant->suspended_reason }}</dd>
                        </div>
                    @endif
                    @if ($tenant->deletion_scheduled_at)
                        <div class="flex justify-between">
                            <dt class="text-gray-500">Deletion Scheduled</dt>
                            <dd class="text-status-danger">{{ $tenant->deletion_scheduled_at->format('M d, Y') }}</dd>
                        </div>
                    @endif
                </dl>
            </div>

            <div class="rounded-lg border border-gray-800 bg-gray-900 p-6">
                <h3 class="mb-4 text-sm font-semibold uppercase tracking-wide text-gray-400">Admin Contact</h3>
                <dl class="space-y-3 text-sm">
                    <div class="flex justify-between">
                        <dt class="text-gray-500">Name</dt>
                        <dd class="text-gray-200">{{ $tenant->admin_name ?? '—' }}</dd>
                    </div>
                    <div class="flex justify-between">
                        <dt class="text-gray-500">Email</dt>
                        <dd class="text-gray-200">{{ $tenant->admin_email ?? '—' }}</dd>
                    </div>
                </dl>

            </div>
        </div>

        <p class="text-xs text-gray-500">
            Tip: tenant deletion lives under the <button type="button" wire:click="switchTab('settings')" class="text-brand-primary underline hover:text-brand-primary">Settings</button> tab.
        </p>
    @endif

    @if ($activeTab === 'subscription')
        {{-- Active subscription summary --}}
        @if ($activeSubscription)
            <div class="rounded-lg border border-gray-800 bg-gray-900 p-6">
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <h3 class="text-sm font-semibold uppercase tracking-wide text-gray-400">Active Plan</h3>
                        <p class="mt-2 text-2xl font-bold text-white">{{ $activeSubscription->plan->name }}</p>
                        <p class="text-xs text-gray-500">{{ $activeSubscription->plan->slug }}</p>
                    </div>
                    <div class="text-right">
                        <p class="text-2xl font-bold text-brand-primary">
                            {{ $activeSubscription->plan->currency }}
                            {{ number_format($activeSubscription->plan->priceFor($activeSubscription->billing_cycle), 2) }}
                        </p>
                        <p class="text-xs text-gray-500">
                            per {{ $activeSubscription->billing_cycle === 'yearly' ? 'year' : 'month' }}
                        </p>
                    </div>
                </div>

                <dl class="mt-6 grid grid-cols-2 gap-4 text-sm md:grid-cols-4">
                    <div>
                        <dt class="text-xs uppercase tracking-wide text-gray-500">Status</dt>
                        <dd class="mt-1 text-gray-200">
                            <span class="inline-flex items-center rounded-full border border-status-success bg-emerald-900/40 px-2 py-0.5 text-xs font-medium text-status-success">
                                {{ ucfirst($activeSubscription->status) }}
                            </span>
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs uppercase tracking-wide text-gray-500">Cycle</dt>
                        <dd class="mt-1 text-gray-200 capitalize">{{ $activeSubscription->billing_cycle }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs uppercase tracking-wide text-gray-500">Period Start</dt>
                        <dd class="mt-1 text-gray-200">{{ $activeSubscription->current_period_start?->format('M d, Y') }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs uppercase tracking-wide text-gray-500">Period End</dt>
                        <dd class="mt-1 text-gray-200">{{ $activeSubscription->current_period_end?->format('M d, Y') }}</dd>
                    </div>
                </dl>

                <div class="mt-6 flex justify-end">
                    <button wire:click="cancelSubscription({{ $activeSubscription->id }})"
                        wire:confirm="Cancel this subscription? The tenant will lose plan-based module access."
                        class="inline-flex items-center gap-2 rounded-lg border border-red-800 px-3 py-1.5 text-sm font-medium text-status-danger transition hover:bg-red-900/30">
                        <i class="ph ph-x-circle text-base"></i> Cancel Subscription
                    </button>
                </div>
            </div>

            <div class="rounded-lg border border-gray-800 bg-gray-900 p-6">
                <h3 class="mb-4 text-sm font-semibold uppercase tracking-wide text-gray-400">Change Plan</h3>
                <div class="grid gap-4 md:grid-cols-3">
                    <div class="space-y-1 md:col-span-2">
                        <label class="text-sm font-medium text-gray-300">New Plan</label>
                        <select wire:model="selectedPlanId"
                            class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                            <option value="">Select a plan...</option>
                            @foreach ($availablePlans as $plan)
                                <option value="{{ $plan->id }}">
                                    {{ $plan->name }} — {{ $plan->currency }} {{ number_format((float) $plan->price_monthly, 2) }}/mo
                                </option>
                            @endforeach
                        </select>
                        @error('selectedPlanId') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                    </div>
                    <div class="space-y-1">
                        <label class="text-sm font-medium text-gray-300">Billing Cycle</label>
                        <select wire:model="selectedBillingCycle"
                            class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                            <option value="monthly">Monthly</option>
                            <option value="yearly">Yearly</option>
                        </select>
                        @error('selectedBillingCycle') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                    </div>
                </div>
                <div class="mt-4 flex justify-end">
                    <button wire:click="assignPlan"
                        wire:confirm="Switch this tenant to the selected plan? The current subscription will be cancelled."
                        class="inline-flex items-center gap-2 rounded-lg bg-brand-primary px-4 py-2 text-sm font-semibold text-white transition hover:bg-brand-primary">
                        <i class="ph ph-arrows-clockwise text-base"></i> Switch Plan
                    </button>
                </div>
            </div>
        @else
            <div class="rounded-lg border border-amber-900/50 bg-amber-950/20 p-6">
                <h3 class="mb-2 text-sm font-semibold text-status-warning">No Active Subscription</h3>
                <p class="mb-4 text-sm text-gray-400">
                    This tenant has no plan assigned. Plan-gated modules will be inaccessible until you assign one.
                </p>

                @if ($availablePlans->isEmpty())
                    <p class="text-sm text-gray-500">
                        No active plans in the catalog yet.
                        <a href="{{ route('superadmin.plans.create') }}" class="text-brand-primary hover:text-brand-primary">Create one</a>.
                    </p>
                @else
                    <div class="grid gap-4 md:grid-cols-3">
                        <div class="space-y-1 md:col-span-2">
                            <label class="text-sm font-medium text-gray-300">Plan</label>
                            <select wire:model="selectedPlanId"
                                class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                                <option value="">Select a plan...</option>
                                @foreach ($availablePlans as $plan)
                                    <option value="{{ $plan->id }}">
                                        {{ $plan->name }} — {{ $plan->currency }} {{ number_format((float) $plan->price_monthly, 2) }}/mo
                                    </option>
                                @endforeach
                            </select>
                            @error('selectedPlanId') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                        </div>
                        <div class="space-y-1">
                            <label class="text-sm font-medium text-gray-300">Billing Cycle</label>
                            <select wire:model="selectedBillingCycle"
                                class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                                <option value="monthly">Monthly</option>
                                <option value="yearly">Yearly</option>
                            </select>
                            @error('selectedBillingCycle') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                        </div>
                    </div>
                    <div class="mt-4 flex justify-end">
                        <button wire:click="assignPlan"
                            class="inline-flex items-center gap-2 rounded-lg bg-brand-primary px-4 py-2 text-sm font-semibold text-white transition hover:bg-brand-primary">
                            <i class="ph ph-check text-base"></i> Assign Plan
                        </button>
                    </div>
                @endif
            </div>
        @endif

        {{-- Subscription history --}}
        @if ($subscriptions->isNotEmpty())
            <div class="rounded-lg border border-gray-800 bg-gray-900">
                <div class="border-b border-gray-800 px-4 py-3">
                    <h3 class="text-sm font-semibold text-white">Subscription History</h3>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-800 text-sm">
                        <thead class="bg-gray-800/50 text-xs uppercase tracking-wide text-gray-500">
                            <tr>
                                <th class="px-4 py-3 text-left">Plan</th>
                                <th class="px-4 py-3 text-left">Cycle</th>
                                <th class="px-4 py-3 text-left">Period</th>
                                <th class="px-4 py-3 text-left">Status</th>
                                <th class="px-4 py-3 text-left">Cancelled</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-800/50">
                            @foreach ($subscriptions as $sub)
                                <tr>
                                    <td class="px-4 py-3 text-gray-200">
                                        {{ $sub->plan?->name ?? '—' }}
                                    </td>
                                    <td class="px-4 py-3 text-gray-300 capitalize">{{ $sub->billing_cycle }}</td>
                                    <td class="px-4 py-3 text-xs text-gray-400">
                                        {{ $sub->current_period_start?->format('M d, Y') }}
                                        →
                                        {{ $sub->current_period_end?->format('M d, Y') }}
                                    </td>
                                    <td class="px-4 py-3">
                                        @php
                                            $statusClasses = [
                                                'active' => 'border-status-success bg-emerald-900/40 text-status-success',
                                                'trial' => 'border-status-warning bg-amber-900/40 text-status-warning',
                                                'past_due' => 'border-orange-700 bg-orange-900/40 text-orange-400',
                                                'cancelled' => 'border-gray-700 bg-gray-800 text-gray-400',
                                            ];
                                        @endphp
                                        <span class="inline-flex items-center rounded-full border px-2 py-0.5 text-xs font-medium {{ $statusClasses[$sub->status] ?? 'border-gray-700 bg-gray-800 text-gray-400' }}">
                                            {{ ucfirst(str_replace('_', ' ', $sub->status)) }}
                                        </span>
                                    </td>
                                    <td class="px-4 py-3 text-xs text-gray-400">
                                        {{ $sub->cancelled_at?->format('M d, Y H:i') ?? '—' }}
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
    @endif

    @if ($activeTab === 'domains')
        <livewire:superadmin.tenants.domains-pane :tenant="$tenant" :key="'domains-'.$tenant->id" />
    @endif

    @if ($activeTab === 'modules')
        @if (session()->has('module_error'))
            <div class="rounded-lg border border-rose-800 bg-rose-900/30 px-4 py-3 text-sm text-status-danger">
                {{ session('module_error') }}
            </div>
        @endif

        <div class="rounded-lg border border-gray-800 bg-gray-900 p-6">
            <div class="mb-4 flex items-center justify-between">
                <div>
                    <h3 class="text-sm font-semibold uppercase tracking-wide text-gray-400">Sector</h3>
                    <p class="mt-1 font-mono text-base text-white">{{ $moduleRows['sector_key'] }}</p>
                </div>
                <div class="text-right text-xs text-gray-500">
                    {{ count($moduleRows['in_sector']) }} modules visible to this sector
                </div>
            </div>

            <div class="space-y-3">
                @forelse ($moduleRows['in_sector'] as $row)
                    <div class="flex items-center justify-between rounded-lg border border-gray-800 bg-gray-950 px-4 py-3"
                        wire:key="mod-in-{{ $row['key'] }}">
                        <div class="min-w-0">
                            <div class="flex items-center gap-2">
                                <span class="font-medium text-white">{{ $row['name'] }}</span>
                                <span class="rounded bg-gray-800 px-2 py-0.5 font-mono text-[11px] text-gray-400">{{ $row['key'] }}</span>
                                <span class="rounded bg-gray-800 px-2 py-0.5 text-[11px] text-gray-400">{{ $row['category'] }}</span>
                            </div>
                            @if ($row['description'])
                                <p class="mt-1 text-xs text-gray-500">{{ $row['description'] }}</p>
                            @endif
                            @if (! empty($row['requires']))
                                <p class="mt-1 text-[11px] text-gray-600">Requires: {{ implode(', ', $row['requires']) }}</p>
                            @endif
                        </div>
                        <div class="flex shrink-0 items-center gap-3 pl-4">
                            @if ($row['installed'])
                                <span class="rounded bg-emerald-900/40 px-2 py-0.5 text-xs text-status-success">Installed</span>
                                <button wire:click="uninstallModule('{{ $row['key'] }}')"
                                    class="rounded border border-status-danger bg-rose-900/30 px-3 py-1 text-xs text-status-danger hover:bg-rose-900/50">
                                    Uninstall
                                </button>
                            @else
                                <span class="rounded bg-gray-800 px-2 py-0.5 text-xs text-gray-400">Not installed</span>
                                <button wire:click="installModule('{{ $row['key'] }}')"
                                    class="rounded border border-status-success bg-emerald-900/30 px-3 py-1 text-xs text-status-success hover:bg-emerald-900/50">
                                    Install
                                </button>
                            @endif
                        </div>
                    </div>
                @empty
                    <p class="text-sm text-gray-500">No modules attached to this sector.</p>
                @endforelse
            </div>
        </div>

    @endif

    @if ($activeTab === 'mobile-ui')
        <div class="rounded-lg border border-gray-800 bg-gray-900 p-6">
            <div class="mb-4">
                <h3 class="text-sm font-semibold uppercase tracking-wide text-gray-400">Home page · Renewal card</h3>
                <p class="mt-2 text-xs text-gray-500">
                    The mobile app reads this on launch and renders the chosen layout. Falls back to "Status Stripe" if unreachable.
                </p>
            </div>

            @if (session()->has('mobile_ui_saved'))
                <div class="mb-4 rounded-lg border border-emerald-800 bg-emerald-900/30 px-4 py-3 text-sm text-status-success">
                    {{ session('mobile_ui_saved') }}
                </div>
            @endif

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @include('livewire.superadmin.tenants._mobile_ui_previews', ['selected' => $renewalCardVariant])
            </div>

            @error('renewalCardVariant')
                <p class="mt-3 text-xs text-status-danger">{{ $message }}</p>
            @enderror

            <div class="mt-6 flex justify-end">
                <button wire:click="saveMobileUi"
                    class="inline-flex items-center gap-2 rounded-lg bg-brand-primary px-4 py-2 text-sm font-semibold text-white transition hover:bg-brand-primary">
                    <i class="ph ph-floppy-disk text-base"></i> Save Mobile UI
                </button>
            </div>
        </div>
    @endif

    @if ($activeTab === 'app-layout')
        <div class="rounded-lg border border-gray-800 bg-gray-900 p-6">
            <div class="mb-4">
                <h3 class="text-sm font-semibold uppercase tracking-wide text-gray-400">App Layout</h3>
                <p class="mt-2 text-xs text-gray-500">
                    Assign a published SDUI layout to this tenant's mobile app.
                    <strong class="text-gray-400">asset</strong> = bundled fixtures;
                    <strong class="text-gray-400">api</strong> = live backend composer (flip per tenant when ready).
                </p>
            </div>

            @if (session()->has('app_layout_saved'))
                <div class="mb-4 rounded-lg border border-emerald-800 bg-emerald-900/30 px-4 py-3 text-sm text-status-success">
                    {{ session('app_layout_saved') }}
                </div>
            @endif

            <div class="grid grid-cols-1 gap-6 sm:grid-cols-2">
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-400">Layout</label>
                    <select wire:model="sduiLayoutKey"
                        class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-text-text focus:border-brand-primary focus:outline-none">
                        <option value="">— none —</option>
                        @foreach ($sduiLayouts as $layout)
                            <option value="{{ $layout->key }}">{{ $layout->name }} ({{ $layout->key }})</option>
                        @endforeach
                    </select>
                    @error('sduiLayoutKey')
                        <p class="mt-1 text-xs text-status-danger">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-400">Source</label>
                    <select wire:model="sduiSource"
                        class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-text-text focus:border-brand-primary focus:outline-none">
                        <option value="asset">asset — bundled fixtures</option>
                        <option value="api">api — live backend</option>
                    </select>
                    @error('sduiSource')
                        <p class="mt-1 text-xs text-status-danger">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            <div class="mt-6 flex justify-end">
                <button wire:click="saveAppLayout"
                    class="inline-flex items-center gap-2 rounded-lg bg-brand-primary px-4 py-2 text-sm font-semibold text-white transition hover:bg-brand-primary">
                    <i class="ph ph-floppy-disk text-base"></i> Save app layout
                </button>
            </div>
        </div>
    @endif

    @if ($activeTab === 'theme')
        <div class="space-y-6">
            @if (session()->has('message'))
                <div class="rounded-lg border border-emerald-800 bg-emerald-900/30 px-4 py-3 text-sm text-status-success">{{ session('message') }}</div>
            @endif
            @if (session()->has('theme_error'))
                <div class="rounded-lg border border-red-800 bg-red-900/30 px-4 py-3 text-sm text-status-danger">{{ session('theme_error') }}</div>
            @endif

            @unless ($themeLoaded)
                <div class="rounded-lg border border-gray-800 bg-gray-900 p-6 text-sm text-gray-400">
                    Theme settings live in the tenant database. <button wire:click="loadThemeTab" class="text-brand-primary underline">Retry load</button>.
                </div>
            @else
                {{-- Presets --}}
                <div class="rounded-lg border border-gray-800 bg-gray-900 p-6">
                    <h3 class="mb-1 text-sm font-semibold uppercase tracking-wide text-gray-400">Theme Presets</h3>
                    <p class="mb-4 text-xs text-gray-500">Apply a complete look (palette + section layout). You can fine-tune sections afterwards.</p>
                    <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
                        @foreach ($presets as $slug => $preset)
                            <button wire:click="applyThemePreset('{{ $slug }}')"
                                class="rounded-lg border border-gray-700 bg-gray-800 px-3 py-3 text-left text-sm text-gray-200 transition hover:border-brand-primary hover:bg-gray-700">
                                <span class="block font-semibold">{{ $preset['label'] }}</span>
                                <span class="mt-1 block text-xs text-gray-500">{{ $preset['palette'] }}</span>
                            </button>
                        @endforeach
                    </div>
                </div>

                {{-- Palette --}}
                <div class="rounded-lg border border-gray-800 bg-gray-900 p-6">
                    <h3 class="mb-4 text-sm font-semibold uppercase tracking-wide text-gray-400">Color Palette</h3>
                    <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
                        @foreach ($palettes as $slug => $palette)
                            <button wire:click="selectThemePalette('{{ $slug }}')"
                                class="flex items-center gap-3 rounded-lg border px-3 py-2 text-left text-sm transition {{ $themePalette === $slug ? 'border-brand-primary bg-gray-800 text-white' : 'border-gray-700 bg-gray-800/50 text-gray-300 hover:border-gray-600' }}">
                                <span class="h-6 w-6 shrink-0 rounded-full border border-black/20" style="background: {{ $palette['primary'] }}"></span>
                                <span>{{ $palette['label'] }}</span>
                            </button>
                        @endforeach
                    </div>
                </div>

                {{-- Logo Ratio --}}
                <div class="rounded-lg border border-gray-800 bg-gray-900 p-6">
                    <h3 class="mb-1 text-sm font-semibold uppercase tracking-wide text-gray-400">Logo Ratio</h3>
                    <p class="mb-4 text-xs text-gray-500">Aspect ratio for the tenant's logo. Drives the admin upload cropper and the public navbar.</p>
                    <div class="grid grid-cols-3 gap-3 sm:grid-cols-6">
                        @foreach ($logoRatios as $ratio)
                            <button wire:click="selectLogoRatio('{{ $ratio }}')"
                                class="flex flex-col items-center gap-2 rounded-lg border px-3 py-3 text-sm transition {{ $logoRatio === $ratio ? 'border-brand-primary bg-gray-800 text-white ring-2 ring-brand-primary/30' : 'border-gray-700 bg-gray-800/50 text-gray-300 hover:border-gray-600' }}">
                                <span class="flex h-12 w-full items-center justify-center">
                                    <span class="border border-current/40 bg-current/10"
                                        style="aspect-ratio: {{ str_replace(':', ' / ', $ratio) }}; {{ in_array($ratio, ['1:3', '2:3'], true) ? 'height: 2.75rem;' : 'width: 2.75rem;' }}"></span>
                                </span>
                                <span class="font-semibold">{{ $ratio }}</span>
                            </button>
                        @endforeach
                    </div>
                </div>

                {{-- Display Config — per-tenant public-site display toggles.
                     Extensible: add another <div class="flex …"> toggle row inside
                     this card for each new setting (immediate-save, like below). --}}
                <div class="rounded-lg border border-gray-800 bg-gray-900 p-6">
                    <h3 class="mb-1 text-sm font-semibold uppercase tracking-wide text-gray-400">Display Config</h3>
                    <p class="mb-4 text-xs text-gray-500">Public-site display options for this tenant. Changes save immediately.</p>

                    <div class="divide-y divide-gray-800">
                        {{-- News & Notices marquee toggle --}}
                        <div class="flex items-center justify-between gap-4 py-3 first:pt-0 last:pb-0">
                            <div>
                                <p class="text-sm font-medium text-gray-200">Show News &amp; Notices marquee</p>
                                <p class="mt-0.5 text-xs text-gray-500">Scrolling strip of the latest news &amp; notices under the public navbar.</p>
                            </div>
                            <button type="button" wire:click="toggleMarqueeEnabled"
                                wire:loading.attr="disabled" wire:target="toggleMarqueeEnabled"
                                role="switch" aria-checked="{{ $marqueeEnabled ? 'true' : 'false' }}"
                                title="{{ $marqueeEnabled ? 'Disable marquee' : 'Enable marquee' }}"
                                class="relative inline-flex h-6 w-11 shrink-0 items-center rounded-full transition disabled:cursor-not-allowed disabled:opacity-50 {{ $marqueeEnabled ? 'bg-brand-primary' : 'bg-gray-700' }}">
                                <span class="inline-block h-4 w-4 transform rounded-full bg-white shadow transition {{ $marqueeEnabled ? 'translate-x-6' : 'translate-x-1' }}"></span>
                            </button>
                        </div>

                        {{-- Hide Login & Become Member buttons toggle --}}
                        <div class="flex items-center justify-between gap-4 py-3 first:pt-0 last:pb-0">
                            <div>
                                <p class="text-sm font-medium text-gray-200">Hide &ldquo;Login&rdquo; &amp; &ldquo;Become Member&rdquo; buttons</p>
                                <p class="mt-0.5 text-xs text-gray-500">Remove the two CTA buttons from the public navbar&rsquo;s right slot.</p>
                            </div>
                            <button type="button" wire:click="toggleCtaHidden"
                                wire:loading.attr="disabled" wire:target="toggleCtaHidden"
                                role="switch" aria-checked="{{ $ctaButtonsHidden ? 'true' : 'false' }}"
                                title="{{ $ctaButtonsHidden ? 'Show CTA buttons' : 'Hide CTA buttons' }}"
                                class="relative inline-flex h-6 w-11 shrink-0 items-center rounded-full transition disabled:cursor-not-allowed disabled:opacity-50 {{ $ctaButtonsHidden ? 'bg-brand-primary' : 'bg-gray-700' }}">
                                <span class="inline-block h-4 w-4 transform rounded-full bg-white shadow transition {{ $ctaButtonsHidden ? 'translate-x-6' : 'translate-x-1' }}"></span>
                            </button>
                        </div>

                        {{-- Business hours toggle + conditional time/day editor --}}
                        <div class="py-3 first:pt-0 last:pb-0">
                            <div class="flex items-center justify-between gap-4">
                                <div>
                                    <p class="text-sm font-medium text-gray-200">Show business hours in navbar</p>
                                    <p class="mt-0.5 text-xs text-gray-500">Surface opening hours in the navbar right slot. Takes precedence over the CTA buttons.</p>
                                </div>
                                <button type="button" wire:click="toggleBusinessHoursEnabled"
                                    wire:loading.attr="disabled" wire:target="toggleBusinessHoursEnabled"
                                    role="switch" aria-checked="{{ $businessHoursEnabled ? 'true' : 'false' }}"
                                    title="{{ $businessHoursEnabled ? 'Disable business hours' : 'Enable business hours' }}"
                                    class="relative inline-flex h-6 w-11 shrink-0 items-center rounded-full transition disabled:cursor-not-allowed disabled:opacity-50 {{ $businessHoursEnabled ? 'bg-brand-primary' : 'bg-gray-700' }}">
                                    <span class="inline-block h-4 w-4 transform rounded-full bg-white shadow transition {{ $businessHoursEnabled ? 'translate-x-6' : 'translate-x-1' }}"></span>
                                </button>
                            </div>

                            @if ($businessHoursEnabled)
                                <div class="mt-4 space-y-4 rounded-lg border border-gray-800 bg-gray-950 p-4">
                                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                        <div>
                                            <label for="business-hours-open" class="mb-1 block text-xs font-medium text-gray-400">Opening time</label>
                                            <input id="business-hours-open" type="time" wire:model="businessHoursOpen"
                                                class="w-full rounded-lg border border-gray-700 bg-gray-900 px-3 py-2 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                                            @error('businessHoursOpen') <p class="mt-1 text-xs text-red-400">{{ $message }}</p> @enderror
                                        </div>
                                        <div>
                                            <label for="business-hours-close" class="mb-1 block text-xs font-medium text-gray-400">Closing time</label>
                                            <input id="business-hours-close" type="time" wire:model="businessHoursClose"
                                                class="w-full rounded-lg border border-gray-700 bg-gray-900 px-3 py-2 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                                            @error('businessHoursClose') <p class="mt-1 text-xs text-red-400">{{ $message }}</p> @enderror
                                        </div>
                                    </div>

                                    <div>
                                        <p class="mb-2 text-xs font-medium text-gray-400">Working days</p>
                                        <div class="flex flex-wrap gap-2">
                                            @foreach (\App\Livewire\Superadmin\Tenants\TenantDetail::BUSINESS_HOURS_DAYS as $dayKey)
                                                <label class="inline-flex cursor-pointer items-center gap-2 rounded-lg border border-gray-700 bg-gray-900 px-3 py-2 text-sm text-gray-300 transition hover:border-gray-600 has-[:checked]:border-brand-primary has-[:checked]:text-white">
                                                    <input type="checkbox" value="{{ $dayKey }}" wire:model="businessHoursDays"
                                                        class="h-4 w-4 rounded border-gray-600 bg-gray-800 text-brand-primary focus:ring-brand-primary focus:ring-offset-gray-900">
                                                    <span>{{ __('nav.public.hours.days.'.$dayKey, [], 'en') }}</span>
                                                </label>
                                            @endforeach
                                        </div>
                                        @error('businessHoursDays') <p class="mt-1 text-xs text-red-400">{{ $message }}</p> @enderror
                                        @error('businessHoursDays.*') <p class="mt-1 text-xs text-red-400">{{ $message }}</p> @enderror
                                    </div>

                                    <div class="flex justify-end">
                                        <button type="button" wire:click="saveBusinessHours"
                                            wire:loading.attr="disabled" wire:target="saveBusinessHours"
                                            class="inline-flex items-center gap-2 rounded-lg bg-brand-primary px-4 py-2 text-sm font-semibold text-white transition hover:bg-brand-primary disabled:cursor-not-allowed disabled:opacity-50">
                                            <i class="ph ph-floppy-disk text-base" wire:loading.remove wire:target="saveBusinessHours"></i>
                                            <i class="ph ph-spinner ph-spin text-base" wire:loading wire:target="saveBusinessHours"></i>
                                            Save hours
                                        </button>
                                    </div>
                                </div>
                            @endif
                        </div>
                    </div>
                </div>

                {{-- Page tabs (home / about / contact / ...) — underline style,
                     mirrors the top-level tab bar for visual consistency. --}}
                <div class="border-b border-gray-800">
                    <nav class="flex flex-wrap gap-2">
                        @foreach ($themePages as $page)
                            <button wire:click="setThemePage('{{ $page }}')"
                                class="inline-flex items-center border-b-2 px-4 py-2 text-sm font-medium capitalize transition {{ $themePage === $page ? 'border-brand-primary text-white' : 'border-transparent text-gray-400 hover:border-gray-600 hover:text-gray-200' }}">
                                {{ $page }}
                            </button>
                        @endforeach
                    </nav>
                </div>

                {{-- Section layout --}}
                <div class="rounded-lg border border-gray-800 bg-gray-900 p-6">
                    <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <h3 class="text-sm font-semibold uppercase tracking-wide text-gray-400">Page Sections</h3>
                            <p class="mt-1 text-xs text-gray-500">Reorder, show/hide, and pick a layout variant per section.</p>
                        </div>
                        @if (! empty($pageHasVariants[$themePage] ?? false))
                            <button wire:click="saveThemeSections"
                                wire:loading.attr="disabled"
                                @disabled(! $sectionsDirty)
                                title="{{ $sectionsDirty ? 'Save pending changes' : 'No changes' }}"
                                class="inline-flex items-center gap-2 rounded-lg bg-brand-primary px-4 py-2 text-sm font-semibold text-white transition hover:bg-brand-primary disabled:cursor-not-allowed disabled:opacity-40">
                                <i class="ph ph-floppy-disk text-base" wire:loading.remove wire:target="saveThemeSections"></i>
                                <i class="ph ph-spinner ph-spin text-base" wire:loading wire:target="saveThemeSections"></i>
                                Save Layout
                            </button>
                        @endif
                    </div>

                    @if (! empty($pageHasVariants[$themePage] ?? false))
                        {{-- Editable section layout: per-section block with variant card row. --}}
                        <div class="space-y-4">
                            @foreach ($sectionRows as $i => $row)
                                @php $visible = $row['visible'] ?? true; @endphp
                                <div class="rounded-lg border border-gray-800 bg-gray-950 p-4" wire:key="section-{{ $themePage }}-{{ $row['key'] }}">
                                    <div class="mb-3 flex items-center justify-between gap-3">
                                        <h4 class="text-sm font-medium {{ $visible ? 'text-white' : 'text-gray-500 line-through' }}">{{ $row['label'] }}</h4>
                                        <div class="flex items-center gap-1">
                                            <button type="button" wire:click="moveSectionUp({{ $i }})" @disabled($loop->first)
                                                title="Move up"
                                                class="rounded p-1 text-gray-500 hover:text-white disabled:cursor-not-allowed disabled:opacity-30">
                                                <i class="ph ph-caret-up text-sm"></i>
                                            </button>
                                            <button type="button" wire:click="moveSectionDown({{ $i }})" @disabled($loop->last)
                                                title="Move down"
                                                class="rounded p-1 text-gray-500 hover:text-white disabled:cursor-not-allowed disabled:opacity-30">
                                                <i class="ph ph-caret-down text-sm"></i>
                                            </button>
                                            <button type="button" wire:click="toggleSectionVisible({{ $i }})"
                                                title="{{ $visible ? 'Hide section' : 'Show section' }}"
                                                class="rounded p-1 transition {{ $visible ? 'text-status-success hover:text-emerald-300' : 'text-gray-500 hover:text-white' }}">
                                                <i class="ph {{ $visible ? 'ph-eye' : 'ph-eye-slash' }} text-sm"></i>
                                            </button>
                                        </div>
                                    </div>

                                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
                                        @foreach ($row['variants'] as $variant)
                                            @php
                                                $isActive = ($row['variant'] ?? 'default') === $variant;
                                                $preview = \App\Support\Theme\VariantPreview::forSection($themePage, $row['key'], $variant);
                                            @endphp
                                            <button type="button" wire:click="setSectionVariant({{ $i }}, '{{ $variant }}')"
                                                class="overflow-hidden rounded-lg border bg-gray-900 text-left transition {{ $isActive ? 'border-brand-primary ring-2 ring-brand-primary/30' : 'border-gray-700 hover:border-gray-600' }}">
                                                @if ($preview)
                                                    <img src="{{ $preview }}" alt="{{ $variant }} preview" class="aspect-[16/9] w-full object-cover">
                                                @else
                                                    <div class="aspect-[16/9] w-full bg-gradient-to-br from-gray-700 to-gray-800 flex items-center justify-center text-xs text-gray-500 uppercase tracking-wide">
                                                        {{ $variant }}
                                                    </div>
                                                @endif
                                                <div class="flex items-center justify-between gap-2 px-3 py-2">
                                                    <span class="text-xs {{ $isActive ? 'text-white font-medium' : 'text-gray-300' }}">{{ $variant }}</span>
                                                    @if ($isActive)
                                                        <span class="inline-flex shrink-0 items-center gap-1 rounded-full border border-brand-primary px-1.5 py-0.5 text-[10px] font-medium text-brand-primary">
                                                            <i class="ph-fill ph-check-circle text-[10px]"></i> Active
                                                        </span>
                                                    @endif
                                                </div>
                                            </button>
                                        @endforeach
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @else
                        {{-- Read-only preview: page has only the default variant per section.
                             Render the section's default screenshot so the operator sees
                             what each section looks like; no variant picker shown. --}}
                        <p class="mb-3 text-xs text-gray-500">
                            This page has only one layout per section. Previews below show each section as it renders today.
                        </p>
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
                            @foreach ($sectionRows as $row)
                                @php $preview = \App\Support\Theme\VariantPreview::forSection($themePage, $row['key'], 'default'); @endphp
                                <div class="overflow-hidden rounded-lg border border-gray-700 bg-gray-900">
                                    @if ($preview)
                                        <img src="{{ $preview }}" alt="{{ $row['label'] }} preview" class="aspect-[16/9] w-full object-cover">
                                    @else
                                        <div class="aspect-[16/9] w-full bg-gradient-to-br from-gray-700 to-gray-800 flex items-center justify-center text-xs text-gray-500 uppercase tracking-wide">
                                            {{ $row['key'] }}
                                        </div>
                                    @endif
                                    <div class="px-3 py-2 text-xs text-gray-300">{{ $row['label'] }}</div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            @endunless
        </div>
    @endif

    @if ($activeTab === 'menu')
        <div class="space-y-5">
            @if (session()->has('theme_error'))
                <div class="rounded-lg border border-red-800 bg-red-900/30 px-4 py-3 text-sm text-status-danger">{{ session('theme_error') }}</div>
            @endif

            <div class="rounded-lg border border-gray-800 bg-gray-900 p-6">
                <h3 class="text-sm font-semibold uppercase tracking-wide text-gray-400">Public Navbar</h3>
                <p class="mt-2 text-xs text-gray-500">
                    Each style is a live render of this tenant's actual public navbar — logo, brand colours and real menu items. Click a style to select it, then Apply.
                </p>
            </div>

            <div x-data="{ selected: @js($menuVariant), labels: @js(collect($menuVariants)->map(fn ($v, $k) => $v['label'] ?? $k)->all()) }">
                <div class="space-y-6">
                    @foreach ($menuVariants as $slug => $variant)
                        <div wire:key="menu-variant-{{ $slug }}" class="cursor-pointer" @click="selected = '{{ $slug }}'">
                            <div class="mb-2 flex items-center gap-2">
                                <span class="text-sm font-semibold text-gray-200">{{ $variant['label'] ?? $slug }}</span>
                                @if ($menuVariant === $slug)
                                    <span class="inline-flex items-center gap-1.5 text-[11px] text-gray-400">
                                        <span class="h-1.5 w-1.5 rounded-full bg-status-success"></span> Current
                                    </span>
                                @endif
                                <span class="ml-auto text-[11px] font-semibold uppercase tracking-wide text-brand-primary" x-show="selected === '{{ $slug }}'">Selected</span>
                            </div>
                            <div class="overflow-hidden rounded-lg border-2 transition" :class="selected === '{{ $slug }}' ? 'border-brand-primary bg-brand-primary/5 ring-4 ring-brand-primary/60' : 'border-gray-700'">
                                @if (! empty($menuPreviewData))
                                    <x-superadmin.menu-variant-preview :slug="$slug" :payload="$menuPreviewData" />
                                @else
                                    <div class="aspect-[21/9] w-full bg-gradient-to-br from-gray-700 to-gray-800 flex items-center justify-center text-xs text-gray-500 uppercase tracking-wide">
                                        {{ $variant['label'] ?? $slug }}
                                    </div>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>

                <div class="sticky bottom-4 mt-6 flex items-center gap-4 rounded-lg border border-gray-800 bg-gray-900/95 px-5 py-3 backdrop-blur">
                    <p class="text-sm text-gray-400">
                        Selected: <span class="font-semibold text-gray-200" x-text="labels[selected] ?? selected"></span>
                        <span x-show="selected === @js($menuVariant)" class="text-gray-500">— already applied</span>
                    </p>
                    <div class="ml-auto">
                        <button type="button"
                            x-on:click="$wire.selectMenuVariant(selected)"
                            x-bind:disabled="selected === @js($menuVariant)"
                            wire:loading.attr="disabled"
                            class="rounded-lg border border-brand-primary bg-brand-primary px-5 py-2 text-sm font-semibold text-white transition disabled:cursor-default disabled:opacity-40 enabled:hover:brightness-110">
                            Apply
                        </button>
                    </div>
                </div>
            </div>
        </div>
    @endif

    @if ($activeTab === 'secrets')
        <livewire:superadmin.tenants.secrets-tab :tenant="$tenant" :key="'secrets-'.$tenant->id" />
    @endif

    @if ($activeTab === 'colors')
        <livewire:superadmin.tenants.tenant-colors :tenant="$tenant" :key="'colors-'.$tenant->id" />
    @endif

    @if ($activeTab === 'id-card')
        <livewire:superadmin.tenants.tenant-id-card :tenant="$tenant" :key="'id-card-'.$tenant->id" />
    @endif

    @if ($activeTab === 'exports')
        <livewire:superadmin.tenants.tenant-exports-panel :tenant="$tenant" :key="'exports-'.$tenant->id" />
    @endif

    @if ($activeTab === 'settings')
        {{-- Edit Tenant Details --}}
        <div class="rounded-lg border border-gray-800 bg-gray-900 p-6">
            <h3 class="mb-1 text-sm font-semibold uppercase tracking-wide text-gray-400">Tenant Details</h3>
            <p class="mb-4 text-xs text-gray-500">Slug and database name cannot be changed after provisioning.</p>

            <div class="grid gap-4 md:grid-cols-2">
                <div class="space-y-1">
                    <label class="text-xs font-medium text-gray-400">Name</label>
                    <input type="text" wire:model="edit_name"
                        class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                    @error('edit_name') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
                <div class="space-y-1">
                    <label class="text-xs font-medium text-gray-400">Slug</label>
                    <input type="text" value="{{ $tenant->slug }}" disabled
                        class="w-full cursor-not-allowed rounded-lg border border-gray-800 bg-gray-950 px-3 py-2 font-mono text-sm text-gray-500">
                </div>
                <div class="space-y-1">
                    <label class="text-xs font-medium text-gray-400">Admin Name</label>
                    <input type="text" wire:model="edit_admin_name"
                        class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                    @error('edit_admin_name') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
                <div class="space-y-1">
                    <label class="text-xs font-medium text-gray-400">Admin Email</label>
                    <input type="email" wire:model="edit_admin_email"
                        class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                    @error('edit_admin_email') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
                <div class="space-y-1">
                    <label class="text-xs font-medium text-gray-400">Sector</label>
                    <select wire:model="edit_sector_id"
                        class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                        @foreach (\App\Models\Sector::where('is_active', true)->orderBy('sort_order')->get() as $sector)
                            <option value="{{ $sector->id }}">{{ $sector->name }} ({{ $sector->key }})</option>
                        @endforeach
                    </select>
                    @error('edit_sector_id') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
                <div class="space-y-1">
                    <label class="text-xs font-medium text-gray-400">Status</label>
                    <select wire:model="edit_status"
                        class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                        @foreach (['active', 'trial', 'suspended', 'pending_deletion', 'provisioning'] as $opt)
                            <option value="{{ $opt }}">{{ ucfirst(str_replace('_', ' ', $opt)) }}</option>
                        @endforeach
                    </select>
                    @error('edit_status') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
            </div>

            <div class="mt-4 flex justify-end">
                <button wire:click="saveDetails"
                    class="inline-flex items-center gap-2 rounded-lg bg-brand-primary px-4 py-2 text-sm font-semibold text-white transition hover:bg-brand-primary">
                    <i class="ph ph-floppy-disk text-base"></i> Save Details
                </button>
            </div>
        </div>

        {{-- Primary Admin Credentials --}}
        <div class="rounded-lg border border-gray-800 bg-gray-900 p-6">
            <h3 class="mb-1 text-sm font-semibold uppercase tracking-wide text-gray-400">Primary Admin Credentials</h3>
            <p class="mb-4 text-xs text-gray-500">
                Updates the admin user (matched by <span class="font-mono text-gray-400">{{ $tenant->admin_email ?? '—' }}</span>) inside the tenant database.
                Leave password blank to only change the username.
            </p>

            @if (session()->has('credentials_error'))
                <div class="mb-3 rounded-lg border border-rose-800 bg-rose-900/30 px-4 py-3 text-sm text-status-danger">
                    {{ session('credentials_error') }}
                </div>
            @endif

            <div class="grid gap-4 md:grid-cols-3">
                <div class="space-y-1">
                    <label class="text-xs font-medium text-gray-400">Username</label>
                    <input type="text" wire:model="admin_username"
                        class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                    @error('admin_username') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
                <div class="space-y-1">
                    <label class="text-xs font-medium text-gray-400">New Password</label>
                    <input type="password" wire:model="admin_password" autocomplete="new-password"
                        class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                    @error('admin_password') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
                <div class="space-y-1">
                    <label class="text-xs font-medium text-gray-400">Confirm Password</label>
                    <input type="password" wire:model="admin_password_confirmation" autocomplete="new-password"
                        class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                </div>
            </div>

            <div class="mt-4 flex justify-end">
                <button wire:click="updateAdminCredentials"
                    wire:confirm="Update admin credentials for '{{ $tenant->name }}'?"
                    class="inline-flex items-center gap-2 rounded-lg bg-brand-primary px-4 py-2 text-sm font-semibold text-white transition hover:bg-brand-primary">
                    <i class="ph ph-key text-base"></i> Update Credentials
                </button>
            </div>
        </div>

        {{-- Raw JSON (collapsed) --}}
        <details class="rounded-lg border border-gray-800 bg-gray-900 p-6">
            <summary class="cursor-pointer text-sm font-semibold uppercase tracking-wide text-gray-400">Raw Settings &amp; Data (JSON)</summary>
            <div class="mt-4 space-y-4">
                <div>
                    <h4 class="mb-2 text-xs font-semibold uppercase tracking-wide text-gray-500">settings</h4>
                    <pre class="overflow-x-auto rounded-lg bg-gray-800 p-4 text-xs text-gray-300">{{ json_encode($tenant->settings ?? [], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
                </div>
                <div>
                    <h4 class="mb-2 text-xs font-semibold uppercase tracking-wide text-gray-500">data</h4>
                    <pre class="overflow-x-auto rounded-lg bg-gray-800 p-4 text-xs text-gray-300">{{ json_encode($tenant->data ?? [], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
                </div>
            </div>
        </details>

        {{-- Danger Zone --}}
        @if ($tenant->isSystem())
            <div class="rounded-lg border border-amber-900/50 bg-amber-950/20 p-6">
                <h3 class="mb-2 text-sm font-semibold text-status-warning">System Tenant</h3>
                <p class="text-sm text-gray-400">
                    System tenants are managed by the platform and cannot be scheduled for deletion from this UI.
                </p>
            </div>
        @elseif (! $tenant->isPendingDeletion())
            <div class="rounded-lg border border-red-900/50 bg-red-950/20 p-6">
                <h3 class="mb-2 text-sm font-semibold text-status-danger">Danger Zone</h3>
                <p class="mb-4 text-sm text-gray-400">
                    Schedule this tenant for deletion. Data will be retained for 30 days before permanent removal.
                </p>
                <button wire:click="requestDeletion" wire:confirm="This will schedule '{{ $tenant->name }}' for deletion in 30 days. This action can be cancelled. Continue?"
                    class="inline-flex items-center gap-2 rounded-lg border border-red-800 px-4 py-2 text-sm font-medium text-status-danger transition hover:bg-red-900/30">
                    <i class="ph ph-trash text-base"></i> Schedule Deletion
                </button>
            </div>
        @else
            <div class="rounded-lg border border-amber-900/50 bg-amber-950/20 p-6">
                <h3 class="mb-2 text-sm font-semibold text-status-warning">Pending Deletion</h3>
                <p class="mb-4 text-sm text-gray-400">
                    This tenant is scheduled for deletion on {{ $tenant->deletion_scheduled_at?->format('M d, Y') }}.
                </p>
                <button wire:click="cancelDeletion"
                    class="inline-flex items-center gap-2 rounded-lg border border-emerald-800 px-4 py-2 text-sm font-medium text-status-success transition hover:bg-emerald-900/30">
                    <i class="ph ph-arrow-counter-clockwise text-base"></i> Cancel Deletion
                </button>
            </div>
        @endif
    @endif

    @if ($activeTab === 'legal')
        <div class="space-y-6 legal-trix-scope">
            <div class="rounded-lg border border-gray-800 bg-gray-900 p-6">
                <h3 class="mb-1 text-sm font-semibold uppercase tracking-wide text-gray-400">Legal Documents</h3>
                <p class="text-xs text-gray-500">
                    Author this tenant's Privacy Policy and Terms &amp; Conditions (English). Each gets a guaranteed
                    public link — usable for the Google Play Store console — that resolves even if the tenant never
                    built their public website.
                </p>
            </div>

            {{-- Privacy Policy --}}
            <div class="rounded-lg border border-gray-800 bg-gray-900 p-6">
                <h3 class="mb-4 text-sm font-semibold uppercase tracking-wide text-gray-400">Privacy Policy</h3>

                <x-superadmin.trix-editor
                    field="legalPrivacyBody"
                    :value="$legalPrivacyBody"
                    editor-id="legal-privacy-editor" />

                <div class="mt-4 flex justify-end">
                    <button wire:click="savePrivacy"
                        class="inline-flex items-center gap-2 rounded-lg bg-brand-primary px-4 py-2 text-sm font-semibold text-white transition hover:bg-brand-primary">
                        <i class="ph ph-floppy-disk text-base"></i> Save Privacy Policy
                    </button>
                </div>

                {{-- Public link card --}}
                <div class="mt-6 rounded-lg border border-gray-800 bg-gray-950 p-4">
                    <p class="mb-2 text-xs font-semibold uppercase tracking-wide text-gray-500">Public Link</p>
                    @if ($this->legalLinks['privacy'])
                        <div class="flex flex-wrap items-center gap-2" x-data="{ copied: false }">
                            <code class="flex-1 break-all rounded bg-gray-800 px-3 py-2 font-mono text-xs text-gray-300">{{ $this->legalLinks['privacy'] }}</code>
                            <button type="button"
                                @click="navigator.clipboard.writeText('{{ $this->legalLinks['privacy'] }}'); copied = true; setTimeout(() => copied = false, 1500)"
                                class="inline-flex items-center gap-1.5 rounded-lg border border-gray-700 px-3 py-2 text-xs font-medium text-gray-300 transition hover:bg-gray-800">
                                <i class="ph ph-copy text-sm"></i>
                                <span x-text="copied ? 'Copied!' : 'Copy'"></span>
                            </button>
                            <a href="{{ $this->legalLinks['privacy'] }}" target="_blank" rel="noopener noreferrer"
                                class="inline-flex items-center gap-1.5 rounded-lg border border-gray-700 px-3 py-2 text-xs font-medium text-gray-300 transition hover:bg-gray-800">
                                <i class="ph ph-arrow-square-out text-sm"></i> Open
                            </a>
                        </div>
                    @else
                        <p class="text-xs text-gray-500">No domain on record for this tenant yet — link will appear once a domain is assigned.</p>
                    @endif
                </div>
            </div>

            {{-- Terms & Conditions --}}
            <div class="rounded-lg border border-gray-800 bg-gray-900 p-6">
                <h3 class="mb-4 text-sm font-semibold uppercase tracking-wide text-gray-400">Terms &amp; Conditions</h3>

                <x-superadmin.trix-editor
                    field="legalTermsBody"
                    :value="$legalTermsBody"
                    editor-id="legal-terms-editor" />

                <div class="mt-4 flex justify-end">
                    <button wire:click="saveTerms"
                        class="inline-flex items-center gap-2 rounded-lg bg-brand-primary px-4 py-2 text-sm font-semibold text-white transition hover:bg-brand-primary">
                        <i class="ph ph-floppy-disk text-base"></i> Save Terms &amp; Conditions
                    </button>
                </div>

                {{-- Public link card --}}
                <div class="mt-6 rounded-lg border border-gray-800 bg-gray-950 p-4">
                    <p class="mb-2 text-xs font-semibold uppercase tracking-wide text-gray-500">Public Link</p>
                    @if ($this->legalLinks['terms'])
                        <div class="flex flex-wrap items-center gap-2" x-data="{ copied: false }">
                            <code class="flex-1 break-all rounded bg-gray-800 px-3 py-2 font-mono text-xs text-gray-300">{{ $this->legalLinks['terms'] }}</code>
                            <button type="button"
                                @click="navigator.clipboard.writeText('{{ $this->legalLinks['terms'] }}'); copied = true; setTimeout(() => copied = false, 1500)"
                                class="inline-flex items-center gap-1.5 rounded-lg border border-gray-700 px-3 py-2 text-xs font-medium text-gray-300 transition hover:bg-gray-800">
                                <i class="ph ph-copy text-sm"></i>
                                <span x-text="copied ? 'Copied!' : 'Copy'"></span>
                            </button>
                            <a href="{{ $this->legalLinks['terms'] }}" target="_blank" rel="noopener noreferrer"
                                class="inline-flex items-center gap-1.5 rounded-lg border border-gray-700 px-3 py-2 text-xs font-medium text-gray-300 transition hover:bg-gray-800">
                                <i class="ph ph-arrow-square-out text-sm"></i> Open
                            </a>
                        </div>
                    @else
                        <p class="text-xs text-gray-500">No domain on record for this tenant yet — link will appear once a domain is assigned.</p>
                    @endif
                </div>
            </div>
        </div>

        {{-- Self-hosted Trix (static assets, no Vite). @assets self-dedupes and
             injects on the first Livewire component update too, so the editor
             works whether the tab is reached via wire:click="switchTab('legal')"
             or a ?tab=legal deep link. --}}
        @assets
            <link rel="stylesheet" href="{{ asset('vendor/trix/trix.css') }}">
            {{-- Dark-theme polish loaded via <link> (NOT an inline <style>):
                 Livewire does not carry inline <style> across an AJAX component
                 morph, so on the wire:click tab-switch path an inline block goes
                 missing and Trix's black icons show on the dark bar. <link> tags
                 DO inject on that path (same as trix.css). See trix-dark.css. --}}
            <link rel="stylesheet" href="{{ asset('vendor/trix/trix-dark.css') }}">
            <script src="{{ asset('vendor/trix/trix.umd.min.js') }}"></script>
        @endassets
    @endif

    @if ($activeTab === 'pages')
        <div class="space-y-6 legal-trix-scope">

            {{-- Scoped error flash (e.g. concurrent-delete conflict) --}}
            @if (session()->has('pages_error'))
                <div class="rounded-lg border border-rose-800 bg-rose-900/30 px-4 py-3 text-sm text-status-danger">
                    {{ session('pages_error') }}
                </div>
            @endif

            <div class="rounded-lg border border-gray-800 bg-gray-900 p-6">
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <h3 class="mb-1 text-sm font-semibold uppercase tracking-wide text-gray-400">Custom Pages</h3>
                        <p class="text-xs text-gray-500">
                            Author rich-text pages for this tenant. Published pages render publicly at
                            <code class="rounded bg-gray-800 px-1 py-0.5 font-mono text-[11px] text-gray-300">/pages/{{ '{slug}' }}</code>
                            on the tenant's domain and can be added to the tenant's navigation from their menu builder.
                        </p>
                    </div>
                    <button wire:click="newPage"
                        class="inline-flex shrink-0 items-center gap-2 rounded-lg bg-brand-primary px-4 py-2 text-sm font-semibold text-white transition hover:bg-brand-primary">
                        <i class="ph ph-plus text-base"></i> New Page
                    </button>
                </div>
            </div>

            {{-- Page list --}}
            <div class="rounded-lg border border-gray-800 bg-gray-900 p-6">
                @if (count($pagesList) === 0)
                    <p class="text-sm text-gray-500">No custom pages yet. Create the first one with "New Page".</p>
                @else
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm">
                            <thead>
                                <tr class="border-b border-gray-800 text-xs uppercase tracking-wide text-gray-500">
                                    <th class="py-2 pr-4 font-semibold">Title</th>
                                    <th class="py-2 pr-4 font-semibold">URL</th>
                                    <th class="py-2 pr-4 font-semibold">Status</th>
                                    <th class="py-2 pr-4 font-semibold">Updated</th>
                                    <th class="py-2 font-semibold"></th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($pagesList as $page)
                                    <tr class="border-b border-gray-800/60" wire:key="page-row-{{ $page['id'] }}">
                                        <td class="py-3 pr-4 font-medium text-gray-200">{{ $page['title'] }}</td>
                                        <td class="py-3 pr-4">
                                            @if ($page['url'])
                                                <a href="{{ $page['url'] }}" target="_blank" rel="noopener noreferrer"
                                                    class="font-mono text-xs text-brand-primary underline-offset-2 hover:underline">/pages/{{ $page['slug'] }}</a>
                                            @else
                                                <span class="font-mono text-xs text-gray-400">/pages/{{ $page['slug'] }}</span>
                                            @endif
                                        </td>
                                        <td class="py-3 pr-4">
                                            @if ($page['is_published'])
                                                <span class="rounded bg-emerald-900/40 px-2 py-0.5 text-xs font-medium text-status-success">Published</span>
                                            @else
                                                <span class="rounded bg-gray-800 px-2 py-0.5 text-xs font-medium text-gray-400">Draft</span>
                                            @endif
                                        </td>
                                        <td class="py-3 pr-4 text-xs text-gray-500">{{ $page['updated_at'] }}</td>
                                        <td class="py-3 text-right">
                                            <button wire:click="editPage({{ $page['id'] }})"
                                                class="inline-flex items-center gap-1.5 rounded-lg border border-gray-700 px-3 py-1.5 text-xs font-medium text-gray-300 transition hover:bg-gray-800">
                                                <i class="ph ph-pencil-simple text-sm"></i> Edit
                                            </button>
                                            <button wire:click="deletePage({{ $page['id'] }})"
                                                wire:confirm="Delete the page &quot;{{ addslashes($page['title']) }}&quot;? This cannot be undone."
                                                class="ml-1 inline-flex items-center gap-1.5 rounded-lg border border-red-900 px-3 py-1.5 text-xs font-medium text-status-danger transition hover:bg-red-900/30">
                                                <i class="ph ph-trash text-sm"></i> Delete
                                            </button>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>

            {{-- Create / edit pane --}}
            @if ($pageFormOpen)
                <div class="rounded-lg border border-gray-800 bg-gray-900 p-6">
                    <h3 class="mb-4 text-sm font-semibold uppercase tracking-wide text-gray-400">
                        {{ $pageEditingId ? 'Edit Page' : 'New Page' }}
                    </h3>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label class="mb-1 block text-xs font-medium text-gray-400">Title</label>
                            <input type="text" wire:model.live.debounce.400ms="pageTitle"
                                class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                            @error('pageTitle') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-medium text-gray-400">Slug</label>
                            <div class="flex items-center gap-2">
                                <span class="shrink-0 font-mono text-xs text-gray-500">/pages/</span>
                                <input type="text" wire:model.live.debounce.400ms="pageSlug"
                                    class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 font-mono text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                            </div>
                            @error('pageSlug') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                        </div>
                    </div>

                    <label for="pageIsPublished" class="mt-4 inline-flex cursor-pointer items-center gap-2">
                        <input id="pageIsPublished" type="checkbox" wire:model.live="pageIsPublished"
                            class="h-4 w-4 rounded border-gray-700 bg-gray-800 text-brand-primary focus:ring-brand-primary">
                        <span class="text-sm text-gray-300">Published</span>
                        <span class="text-xs text-gray-500">(drafts return 404 publicly)</span>
                    </label>

                    <div class="mt-4">
                        <label class="mb-1 block text-xs font-medium text-gray-400">Body</label>
                        <x-superadmin.trix-editor
                            field="pageBody"
                            :value="$pageBody"
                            editor-id="custom-page-editor-{{ $pageEditingId ?? 'new' }}"
                            :upload-url="route('superadmin.tenants.pages.uploads', $tenant)" />
                    </div>

                    <div x-data="{ uploadsPending: false }"
                        @trix-uploads-pending.window="uploadsPending = $event.detail.pending"
                        class="mt-4 flex justify-end gap-2">
                        <button wire:click="cancelPageForm"
                            class="inline-flex items-center gap-2 rounded-lg border border-gray-700 px-4 py-2 text-sm font-medium text-gray-300 transition hover:bg-gray-800">
                            Cancel
                        </button>
                        <button wire:click="savePage" x-bind:disabled="uploadsPending"
                            class="inline-flex items-center gap-2 rounded-lg bg-brand-primary px-4 py-2 text-sm font-semibold text-white transition hover:bg-brand-primary disabled:cursor-not-allowed disabled:opacity-50">
                            <i class="ph ph-floppy-disk text-base"></i>
                            <span x-text="uploadsPending ? 'Uploading image…' : 'Save Page'"></span>
                        </button>
                    </div>
                </div>
            @endif
        </div>

        {{-- Self-hosted Trix (static assets, no Vite). @assets self-dedupes and
             injects on the first Livewire component update too, so the editor
             works whether the tab is reached via wire:click="switchTab('pages')"
             or a ?tab=pages deep link. --}}
        @assets
            <link rel="stylesheet" href="{{ asset('vendor/trix/trix.css') }}">
            {{-- Dark-theme polish loaded via <link> (NOT an inline <style>):
                 Livewire does not carry inline <style> across an AJAX component
                 morph, so on the wire:click tab-switch path an inline block goes
                 missing and Trix's black icons show on the dark bar. <link> tags
                 DO inject on that path (same as trix.css). See trix-dark.css. --}}
            <link rel="stylesheet" href="{{ asset('vendor/trix/trix-dark.css') }}">
            <script src="{{ asset('vendor/trix/trix.umd.min.js') }}"></script>
        @endassets
    @endif

    @if ($activeTab === 'member-types')
        <livewire:superadmin.tenants.member-types-tab :tenant="$tenant" :key="'member-types-'.$tenant->id" />
    @endif
</div>
