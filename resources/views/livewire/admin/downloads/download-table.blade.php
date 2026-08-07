<div class="space-y-4">
    {{-- MOBILE (md:hidden): house style --}}
    <div class="md:hidden">
        <x-admin.mobile.search wire:model.live.debounce.300ms="search" :placeholder="__('downloads.admin.search_placeholder')" class="mb-3" />
        <div class="am-caption">{{ trans_choice(':count file|:count files', $downloads->total(), ['count' => $downloads->total()]) }}</div>
        @if ($downloads->isNotEmpty())
            <x-admin.mobile.list>
                @foreach ($downloads as $mItem)
                    @php
                        $mStatus = $mItem->publish_status;
                        $mVariant = match ($mStatus) {
                            'published' => 'success',
                            'archived' => 'muted',
                            default => 'info',
                        };
                        $mFile = $mItem->file?->original_name;
                        $mSub = $mFile ?: __('downloads.admin.table.downloads') . ': ' . $mItem->download_count;
                    @endphp
                    <x-admin.mobile.list-row
                        :href="route('admin.downloads.edit', $mItem)"
                        :title="$mItem->title_en"
                        :subtitle="$mSub"
                        :status="$mVariant"
                        :status-label="__('downloads.admin.status.'.$mStatus)" />
                @endforeach
            </x-admin.mobile.list>
        @else
            <x-admin.mobile.list>
                <div class="am-empty">
                    <i aria-hidden="true" class="ph ph-download-simple text-3xl"></i>
                    <p class="text-sm">{{ __('downloads.admin.empty') }}</p>
                </div>
            </x-admin.mobile.list>
        @endif
    </div>

    {{-- DESKTOP (md+): filters + table --}}
    <div class="hidden md:block space-y-4">
    {{-- Filters --}}
    <div class="admin-toolbar flex flex-col gap-3 sm:flex-row sm:items-center">
        <div class="relative flex-1">
            <input type="text"
                wire:model.live.debounce.300ms="search"
                placeholder="{{ __('downloads.admin.search_placeholder') }}"
                class="w-full rounded-lg border border-border bg-white py-2.5 pl-10 pr-4 text-sm focus:border-brand-primary focus:ring-1 focus:ring-brand-primary">
            <svg class="absolute left-3 top-3 h-4 w-4 text-text-muted" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
            </svg>
            <svg wire:loading wire:target="search,statusFilter,gotoPage,previousPage,nextPage" class="absolute right-3 top-3 h-4 w-4 animate-spin text-brand-primary" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
            </svg>
        </div>
        <x-admin.select wire:model.live="statusFilter"
            class="rounded-lg border border-border bg-white px-4 py-2.5 text-sm focus:border-brand-primary focus:ring-1 focus:ring-brand-primary">
            <option value="all">{{ __('downloads.admin.filters.all') }}</option>
            <option value="draft">{{ __('downloads.admin.filters.draft') }}</option>
            <option value="published">{{ __('downloads.admin.filters.published') }}</option>
            <option value="archived">{{ __('downloads.admin.filters.archived') }}</option>
        </x-admin.select>
    </div>

    {{-- Table --}}
    <div class="overflow-hidden rounded-lg border border-border bg-white shadow-sm">
        <table class="admin-table--cards min-w-full divide-y divide-border">
            <thead class="bg-surface">
                <tr>
                    <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('downloads.admin.table.title') }}</th>
                    <th class="hidden px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted sm:table-cell">{{ __('downloads.admin.table.file') }}</th>
                    <th class="hidden px-4 py-3 text-center text-xs font-semibold uppercase tracking-wide text-text-muted md:table-cell">{{ __('downloads.admin.table.downloads') }}</th>
                    <th class="px-4 py-3 text-center text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('downloads.admin.table.status') }}</th>
                    <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('downloads.admin.table.actions') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-border">
                @forelse ($downloads as $download)
                    <tr class="hover:bg-surface/50 transition">
                        <td data-label="{{ __('downloads.admin.table.title') }}" class="px-4 py-3">
                            <div class="text-sm font-semibold text-text">{{ $download->title_en }}</div>
                            @if ($download->title_ne)
                                <div class="text-xs text-text-muted">{{ $download->title_ne }}</div>
                            @endif
                        </td>
                        <td class="hidden px-4 py-3 sm:table-cell">
                            <div class="text-xs text-text-muted truncate max-w-[200px]">{{ $download->file?->original_name }}</div>
                            @if ($download->file?->size)
                                <div class="text-xs text-text-muted">{{ number_format($download->file->size / 1024, 0) }} KB</div>
                            @endif
                        </td>
                        <td class="hidden px-4 py-3 text-center md:table-cell">
                            <span class="text-sm text-text-muted">{{ $download->download_count }}</span>
                        </td>
                        <td data-label="{{ __('downloads.admin.table.status') }}" class="px-4 py-3 text-center">
                            @if ($download->publish_status === 'published')
                                <span class="inline-flex items-center rounded-full bg-status-success/10 px-2.5 py-0.5 text-xs font-medium text-status-success">{{ __('downloads.admin.status.published') }}</span>
                            @elseif ($download->publish_status === 'draft')
                                <span class="inline-flex items-center rounded-full bg-status-warning/10 px-2.5 py-0.5 text-xs font-medium text-status-warning">{{ __('downloads.admin.status.draft') }}</span>
                            @else
                                <span class="inline-flex items-center rounded-full bg-surface px-2.5 py-0.5 text-xs font-medium text-text-muted">{{ __('downloads.admin.status.archived') }}</span>
                            @endif
                        </td>
                        <td data-actions class="px-4 py-3 text-right">
                            <div class="flex items-center justify-end gap-1">
                                <a href="{{ route('admin.downloads.edit', $download) }}"
                                   class="rounded p-1.5 text-text-muted transition hover:bg-surface hover:text-brand-primary"
                                   title="{{ __('common.edit') }}"
                                   wire:navigate>
                                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                                    </svg>
                                </a>
                                @if ($download->publish_status !== 'published')
                                    <button wire:click="publish({{ $download->id }})"
                                        wire:confirm="{{ __('downloads.admin.confirm.publish') }}"
                                        class="rounded p-1.5 text-text-muted transition hover:bg-status-success/10 hover:text-status-success"
                                        title="{{ __('downloads.admin.actions.publish') }}">
                                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                                        </svg>
                                    </button>
                                @endif
                                @if ($download->publish_status === 'published')
                                    <button wire:click="archive({{ $download->id }})"
                                        wire:confirm="{{ __('downloads.admin.confirm.archive') }}"
                                        class="rounded p-1.5 text-text-muted transition hover:bg-surface hover:text-text"
                                        title="{{ __('downloads.admin.actions.archive') }}">
                                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 8h14M5 8a2 2 0 110-4h14a2 2 0 110 4M5 8v10a2 2 0 002 2h10a2 2 0 002-2V8m-9 4h4"/>
                                        </svg>
                                    </button>
                                @endif
                                <button wire:click="deleteDownload({{ $download->id }})"
                                    wire:confirm="{{ __('downloads.admin.confirm.delete') }}"
                                    class="rounded p-1.5 text-text-muted transition hover:bg-status-danger/10 hover:text-status-danger"
                                    title="{{ __('common.delete') }}">
                                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                                    </svg>
                                </button>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5">
                            <x-admin.empty-state icon="ph-download-simple" :title="__('downloads.admin.empty')" description="Upload your first downloadable resource." />
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    </div>{{-- /desktop (hidden md:block) --}}

    @if ($downloads->hasPages())
        <div class="mt-4">
            {{ $downloads->links() }}
        </div>
    @endif
</div>
