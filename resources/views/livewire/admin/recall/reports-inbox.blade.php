<div class="space-y-4">
    {{-- MOBILE (md:hidden): house style --}}
    <div class="md:hidden">
        <div class="am-caption">{{ trans_choice(':count report|:count reports', $reports->total(), ['count' => $reports->total()]) }}</div>

        @if ($reports->isNotEmpty())
            <x-admin.mobile.list>
                @foreach ($reports as $mReport)
                    @php
                        $mTitle = $mReport->product_name;
                        $mSubtitle = trim($mReport->pharmacy_name . ' · ' . $mReport->submitted_at->format('Y-m-d'));
                    @endphp
                    <x-admin.mobile.list-row
                        :title="$mTitle"
                        :subtitle="$mSubtitle"
                        :chevron="false">
                        <button type="button" wire:click="convert({{ $mReport->id }})"
                            class="shrink-0 text-xs font-semibold text-brand-primary hover:underline">
                            {{ __('recall.convert_to_notice') }}
                        </button>
                    </x-admin.mobile.list-row>
                @endforeach
            </x-admin.mobile.list>
        @else
            <x-admin.mobile.list>
                <div class="am-empty">
                    <i aria-hidden="true" class="ph ph-tray text-3xl"></i>
                    <p class="text-sm">{{ __('recall.inbox_empty') }}</p>
                </div>
            </x-admin.mobile.list>
        @endif
    </div>

    {{-- DESKTOP (md+): original header + table --}}
    <div class="hidden md:block">
        <div>
            <h1 class="font-display text-2xl font-semibold text-text">{{ __('recall.standalone_reports') }}</h1>
            <p class="mt-1 text-sm text-text-muted">{{ __('recall.standalone_reports_hint') }}</p>
        </div>

        <div class="border border-border bg-white mt-4">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-border text-sm">
                    <thead class="bg-surface-alt text-xs uppercase tracking-wide text-text-muted">
                        <tr>
                            <th class="px-4 py-3 text-left">{{ __('recall.col_submitted') }}</th>
                            <th class="px-4 py-3 text-left">{{ __('recall.col_pharmacy') }}</th>
                            <th class="px-4 py-3 text-left">{{ __('recall.col_product') }}</th>
                            <th class="px-4 py-3 text-left">{{ __('recall.col_batch') }}</th>
                            <th class="px-4 py-3 text-left">{{ __('recall.col_stock_in') }}</th>
                            <th class="px-4 py-3 text-right">{{ __('recall.col_action') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        @forelse ($reports as $r)
                            <tr class="hover:bg-surface-alt/50">
                                <td class="px-4 py-3 text-text-muted">{{ $r->submitted_at->format('Y-m-d H:i') }}</td>
                                <td class="px-4 py-3 text-text">{{ $r->pharmacy_name }}</td>
                                <td class="px-4 py-3 text-text">{{ $r->product_name }}</td>
                                <td class="px-4 py-3 text-text-muted">{{ $r->batch_number }}</td>
                                <td class="px-4 py-3 text-text-muted">{{ $r->stock_in_qty }}</td>
                                <td class="px-4 py-3 text-right">
                                    <button type="button" wire:click="convert({{ $r->id }})"
                                            class="text-xs font-semibold text-brand-primary hover:underline">{{ __('recall.convert_to_notice') }}</button>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="px-4 py-8 text-center text-text-muted">{{ __('recall.inbox_empty') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    @if ($reports->hasPages())
        <div class="border-t border-border px-4 py-3">{{ $reports->links() }}</div>
    @endif
</div>
