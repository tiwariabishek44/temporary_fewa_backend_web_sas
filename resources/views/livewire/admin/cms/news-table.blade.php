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
        <div class="am-caption">{{ trans_choice(':count article|:count articles', $newsItems->total(), ['count' => $newsItems->total()]) }}</div>
        @if ($newsItems->isNotEmpty())
            <x-admin.mobile.list>
                @foreach ($newsItems as $mItem)
                    @php
                        $mStatus = $mItem->publish_status;
                        $mVariant = match ($mStatus) {
                            'published' => 'success',
                            'archived' => 'muted',
                            default => 'info',
                        };
                        $mSub = $mItem->published_at
                            ? $mItem->published_at->format('Y-m-d')
                            : __('news.admin.status.'.$mStatus);
                    @endphp
                    <x-admin.mobile.list-row
                        :href="route('admin.cms.news.edit', $mItem)"
                        :title="$mItem->localizedTitle(app()->getLocale())"
                        :subtitle="$mSub"
                        :status="$mVariant"
                        :status-label="__('news.admin.status.'.$mStatus)" />
                @endforeach
            </x-admin.mobile.list>
        @else
            <x-admin.mobile.list>
                <div class="am-empty">
                    <i aria-hidden="true" class="ph ph-newspaper text-3xl"></i>
                    <p class="text-sm">{{ __('No news articles found') }}</p>
                </div>
            </x-admin.mobile.list>
        @endif
    </div>

    {{-- Table --}}
    <div class="hidden md:block overflow-x-auto">
        <table class="admin-table--cards min-w-full divide-y divide-border text-sm">
            <thead class="bg-surface-alt text-xs uppercase tracking-wide text-text-muted">
                <tr>
                    <th class="px-4 py-3 text-left">{{ __('news.admin.table.title') }}</th>
                    <th class="px-4 py-3 text-left">{{ __('news.admin.table.status') }}</th>
                    <th class="px-4 py-3 text-left">{{ __('news.admin.table.featured') }}</th>
                    <th class="px-4 py-3 text-left">{{ __('news.admin.table.published_at') }}</th>
                    <th class="px-4 py-3 text-left">{{ __('news.admin.table.author') }}</th>
                    <th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-border">
                @forelse ($newsItems as $item)
                    <tr class="hover:bg-surface-alt/50">
                        <td data-label="{{ __('news.admin.table.title') }}" class="px-4 py-3 align-top">
                            <div class="font-semibold text-text">{{ $item->localizedTitle(app()->getLocale()) }}</div>
                            <div class="text-xs text-text-muted">{{ $item->slug }}</div>
                        </td>
                        <td data-label="{{ __('news.admin.table.status') }}" class="px-4 py-3 align-top">
                            <x-admin.status-badge :status="$item->publish_status" :label="__('news.admin.status.'.$item->publish_status)" />
                        </td>
                        <td data-label="{{ __('news.admin.table.featured') }}" class="px-4 py-3 align-top">
                            <button
                                type="button"
                                wire:click="toggleFeatured({{ $item->id }})"
                                class="inline-flex items-center border border-border px-2 py-1 text-xs font-semibold {{ $item->is_featured ? 'bg-brand-primary/10 text-brand-primary' : 'text-text-muted hover:text-text' }}"
                            >
                                {{ $item->is_featured ? __('news.admin.table.featured_yes') : __('news.admin.table.featured_no') }}
                            </button>
                        </td>
                        <td data-label="{{ __('news.admin.table.published_at') }}" class="px-4 py-3 align-top text-xs text-text-muted">
                            {{ optional($item->published_at)?->format('Y-m-d H:i') ?? '—' }}
                        </td>
                        <td data-label="{{ __('news.admin.table.author') }}" class="px-4 py-3 align-top text-xs text-text-muted">
                            {{ optional($item->author)?->name ?? '—' }}
                        </td>
                        <td data-actions class="px-4 py-3 align-top text-right">
                            <div class="flex items-center justify-end gap-2 text-xs font-semibold">
                                <a href="{{ route('admin.cms.news.edit', $item) }}" class="text-brand-primary hover:underline">{{ __('news.admin.actions.edit') }}</a>
                                @if ($item->publish_status === 'draft')
                                    <button type="button" wire:click="publish({{ $item->id }})" class="text-status-success hover:underline">{{ __('news.admin.actions.publish') }}</button>
                                @elseif ($item->publish_status === 'published')
                                    <button type="button" wire:click="archive({{ $item->id }})" wire:confirm="{{ __('common.confirm_archive') }}" class="text-status-warning hover:underline">{{ __('news.admin.actions.archive') }}</button>
                                @elseif ($item->publish_status === 'archived')
                                    <button type="button" wire:click="markDraft({{ $item->id }})" class="text-text-muted hover:underline">{{ __('news.admin.actions.restore_draft') }}</button>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6">
                            <x-admin.empty-state icon="ph-newspaper" title="No news articles found" description="Try adjusting your search or filters." />
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="border-t border-border">
        <x-pagination.summary :paginator="$newsItems" class="px-4 py-3" />
    </div>
</div>
