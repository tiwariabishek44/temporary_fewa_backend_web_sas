<div class="space-y-6">
    @if ($hasLoadError)
        <x-admin.table-error />
    @endif

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="text-lg font-semibold text-text">{{ $event->localizedTitle(app()->getLocale()) }}</h2>
            <p class="text-sm text-text-muted">{{ $event->starts_at->format('Y-m-d H:i') }} &mdash; {{ $event->localizedVenue(app()->getLocale()) ?? __('events.admin.registrations.no_venue') }}</p>
        </div>
        <a href="{{ route('admin.cms.events.edit', $event) }}" class="text-sm font-semibold text-brand-primary hover:underline">
            &larr; {{ __('events.admin.actions.back_to_event') }}
        </a>
    </div>

    {{-- Summary Cards --}}
    <div class="grid grid-cols-2 gap-3 md:grid-cols-4">
        <div class="border border-border bg-white p-4 text-center">
            <div class="text-2xl font-bold text-text">{{ $counts['total'] }}</div>
            <div class="text-xs text-text-muted">{{ __('events.admin.registrations.total') }}</div>
        </div>
        <div class="border border-border bg-white p-4 text-center">
            <div class="text-2xl font-bold text-status-success">{{ $counts['registered'] }}</div>
            <div class="text-xs text-text-muted">{{ __('events.admin.registrations.status_registered') }}</div>
        </div>
        <div class="border border-border bg-white p-4 text-center">
            <div class="text-2xl font-bold text-brand-primary">{{ $counts['attended'] }}</div>
            <div class="text-xs text-text-muted">{{ __('events.admin.registrations.status_attended') }}</div>
        </div>
        <div class="border border-border bg-white p-4 text-center">
            <div class="text-2xl font-bold text-text-muted">{{ $counts['cancelled'] }}</div>
            <div class="text-xs text-text-muted">{{ __('events.admin.registrations.status_cancelled') }}</div>
        </div>
    </div>

    {{-- MOBILE (md:hidden): house style --}}
    <div class="md:hidden">
        <x-admin.mobile.search wire:model.live.debounce.300ms="search" :placeholder="__('events.admin.registrations.filters.search_placeholder')" class="mb-3" />

        <div class="am-caption">{{ trans_choice(':count registration|:count registrations', $registrations->total(), ['count' => $registrations->total()]) }}</div>

        @if ($registrations->isNotEmpty())
            <x-admin.mobile.list>
                @foreach ($registrations as $registration)
                    @php
                        $mVariant = match ($registration->status) {
                            'attended' => 'info',
                            'registered' => 'success',
                            'cancelled' => 'muted',
                            default => 'muted',
                        };
                    @endphp
                    <x-admin.mobile.list-row
                        :title="$registration->user?->name ?? '—'"
                        :subtitle="$registration->user?->email ?? $registration->registered_at?->format('Y-m-d H:i')"
                        :status="$mVariant"
                        :status-label="__('events.admin.registrations.status_'.$registration->status)"
                        :chevron="false" />
                @endforeach
            </x-admin.mobile.list>
        @else
            <x-admin.mobile.list>
                <div class="am-empty">
                    <i aria-hidden="true" class="ph ph-ticket text-3xl"></i>
                    <p class="text-sm">{{ __('events.admin.registrations.table.empty') }}</p>
                </div>
            </x-admin.mobile.list>
        @endif
    </div>

    {{-- Filters --}}
    <section class="hidden md:block border border-border bg-white p-4 shadow-sm">
        <div class="grid gap-4 md:grid-cols-3">
            <div>
                <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('events.admin.registrations.filters.search') }}</label>
                <input
                    type="search"
                    wire:model.live.debounce.300ms="search"
                    placeholder="{{ __('events.admin.registrations.filters.search_placeholder') }}"
                    class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                >
            </div>
            <div>
                <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('events.admin.registrations.filters.status') }}</label>
                <x-admin.select
                    wire:model.live.debounce.150ms="status"
                    class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                >
                    <option value="all">{{ __('events.admin.registrations.filters.status_all') }}</option>
                    <option value="registered">{{ __('events.admin.registrations.status_registered') }}</option>
                    <option value="attended">{{ __('events.admin.registrations.status_attended') }}</option>
                    <option value="cancelled">{{ __('events.admin.registrations.status_cancelled') }}</option>
                </x-admin.select>
            </div>
        </div>
    </section>

    {{-- Table --}}
    <section class="hidden md:block border border-border bg-white shadow-sm">
        <div class="relative overflow-x-auto">
            <div wire:loading.flex wire:target="search,status,gotoPage,nextPage,previousPage" class="absolute inset-0 z-10 items-center justify-center bg-white/60">
                <svg class="h-5 w-5 animate-spin text-brand-primary" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
                </svg>
            </div>
            <table class="admin-table--cards min-w-full divide-y divide-border text-sm">
                <thead class="bg-surface">
                    <tr>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('events.admin.registrations.table.name') }}</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('events.admin.registrations.table.email') }}</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('events.admin.registrations.table.registered_at') }}</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('events.admin.registrations.table.status') }}</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('events.admin.registrations.table.notes') }}</th>
                        <th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    @forelse ($registrations as $registration)
                        <tr class="hover:bg-surface-2/60">
                            <td data-label="{{ __('events.admin.registrations.table.name') }}" class="px-4 py-3 text-sm font-medium text-text">
                                {{ $registration->user?->name ?? '—' }}
                            </td>
                            <td data-label="{{ __('events.admin.registrations.table.email') }}" class="px-4 py-3 text-sm text-text-muted">
                                {{ $registration->user?->email ?? '—' }}
                            </td>
                            <td data-label="{{ __('events.admin.registrations.table.registered_at') }}" class="px-4 py-3 text-xs text-text-muted">
                                {{ $registration->registered_at->format('Y-m-d H:i') }}
                            </td>
                            <td data-label="{{ __('events.admin.registrations.table.status') }}" class="px-4 py-3">
                                <span class="inline-flex items-center px-2.5 py-0.5 text-xs font-semibold
                                    {{ $registration->status === 'attended' ? 'bg-brand-primary/10 text-brand-primary' : ($registration->status === 'registered' ? 'bg-status-success/10 text-status-success' : 'bg-surface-2 text-text-muted') }}">
                                    {{ __('events.admin.registrations.status_'.$registration->status) }}
                                </span>
                            </td>
                            <td data-label="{{ __('events.admin.registrations.table.notes') }}" class="px-4 py-3 text-xs text-text-muted max-w-48 truncate">
                                {{ $registration->notes ?? '—' }}
                            </td>
                            <td data-actions class="px-4 py-3 text-right">
                                <div class="flex items-center justify-end gap-2 text-xs font-semibold">
                                    @if ($registration->status === 'registered')
                                        <button type="button" wire:click="markAttended({{ $registration->id }})" class="text-brand-primary hover:underline">
                                            {{ __('events.admin.registrations.actions.mark_attended') }}
                                        </button>
                                        <button type="button" wire:click="markCancelled({{ $registration->id }})" class="text-text-muted hover:underline">
                                            {{ __('events.admin.registrations.actions.cancel') }}
                                        </button>
                                    @elseif ($registration->status === 'cancelled')
                                        <button type="button" wire:click="markRegistered({{ $registration->id }})" class="text-status-success hover:underline">
                                            {{ __('events.admin.registrations.actions.restore') }}
                                        </button>
                                    @elseif ($registration->status === 'attended')
                                        <span class="text-text-muted">{{ __('events.admin.registrations.actions.attended') }}</span>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6">
                                <x-admin.empty-state icon="ph-ticket" :title="__('events.admin.registrations.table.empty')" description="No registrations match the current filters." />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <x-pagination.summary :paginator="$registrations" class="border-t border-border px-4 py-3" />
    </section>
</div>
