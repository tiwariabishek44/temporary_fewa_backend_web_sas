<div class="space-y-4">
    <div>
        <a href="{{ route('admin.recalls.index') }}"
           class="inline-flex items-center gap-1 text-xs font-semibold text-brand-primary hover:underline">
            &larr; Back to recall notices
        </a>
        <h1 class="mt-1 font-display text-2xl font-semibold text-text">{{ $recall->title_en }}</h1>
        @php
            $statusBadge = match ($recall->status) {
                'draft'     => 'bg-surface-alt text-text-muted',
                'published' => 'bg-status-success/10 text-status-success',
                'withdrawn' => 'bg-status-danger/10 text-status-danger',
                default     => 'bg-surface-alt text-text-muted',
            };
        @endphp
        <div class="mt-2 flex flex-wrap items-center gap-2 text-sm text-text-muted">
            <span class="inline-flex items-center px-2 py-0.5 text-xs font-semibold {{ $statusBadge }}">
                {{ ucfirst($recall->status) }}
            </span>
            @if ($recall->published_at)
                <span>· Published {{ $recall->published_at->format('Y-m-d H:i') }}</span>
            @endif
            @if ($recall->isWithdrawn())
                <span class="text-status-danger font-semibold">· Withdrawn</span>
            @endif
        </div>
    </div>

    <div class="admin-tabs border-b border-border flex gap-4">
        @foreach (['overview' => 'Overview', 'delivery' => 'Delivery', 'reports' => 'Reports', 'actions' => 'Actions'] as $key => $label)
            <button type="button" wire:click="$set('activeTab','{{ $key }}')"
                    class="-mb-px border-b-2 px-1 py-2 text-sm font-semibold {{ $activeTab === $key ? 'border-brand-primary text-brand-primary' : 'border-transparent text-text-muted hover:text-text' }}">
                {{ $label }}
            </button>
        @endforeach
    </div>

    @if ($activeTab === 'overview')
        <div class="border border-border bg-white">
            <div class="px-4 py-3 border-b border-border">
                <h2 class="text-sm font-semibold text-text">Items ({{ $recall->items->count() }})</h2>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-border text-sm">
                    <thead class="bg-surface-alt text-xs uppercase tracking-wide text-text-muted">
                        <tr>
                            <th class="px-4 py-3 text-left">Medicine</th>
                            <th class="px-4 py-3 text-left">Batch</th>
                            <th class="px-4 py-3 text-left">Manufacturer</th>
                            <th class="px-4 py-3 text-left">Mfg → Exp</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        @foreach ($recall->items as $i)
                            <tr>
                                <td class="px-4 py-3 text-text">{{ $i->medicine_name }}</td>
                                <td class="px-4 py-3 text-text-muted">{{ $i->batch_number }}</td>
                                <td class="px-4 py-3 text-text-muted">{{ $i->manufacturer_name }}</td>
                                <td class="px-4 py-3 text-text-muted">{{ $i->mfg_date->format('Y-m-d') }} → {{ $i->exp_date->format('Y-m-d') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @elseif ($activeTab === 'delivery')
        <div class="border border-border bg-white p-4">
            <p class="text-sm text-text-muted">Delivery report integration — pulls counts from <code class="bg-surface px-1 py-0.5">notification_recipients</code> joined on subject.</p>
        </div>
    @elseif ($activeTab === 'reports')
        <div class="space-y-3">
            @forelse ($aggregates as $row)
                <div class="border border-border bg-white p-4">
                    <h3 class="text-sm font-semibold text-text">{{ $row->item->medicine_name }}
                        <span class="text-xs font-normal text-text-muted">({{ $row->item->batch_number }})</span>
                    </h3>
                    <p class="text-sm text-text-muted mt-1">
                        {{ $row->count }} reports · {{ $row->sum_stock_in }} stock-in · {{ $row->sum_sold }} sold · {{ $row->sum_returned }} returned
                    </p>
                </div>
            @empty
                <div class="border border-border bg-white p-4 text-sm text-text-muted">No reports yet for this recall.</div>
            @endforelse
        </div>
    @elseif ($activeTab === 'actions')
        @if ($recall->isPublished())
            <div class="border border-border bg-white p-4 max-w-lg">
                <h3 class="text-sm font-semibold text-text mb-3">Withdraw this recall</h3>
                <input wire:model="withdrawReason" type="text" placeholder="Reason (optional)"
                       class="w-full border border-border bg-white px-3 py-2 text-sm mb-3 focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"/>
                <button type="button" wire:click="withdraw"
                        class="inline-flex items-center gap-2 bg-status-danger px-4 py-2 text-sm font-semibold text-white hover:opacity-90">Withdraw</button>
            </div>
        @else
            <p class="text-sm text-text-muted">No actions available for non-published notices.</p>
        @endif
    @endif
</div>
