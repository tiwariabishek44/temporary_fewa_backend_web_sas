<div class="space-y-6">
    {{-- MOBILE (md:hidden): house style --}}
    <div class="md:hidden">
        <x-admin.mobile.search wire:model.live.debounce.300ms="search" class="mb-3" :placeholder="__('Search reference, subject, or member…')" />

        <div class="am-caption">{{ trans_choice(':count ticket|:count tickets', $tickets->total(), ['count' => $tickets->total()]) }}</div>

        @if ($tickets->isNotEmpty())
            <x-admin.mobile.list>
                @foreach ($tickets as $ticket)
                    @php
                        $mStatusLabel = $statuses[$ticket->status] ?? ucfirst(str_replace('_', ' ', $ticket->status));
                        $mVariant = match ($ticket->status) {
                            'open' => 'success',
                            'pending_admin', 'waiting_member' => 'warning',
                            'resolved' => 'info',
                            'closed' => 'muted',
                            default => 'info',
                        };
                        $mMember = $ticket->user?->name ?? __('Unknown');
                        $mSub = trim($ticket->reference.' · '.$mMember);
                    @endphp
                    <x-admin.mobile.list-row
                        :href="route('admin.support.tickets.show', $ticket)"
                        :title="$ticket->subject"
                        :subtitle="$mSub"
                        :status="$mVariant"
                        :status-label="$mStatusLabel" />
                @endforeach
            </x-admin.mobile.list>
        @else
            <x-admin.mobile.list>
                <div class="am-empty">
                    <i aria-hidden="true" class="ph ph-ticket text-3xl"></i>
                    <p class="text-sm">{{ __('No support tickets') }}</p>
                </div>
            </x-admin.mobile.list>
        @endif
    </div>

    {{-- DESKTOP (md+) --}}
    <div class="hidden md:block border border-border bg-white p-6 shadow-sm">
        <div class="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
            <div></div>
            <div class="admin-toolbar flex flex-wrap items-center gap-3">
                <span wire:loading wire:target="search,status,gotoPage,nextPage,previousPage" class="text-xs text-text-muted">{{ __('Loading…') }}</span>
                <label class="sr-only" for="ticket-search">{{ __('Search') }}</label>
                <input id="ticket-search" type="search" wire:model.live.debounce.300ms="search" placeholder="{{ __('Search reference, subject, or member…') }}" class="w-56 border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/30">

                <div class="flex items-center gap-2">
                    <label class="text-xs font-semibold uppercase tracking-wide text-text-muted" for="ticket-status">{{ __('Status') }}</label>
                    <x-admin.select id="ticket-status" wire:model="status" class=" border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/30">
                        @foreach ($statuses as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </x-admin.select>
                </div>

            </div>
        </div>

        <div class="mt-6 overflow-x-auto">
            <table class="admin-table--cards min-w-full divide-y divide-border text-sm">
                <thead class="bg-surface-2 text-xs uppercase tracking-wide text-text-muted">
                    <tr>
                        <th class="px-4 py-3 text-left">{{ __('Reference') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('Subject') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('Member') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('Assigned') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('Status') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('Updated') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('Actions') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border bg-white">
                    @forelse ($tickets as $ticket)
                        <tr>
                            <td data-label="{{ __('Reference') }}" class="px-4 py-3 font-semibold text-text">{{ $ticket->reference }}</td>
                            <td data-label="{{ __('Subject') }}" class="px-4 py-3 text-text">{{ $ticket->subject }}</td>
                            <td data-label="{{ __('Member') }}" class="px-4 py-3 text-text-muted">{{ $ticket->user?->name ?? __('Unknown') }}</td>
                            <td data-label="{{ __('Assigned') }}" class="px-4 py-3 text-text-muted">{{ $ticket->assignedAdmin?->name ?? '—' }}</td>
                            <td data-label="{{ __('Status') }}" class="px-4 py-3">
                                @php
                                    $statusLabel = $statuses[$ticket->status] ?? ucfirst(str_replace('_', ' ', $ticket->status));
                                    $statusClass = $statusBadges[$ticket->status] ?? 'bg-surface-2 text-text-muted';
                                @endphp
                                <span class="inline-flex px-3 py-1 text-xs font-semibold {{ $statusClass }}">{{ $statusLabel }}</span>
                            </td>
                            <td data-label="{{ __('Updated') }}" class="px-4 py-3 text-text-muted">{{ optional($ticket->updated_at)->format('Y-m-d H:i') }}</td>
                            <td data-actions class="px-4 py-3">
                                <a href="{{ route('admin.support.tickets.show', $ticket) }}" class="text-sm font-semibold text-brand-primary hover:underline">{{ __('View') }}</a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7">
                                <x-admin.empty-state icon="ph-ticket" title="No support tickets" description="No tickets match your current filters." />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

    </div>

    <div class="mt-4">
        {{ $tickets->links() }}
    </div>
</div>
