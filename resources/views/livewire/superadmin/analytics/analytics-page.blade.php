<div class="space-y-6">
    {{-- Header --}}
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-semibold text-white">Analytics</h1>
            <p class="text-sm text-gray-400">Cross-tenant snapshot — tenants, billing, usage, and growth.</p>
        </div>
        <div class="inline-flex rounded-lg border border-gray-800 bg-gray-900 p-1 text-xs">
            @foreach ([7 => '7d', 30 => '30d', 90 => '90d', 180 => '6m', 365 => '1y'] as $days => $label)
                <button wire:click="setRange({{ $days }})"
                    class="rounded px-3 py-1 transition {{ $rangeDays === $days ? 'bg-brand-primary text-white' : 'text-gray-400 hover:text-gray-200' }}">
                    {{ $label }}
                </button>
            @endforeach
        </div>
    </div>

    {{-- Tabs --}}
    <div class="border-b border-gray-800">
        <nav class="flex gap-6">
            @foreach (['overview' => 'Overview', 'tenants' => 'Tenants', 'usage' => 'Usage', 'growth' => 'Growth'] as $tab => $label)
                <button wire:click="switchTab('{{ $tab }}')"
                    class="border-b-2 px-1 pb-3 text-sm font-medium transition {{ $activeTab === $tab ? 'border-brand-primary text-white' : 'border-transparent text-gray-400 hover:text-gray-200' }}">
                    {{ $label }}
                </button>
            @endforeach
        </nav>
    </div>

    {{-- Overview tab --}}
    @if ($activeTab === 'overview')
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
            @php
                $cards = [
                    ['label' => 'Total tenants', 'value' => number_format($overview['tenant_total']), 'icon' => 'ph-buildings', 'tone' => 'indigo'],
                    ['label' => 'Active', 'value' => number_format($overview['tenant_active']), 'icon' => 'ph-check-circle', 'tone' => 'emerald'],
                    ['label' => 'Trialing', 'value' => number_format($overview['tenant_trial']), 'icon' => 'ph-flask', 'tone' => 'blue'],
                    ['label' => 'Suspended / pending deletion', 'value' => number_format($overview['tenant_suspended'] + $overview['tenant_pending_deletion']), 'icon' => 'ph-warning-octagon', 'tone' => 'red'],
                    ['label' => 'MRR', 'value' => 'NPR ' . number_format($overview['mrr'], 2), 'icon' => 'ph-currency-dollar', 'tone' => 'emerald'],
                    ['label' => 'ARR (proj.)', 'value' => 'NPR ' . number_format($overview['arr'], 2), 'icon' => 'ph-trend-up', 'tone' => 'indigo'],
                    ['label' => 'Revenue collected', 'value' => 'NPR ' . number_format($overview['revenue_paid'], 2), 'icon' => 'ph-receipt', 'tone' => 'blue'],
                    ['label' => 'Overdue', 'value' => 'NPR ' . number_format($overview['overdue_amount'], 2) . ' (' . $overview['overdue_count'] . ')', 'icon' => 'ph-warning', 'tone' => 'red'],
                ];
                $tones = [
                    'indigo' => 'border-brand-primary bg-brand-primary/15 text-brand-primary',
                    'emerald' => 'border-status-success bg-status-success/15 text-status-success',
                    'blue' => 'border-brand-primary bg-brand-primary/15 text-brand-primary',
                    'red' => 'border-status-danger bg-status-danger/15 text-status-danger',
                ];
            @endphp
            @foreach ($cards as $c)
                <div class="rounded-lg border border-gray-800 bg-gray-900 p-5">
                    <div class="flex items-center gap-3">
                        <span class="flex h-10 w-10 items-center justify-center rounded-lg border {{ $tones[$c['tone']] }}">
                            <i class="ph {{ $c['icon'] }} text-xl"></i>
                        </span>
                        <div class="min-w-0">
                            <p class="text-xs font-medium uppercase tracking-wide text-gray-500">{{ $c['label'] }}</p>
                            <p class="truncate text-xl font-bold text-white">{{ $c['value'] }}</p>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    {{-- Tenants tab --}}
    @if ($activeTab === 'tenants')
        <div class="overflow-x-auto rounded-lg border border-gray-800 bg-gray-900">
            <table class="min-w-full divide-y divide-gray-800 text-sm">
                <thead class="bg-gray-950 text-xs uppercase tracking-wide text-gray-400">
                    <tr>
                        <th class="px-4 py-2 text-left">Tenant</th>
                        <th class="px-4 py-2 text-left">Status</th>
                        <th class="px-4 py-2 text-left">Plan</th>
                        <th class="px-4 py-2 text-right">MRR</th>
                        <th class="px-4 py-2 text-right">Members</th>
                        <th class="px-4 py-2 text-right">Admins</th>
                        <th class="px-4 py-2 text-right">Storage (MB)</th>
                        <th class="px-4 py-2 text-left">Created</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-800 text-gray-300">
                    @forelse ($tenantBreakdown as $row)
                        <tr>
                            <td class="px-4 py-2">
                                <a href="{{ route('superadmin.tenants.show', $row['id']) }}" class="font-medium text-white hover:text-brand-primary">{{ $row['name'] }}</a>
                                <div class="font-mono text-xs text-gray-500">{{ $row['id'] }}</div>
                            </td>
                            <td class="px-4 py-2 text-xs">{{ ucfirst(str_replace('_', ' ', $row['status'])) }}</td>
                            <td class="px-4 py-2 text-xs text-gray-400">{{ $row['plan'] ?? '—' }}</td>
                            <td class="px-4 py-2 text-right text-xs">{{ $row['mrr'] > 0 ? 'NPR ' . number_format($row['mrr'], 2) : '—' }}</td>
                            <td class="px-4 py-2 text-right text-xs">{{ $row['members'] !== null ? number_format($row['members']) : '—' }}</td>
                            <td class="px-4 py-2 text-right text-xs">{{ $row['admins'] !== null ? number_format($row['admins']) : '—' }}</td>
                            <td class="px-4 py-2 text-right text-xs">{{ number_format($row['storage_mb'], 1) }}</td>
                            <td class="px-4 py-2 text-xs text-gray-400">{{ $row['created_at']?->format('M d, Y') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="px-4 py-6 text-center text-xs text-gray-500">No tenants yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @endif

    {{-- Usage tab --}}
    @if ($activeTab === 'usage')
        @php
            $totals = collect($usageSeries)->reduce(function ($carry, $row) {
                $carry['sms_sent'] += $row['sms_sent'];
                $carry['ai_calls'] += $row['ai_calls'];
                $carry['api_calls'] += $row['api_calls'];
                $carry['storage_bytes'] = max($carry['storage_bytes'], $row['storage_bytes']);
                return $carry;
            }, ['sms_sent' => 0, 'ai_calls' => 0, 'api_calls' => 0, 'storage_bytes' => 0]);
            $maxSms = max(1, collect($usageSeries)->max('sms_sent'));
            $maxAi = max(1, collect($usageSeries)->max('ai_calls'));
        @endphp
        <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
            <div class="rounded-lg border border-gray-800 bg-gray-900 p-4">
                <p class="text-xs uppercase text-gray-500">SMS sent</p>
                <p class="mt-1 text-2xl font-semibold text-white">{{ number_format($totals['sms_sent']) }}</p>
            </div>
            <div class="rounded-lg border border-gray-800 bg-gray-900 p-4">
                <p class="text-xs uppercase text-gray-500">AI calls</p>
                <p class="mt-1 text-2xl font-semibold text-white">{{ number_format($totals['ai_calls']) }}</p>
            </div>
            <div class="rounded-lg border border-gray-800 bg-gray-900 p-4">
                <p class="text-xs uppercase text-gray-500">API calls</p>
                <p class="mt-1 text-2xl font-semibold text-white">{{ number_format($totals['api_calls']) }}</p>
            </div>
            <div class="rounded-lg border border-gray-800 bg-gray-900 p-4">
                <p class="text-xs uppercase text-gray-500">Storage peak</p>
                <p class="mt-1 text-2xl font-semibold text-white">{{ number_format($totals['storage_bytes'] / 1048576, 1) }} MB</p>
            </div>
        </div>

        <div class="rounded-lg border border-gray-800 bg-gray-900 p-4">
            <h3 class="mb-3 text-sm font-semibold text-white">Daily SMS &amp; AI usage ({{ $rangeDays }}d)</h3>
            @if (count($usageSeries) === 0)
                <p class="py-6 text-center text-xs text-gray-500">No usage records in the selected range.</p>
            @else
                <div class="flex h-40 items-end gap-1">
                    @foreach ($usageSeries as $r)
                        <div class="flex flex-1 flex-col items-center justify-end gap-px" title="{{ $r['date'] }} · SMS {{ $r['sms_sent'] }} · AI {{ $r['ai_calls'] }}">
                            <div class="w-full bg-brand-primary" style="height: {{ ($r['sms_sent'] / $maxSms) * 60 }}%"></div>
                            <div class="w-full bg-status-success" style="height: {{ ($r['ai_calls'] / $maxAi) * 30 }}%"></div>
                        </div>
                    @endforeach
                </div>
                <div class="mt-2 flex gap-4 text-xs text-gray-500">
                    <span class="inline-flex items-center gap-1"><span class="inline-block h-2 w-2 rounded-sm bg-brand-primary"></span> SMS</span>
                    <span class="inline-flex items-center gap-1"><span class="inline-block h-2 w-2 rounded-sm bg-status-success"></span> AI calls</span>
                </div>
            @endif
        </div>
    @endif

    {{-- Growth tab --}}
    @if ($activeTab === 'growth')
        @php
            $growthMax = max(1, collect($growthSeries)->max(fn ($r) => max($r['tenants_created'], $r['signup_requests'])));
            $tenantsCreated = collect($growthSeries)->sum('tenants_created');
            $signupTotal = collect($growthSeries)->sum('signup_requests');
            $conversion = $signupTotal > 0 ? round(($tenantsCreated / $signupTotal) * 100, 1) : null;
        @endphp
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
            <div class="rounded-lg border border-gray-800 bg-gray-900 p-4">
                <p class="text-xs uppercase text-gray-500">Tenants created ({{ $rangeDays }}d)</p>
                <p class="mt-1 text-2xl font-semibold text-white">{{ number_format($tenantsCreated) }}</p>
            </div>
            <div class="rounded-lg border border-gray-800 bg-gray-900 p-4">
                <p class="text-xs uppercase text-gray-500">Signup requests</p>
                <p class="mt-1 text-2xl font-semibold text-white">{{ number_format($signupTotal) }}</p>
            </div>
            <div class="rounded-lg border border-gray-800 bg-gray-900 p-4">
                <p class="text-xs uppercase text-gray-500">Signup → tenant conversion</p>
                <p class="mt-1 text-2xl font-semibold text-white">{{ $conversion !== null ? $conversion . '%' : '—' }}</p>
            </div>
        </div>

        <div class="rounded-lg border border-gray-800 bg-gray-900 p-4">
            <h3 class="mb-3 text-sm font-semibold text-white">Daily acquisition</h3>
            <div class="flex h-40 items-end gap-1">
                @foreach ($growthSeries as $r)
                    <div class="flex flex-1 flex-col items-center justify-end gap-px" title="{{ $r['date'] }} · Tenants {{ $r['tenants_created'] }} · Signups {{ $r['signup_requests'] }}">
                        <div class="w-full bg-status-success" style="height: {{ ($r['tenants_created'] / $growthMax) * 60 }}%"></div>
                        <div class="w-full bg-brand-primary" style="height: {{ ($r['signup_requests'] / $growthMax) * 30 }}%"></div>
                    </div>
                @endforeach
            </div>
            <div class="mt-2 flex gap-4 text-xs text-gray-500">
                <span class="inline-flex items-center gap-1"><span class="inline-block h-2 w-2 rounded-sm bg-status-success"></span> Tenants created</span>
                <span class="inline-flex items-center gap-1"><span class="inline-block h-2 w-2 rounded-sm bg-brand-primary"></span> Signup requests</span>
            </div>
        </div>
    @endif
</div>
