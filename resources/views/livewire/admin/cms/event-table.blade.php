<div>
    {{-- MOBILE (md:hidden): house style --}}
    <div class="md:hidden">
        <x-admin.mobile.search wire:model.live.debounce.300ms="search" :placeholder="__('events.admin.filters.search_placeholder')" class="mb-3" />
        <div class="am-caption">{{ trans_choice(':count event|:count events', $events->total(), ['count' => $events->total()]) }}</div>
        @if ($events->isNotEmpty())
            <x-admin.mobile.list>
                @foreach ($events as $mItem)
                    @php
                        $mStatus = $mItem->publish_status;
                        $mVariant = match ($mStatus) {
                            'published' => 'success',
                            'archived' => 'muted',
                            default => 'info',
                        };
                        $mVenue = $mItem->localizedVenue(app()->getLocale());
                        $mSub = trim($mItem->starts_at->format('Y-m-d') . ($mVenue ? ' · ' . $mVenue : ''));
                    @endphp
                    <x-admin.mobile.list-row
                        :href="route('admin.cms.events.edit', $mItem)"
                        :title="$mItem->localizedTitle(app()->getLocale())"
                        :subtitle="$mSub"
                        :status="$mVariant"
                        :status-label="__('events.admin.status.'.$mStatus)" />
                @endforeach
            </x-admin.mobile.list>
        @else
            <x-admin.mobile.list>
                <div class="am-empty">
                    <i aria-hidden="true" class="ph ph-calendar-blank text-3xl"></i>
                    <p class="text-sm">{{ __('No events found') }}</p>
                </div>
            </x-admin.mobile.list>
        @endif
    </div>

    {{-- DESKTOP (md+): toolbar, filters, table --}}
    <div class="hidden md:block">
    {{-- Search --}}
    <div class="admin-toolbar flex flex-wrap items-center justify-end gap-3 px-3 py-2">
        <input type="search" wire:model.live.debounce.300ms="search"
            placeholder="{{ __('events.admin.filters.search_placeholder') }}"
            class="w-full border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40 md:w-64">
    </div>

    <div class="border-t border-border"></div>

    {{-- Filters --}}
    <div class="grid gap-3 px-3 py-2 md:grid-cols-2">
        <div class="space-y-1">
            <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('events.admin.filters.status') }}</label>
            <x-admin.select wire:model.live.debounce.150ms="status">
                <option value="all">{{ __('events.admin.filters.status_all') }}</option>
                <option value="draft">{{ __('events.admin.filters.status_draft') }}</option>
                <option value="published">{{ __('events.admin.filters.status_published') }}</option>
                <option value="archived">{{ __('events.admin.filters.status_archived') }}</option>
            </x-admin.select>
        </div>
        <div class="space-y-1">
            <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('events.admin.filters.timeframe') }}</label>
            <x-admin.select wire:model.live.debounce.150ms="timeframe">
                <option value="all">{{ __('events.admin.filters.timeframe_all') }}</option>
                <option value="upcoming">{{ __('events.admin.filters.timeframe_upcoming') }}</option>
                <option value="past">{{ __('events.admin.filters.timeframe_past') }}</option>
            </x-admin.select>
        </div>
    </div>

    <div class="border-t border-border"></div>

    {{-- Table --}}
    <div class="relative overflow-x-auto">
        <div wire:loading.flex wire:target="search,status,timeframe,gotoPage,nextPage,previousPage" class="absolute inset-0 z-10 items-center justify-center bg-white/60">
            <svg class="h-5 w-5 animate-spin text-brand-primary" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
            </svg>
        </div>
        <table class="admin-table--cards min-w-full divide-y divide-border text-sm">
            <thead class="bg-surface-alt text-xs uppercase tracking-wide text-text-muted">
                <tr>
                    <th class="px-4 py-3 text-left">{{ __('events.admin.table.title') }}</th>
                    <th class="px-4 py-3 text-left">{{ __('events.admin.table.date') }}</th>
                    <th class="px-4 py-3 text-left">{{ __('events.admin.table.venue') }}</th>
                    <th class="px-4 py-3 text-left">{{ __('events.admin.table.status') }}</th>
                    <th class="px-4 py-3 text-left">{{ __('events.admin.table.featured') }}</th>
                    <th class="px-4 py-3 text-left">{{ __('events.admin.table.author') }}</th>
                    <th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-border">
                @forelse ($events as $item)
                    <tr class="hover:bg-surface-alt/50">
                        <td data-label="{{ __('events.admin.table.title') }}" class="px-4 py-3 align-top">
                            <div class="font-semibold text-text">{{ $item->localizedTitle(app()->getLocale()) }}</div>
                            <div class="text-xs text-text-muted">{{ $item->slug }}</div>
                        </td>
                        <td data-label="{{ __('events.admin.table.date') }}" class="px-4 py-3 align-top text-xs text-text-muted">
                            <div>{{ $item->starts_at->format('Y-m-d H:i') }}</div>
                            @if ($item->ends_at)
                                <div class="text-text-muted/70">{{ __('events.admin.table.to') }} {{ $item->ends_at->format('Y-m-d H:i') }}</div>
                            @endif
                        </td>
                        <td data-label="{{ __('events.admin.table.venue') }}" class="px-4 py-3 align-top text-xs text-text-muted">
                            {{ $item->localizedVenue(app()->getLocale()) ?? '—' }}
                        </td>
                        <td data-label="{{ __('events.admin.table.status') }}" class="px-4 py-3 align-top">
                            <x-admin.status-badge :status="$item->publish_status" :label="__('events.admin.status.'.$item->publish_status)" />
                        </td>
                        <td data-label="{{ __('events.admin.table.featured') }}" class="px-4 py-3 align-top">
                            <button
                                type="button"
                                wire:click="toggleFeatured({{ $item->id }})"
                                class="inline-flex items-center border border-border px-2 py-1 text-xs font-semibold {{ $item->is_featured ? 'bg-brand-primary/10 text-brand-primary' : 'text-text-muted hover:text-text' }}"
                            >
                                {{ $item->is_featured ? __('events.admin.table.featured_yes') : __('events.admin.table.featured_no') }}
                            </button>
                        </td>
                        <td data-label="{{ __('events.admin.table.author') }}" class="px-4 py-3 align-top text-xs text-text-muted">
                            {{ optional($item->author)?->name ?? '—' }}
                        </td>
                        <td data-actions class="px-4 py-3 align-top text-right">
                            <div class="flex items-center justify-end gap-2 text-xs font-semibold">
                                <a href="{{ route('admin.cms.events.edit', $item) }}" class="text-brand-primary hover:underline">{{ __('events.admin.actions.edit') }}</a>
                                <a href="{{ route('admin.cms.events.registrations', $item) }}" class="text-brand-primary hover:underline">{{ __('events.admin.actions.registrations') }}</a>
                                @if ($item->publish_status === 'draft')
                                    <button type="button" wire:click="publish({{ $item->id }})" class="text-status-success hover:underline">{{ __('events.admin.actions.publish') }}</button>
                                @elseif ($item->publish_status === 'published')
                                    <button type="button" wire:click="archive({{ $item->id }})" wire:confirm="{{ __('common.confirm_archive') }}" class="text-status-warning hover:underline">{{ __('events.admin.actions.archive') }}</button>
                                @elseif ($item->publish_status === 'archived')
                                    <button type="button" wire:click="markDraft({{ $item->id }})" class="text-text-muted hover:underline">{{ __('events.admin.actions.restore_draft') }}</button>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7">
                            <x-admin.empty-state icon="ph-calendar-blank" title="No events found" description="Try adjusting your search or filters." />
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    </div>{{-- /desktop (hidden md:block) --}}

    <div class="border-t border-border">
        <x-pagination.summary :paginator="$events" class="px-4 py-3" />
    </div>
</div>
