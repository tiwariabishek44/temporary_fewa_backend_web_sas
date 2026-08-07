<div class="relative">
    {{-- Loading overlay shown while the table refreshes (paginate / status actions) --}}
    <div wire:loading.flex class="absolute inset-0 z-10 items-center justify-center bg-white/60">
        <svg class="h-5 w-5 animate-spin text-brand-primary" viewBox="0 0 24 24" fill="none" aria-hidden="true">
            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
        </svg>
    </div>
    {{-- MOBILE (md:hidden): house style --}}
    <div class="md:hidden">
        <div class="am-caption">{{ trans_choice(':count release|:count releases', $pressReleases->total(), ['count' => $pressReleases->total()]) }}</div>
        @if ($pressReleases->isNotEmpty())
            <x-admin.mobile.list>
                @foreach ($pressReleases as $mItem)
                    @php
                        $mStatus = $mItem->publish_status;
                        $mVariant = match ($mStatus) {
                            'published' => 'success',
                            'archived' => 'muted',
                            default => 'info',
                        };
                        $mSub = $mItem->published_at
                            ? $mItem->published_at->format('Y-m-d')
                            : null;
                    @endphp
                    <x-admin.mobile.list-row
                        :href="route('admin.cms.press-releases.edit', $mItem)"
                        :title="$mItem->localizedTitle(app()->getLocale())"
                        :subtitle="$mSub"
                        :status="$mVariant"
                        :status-label="__('press_releases.admin.status.'.$mStatus)" />
                @endforeach
            </x-admin.mobile.list>
        @else
            <x-admin.mobile.list>
                <div class="am-empty">
                    <i aria-hidden="true" class="ph ph-newspaper text-3xl"></i>
                    <p class="text-sm">{{ __('No press releases found') }}</p>
                </div>
            </x-admin.mobile.list>
        @endif
    </div>

    {{-- Table --}}
    <div class="hidden md:block overflow-x-auto">
        <table class="admin-table--cards min-w-full divide-y divide-border text-sm">
            <thead class="bg-surface-alt text-xs uppercase tracking-wide text-text-muted">
                <tr>
                    <th class="px-4 py-3 text-left">{{ __('press_releases.admin.table.title') }}</th>
                    <th class="px-4 py-3 text-left">{{ __('press_releases.admin.table.status') }}</th>
                    <th class="px-4 py-3 text-left">{{ __('press_releases.admin.table.featured') }}</th>
                    <th class="px-4 py-3 text-left">{{ __('press_releases.admin.table.published_at') }}</th>
                    <th class="px-4 py-3 text-left">{{ __('press_releases.admin.table.author') }}</th>
                    <th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-border">
                @forelse ($pressReleases as $item)
                    <tr class="hover:bg-surface-alt/50">
                        <td data-label="{{ __('press_releases.admin.table.title') }}" class="px-4 py-3 align-top">
                            <div class="font-semibold text-text">{{ $item->localizedTitle(app()->getLocale()) }}</div>
                            <div class="text-xs text-text-muted">{{ $item->slug }}</div>
                        </td>
                        <td data-label="{{ __('press_releases.admin.table.status') }}" class="px-4 py-3 align-top">
                            <span class="inline-flex items-center px-2 py-1 text-xs font-semibold {{ $item->publish_status === 'published' ? 'bg-status-success/10 text-status-success' : ($item->publish_status === 'draft' ? 'bg-surface-alt text-text-muted' : 'bg-status-warning/10 text-status-warning') }}">
                                {{ __('press_releases.admin.status.'.$item->publish_status) }}
                            </span>
                        </td>
                        <td data-label="{{ __('press_releases.admin.table.featured') }}" class="px-4 py-3 align-top">
                            <button
                                type="button"
                                wire:click="toggleFeatured({{ $item->id }})"
                                class="inline-flex items-center border border-border px-2 py-1 text-xs font-semibold {{ $item->is_featured ? 'bg-brand-primary/10 text-brand-primary' : 'text-text-muted hover:text-text' }}"
                            >
                                {{ $item->is_featured ? __('press_releases.admin.table.featured_yes') : __('press_releases.admin.table.featured_no') }}
                            </button>
                        </td>
                        <td data-label="{{ __('press_releases.admin.table.published_at') }}" class="px-4 py-3 align-top text-xs text-text-muted">
                            {{ optional($item->published_at)?->format('Y-m-d H:i') ?? '—' }}
                        </td>
                        <td data-label="{{ __('press_releases.admin.table.author') }}" class="px-4 py-3 align-top text-xs text-text-muted">
                            {{ optional($item->author)?->name ?? '—' }}
                        </td>
                        <td data-actions class="px-4 py-3 align-top text-right">
                            <div class="flex items-center justify-end gap-2 text-xs font-semibold">
                                <a href="{{ route('admin.cms.press-releases.edit', $item) }}" class="text-brand-primary hover:underline">{{ __('press_releases.admin.actions.edit') }}</a>
                                @if ($item->publish_status === 'draft')
                                    <button type="button" wire:click="publish({{ $item->id }})" class="text-status-success hover:underline">{{ __('press_releases.admin.actions.publish') }}</button>
                                @elseif ($item->publish_status === 'published')
                                    <button type="button" wire:click="archive({{ $item->id }})" wire:confirm="{{ __('common.confirm_archive') }}" class="text-status-warning hover:underline">{{ __('press_releases.admin.actions.archive') }}</button>
                                @elseif ($item->publish_status === 'archived')
                                    <button type="button" wire:click="markDraft({{ $item->id }})" class="text-text-muted hover:underline">{{ __('press_releases.admin.actions.restore_draft') }}</button>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6">
                            <x-admin.empty-state icon="ph-newspaper" title="No press releases found" description="Try adjusting your search or filters." />
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="border-t border-border">
        <x-pagination.summary :paginator="$pressReleases" class="px-4 py-3" />
    </div>
</div>
