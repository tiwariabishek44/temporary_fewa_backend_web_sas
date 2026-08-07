<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-white">Billing & Invoicing</h1>
            <p class="mt-1 text-sm text-gray-400">All tenant subscription invoices</p>
        </div>
    </div>

    @if (session()->has('message'))
        <div class="rounded-lg border border-emerald-800 bg-emerald-900/30 px-4 py-3 text-sm text-status-success">
            {{ session('message') }}
        </div>
    @endif

    <div class="rounded-lg border border-gray-800 bg-gray-900">
        <div class="flex flex-wrap items-center gap-3 px-4 py-3">
            <input type="search" wire:model.live.debounce.300ms="search"
                placeholder="Search invoice # or tenant name..."
                class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200 placeholder-gray-500 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary md:w-80">

            <select wire:model.live="status"
                class="rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                <option value="">All Statuses</option>
                <option value="draft">Draft</option>
                <option value="sent">Sent</option>
                <option value="paid">Paid</option>
                <option value="overdue">Overdue</option>
                <option value="void">Void</option>
            </select>
        </div>

        <div class="overflow-x-auto border-t border-gray-800">
            <table class="min-w-full divide-y divide-gray-800 text-sm">
                <thead class="bg-gray-800/50 text-xs uppercase tracking-wide text-gray-500">
                    <tr>
                        <th class="px-4 py-3 text-left">Invoice #</th>
                        <th class="px-4 py-3 text-left">Tenant</th>
                        <th class="px-4 py-3 text-left">Plan</th>
                        <th class="px-4 py-3 text-left">Period</th>
                        <th class="px-4 py-3 text-right">Total</th>
                        <th class="px-4 py-3 text-left">Due</th>
                        <th class="px-4 py-3 text-left">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-800/50">
                    @forelse ($invoices as $inv)
                        @php
                            $statusClasses = [
                                'draft' => 'border-gray-700 bg-gray-800 text-gray-400',
                                'sent' => 'border-brand-primary bg-blue-900/40 text-brand-primary',
                                'paid' => 'border-status-success bg-emerald-900/40 text-status-success',
                                'overdue' => 'border-status-danger bg-red-900/40 text-status-danger',
                                'void' => 'border-gray-700 bg-gray-800 text-gray-500 line-through',
                            ];
                            $isOverdueByDate = $inv->status !== 'paid' && $inv->status !== 'void' && $inv->due_date && $inv->due_date->isPast();
                        @endphp
                        <tr class="transition hover:bg-gray-800/30">
                            <td class="px-4 py-3 font-mono text-xs text-gray-200">
                                <a href="{{ route('superadmin.billing.show', $inv) }}" class="hover:text-brand-primary">
                                    {{ $inv->invoice_number }}
                                </a>
                            </td>
                            <td class="px-4 py-3">
                                <a href="{{ route('superadmin.tenants.show', $inv->tenant) }}" class="text-gray-200 hover:text-brand-primary">
                                    {{ $inv->tenant?->name ?? '—' }}
                                </a>
                                <div class="text-xs text-gray-500">{{ $inv->tenant?->slug }}</div>
                            </td>
                            <td class="px-4 py-3 text-gray-300">
                                {{ $inv->subscription?->plan?->name ?? '—' }}
                            </td>
                            <td class="px-4 py-3 text-xs text-gray-400">
                                {{ $inv->period_start?->format('M d') }} → {{ $inv->period_end?->format('M d, Y') }}
                            </td>
                            <td class="px-4 py-3 text-right text-gray-200">
                                {{ $inv->currency }} {{ number_format((float) $inv->total, 2) }}
                            </td>
                            <td class="px-4 py-3 text-xs {{ $isOverdueByDate ? 'text-status-danger' : 'text-gray-400' }}">
                                {{ $inv->due_date?->format('M d, Y') ?? '—' }}
                            </td>
                            <td class="px-4 py-3">
                                <span class="inline-flex items-center rounded-full border px-2 py-0.5 text-xs font-medium {{ $statusClasses[$inv->status] ?? 'border-gray-700 bg-gray-800 text-gray-400' }}">
                                    {{ ucfirst($inv->status) }}
                                </span>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-4 py-12 text-center">
                                <i class="ph ph-receipt text-4xl text-gray-700"></i>
                                <p class="mt-2 text-sm text-gray-500">No invoices yet</p>
                                <p class="mt-1 text-xs text-gray-600">They'll appear once the daily billing pass runs.</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($invoices->hasPages())
            <div class="border-t border-gray-800 px-4 py-3">
                {{ $invoices->links() }}
            </div>
        @endif
    </div>
</div>
