<div class="space-y-6">
    @if ($hasLoadError)
        <x-admin.table-error />
    @endif

    {{-- MOBILE (md:hidden): house style search + grouped list --}}
    <div class="md:hidden">
        <x-admin.mobile.search wire:model.live.debounce.300ms="search" :placeholder="__('media.admin.albums.filters.search_placeholder')" class="mb-3" />

        <div class="am-caption">{{ trans_choice(':count album|:count albums', $albums->total(), ['count' => $albums->total()]) }}</div>

        @if ($albums->isNotEmpty())
            <x-admin.mobile.list>
                @foreach ($albums as $mAlbum)
                    @php
                        $mName = app()->getLocale() === 'ne' && $mAlbum->title_ne ? $mAlbum->title_ne : $mAlbum->title_en;
                        $mSub = trans_choice(':count image|:count images', $mAlbum->active_items_count, ['count' => $mAlbum->active_items_count]);
                        $mCover = $mAlbum->coverFile ? Storage::disk($mAlbum->coverFile->disk)->url($mAlbum->coverFile->path) : null;
                        $mVariant = match ($mAlbum->publish_status) {
                            'published' => 'success',
                            'draft' => 'info',
                            default => 'muted',
                        };
                        $mStatusLabel = __('media.admin.albums.labels.'.$mAlbum->publish_status);
                    @endphp
                    <x-admin.mobile.list-row
                        :href="route('admin.media.albums.edit', $mAlbum)"
                        :title="$mName"
                        :subtitle="$mSub"
                        :avatar-url="$mCover"
                        :status="$mVariant"
                        :status-label="$mStatusLabel" />
                @endforeach
            </x-admin.mobile.list>
        @else
            <x-admin.mobile.list>
                <div class="am-empty">
                    <i aria-hidden="true" class="ph ph-images text-3xl"></i>
                    <p class="text-sm">{{ __('No albums found') }}</p>
                </div>
            </x-admin.mobile.list>
        @endif
    </div>

    <x-admin.mobile.fab :href="route('admin.media.albums.create')" icon="plus" :label="__('media.admin.albums.actions.create')" class="md:hidden" />

    {{-- DESKTOP (md+): header, search, filters, table --}}
    <div class="hidden md:block border border-border bg-white shadow-sm">
        {{-- Header: Title + Action Button --}}
        <div class="flex flex-wrap items-center justify-between gap-3 px-3 py-2">
            <div class="flex items-center gap-4">
                <span class="inline-flex items-center px-1 py-1.5 text-sm font-semibold border-b-2 border-brand-primary text-brand-primary">
                    {{ __('Media Gallery') }}
                </span>
            </div>
            <div class="flex items-center gap-2">
                <a href="{{ route('admin.media.albums.create') }}"
                    class="inline-flex items-center gap-2 bg-brand-primary px-3 py-1.5 text-sm font-semibold text-white transition hover:bg-brand-primary/90 focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    {{ __('media.admin.albums.actions.create') }}
                </a>
            </div>
        </div>

        <div class="border-t border-border"></div>

        {{-- Search --}}
        <div class="admin-toolbar flex flex-wrap items-center justify-end gap-3 px-3 py-2">
            <input type="search" wire:model.live.debounce.300ms="search" placeholder="{{ __('media.admin.albums.filters.search_placeholder') }}"
                class="w-full border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40 md:w-64">
        </div>

        <div class="border-t border-border"></div>

        {{-- Filters --}}
        <div class="grid gap-3 px-3 py-2 md:grid-cols-2">
            <div class="space-y-1">
                <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('media.admin.albums.filters.status') }}</label>
                <x-admin.select wire:model.live.debounce.150ms="status"
                    class="w-full border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    <option value="">{{ __('media.admin.albums.filters.status_all') }}</option>
                    <option value="draft">{{ __('media.admin.albums.labels.draft') }}</option>
                    <option value="published">{{ __('media.admin.albums.labels.published') }}</option>
                    <option value="archived">{{ __('media.admin.albums.labels.archived') }}</option>
                </x-admin.select>
            </div>
            <div class="space-y-1">
                <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('media.admin.albums.filters.featured') }}</label>
                <x-admin.select wire:model.live.debounce.150ms="featured"
                    class="w-full border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    <option value="">{{ __('media.admin.albums.filters.featured_all') }}</option>
                    <option value="featured">{{ __('media.admin.albums.labels.featured') }}</option>
                    <option value="not_featured">{{ __('media.admin.albums.labels.not_featured') }}</option>
                </x-admin.select>
            </div>
        </div>

        <div class="border-t border-border"></div>

        {{-- Table --}}
        <div class="relative overflow-x-auto">
            <div wire:loading.flex wire:target="search,status,featured,gotoPage,nextPage,previousPage" class="absolute inset-0 z-10 items-center justify-center bg-white/60">
                <svg class="h-5 w-5 animate-spin text-brand-primary" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
                </svg>
            </div>
            <table class="admin-table--cards min-w-full divide-y divide-border text-sm">
                <thead class="bg-surface-alt text-xs uppercase tracking-wide text-text-muted">
                    <tr>
                        <th class="px-4 py-3 text-left">{{ __('media.admin.albums.table.album') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('media.admin.albums.table.items') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('media.admin.albums.table.status') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('media.admin.albums.table.updated') }}</th>
                        <th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    @forelse ($albums as $album)
                        <tr class="hover:bg-surface-alt/50">
                            <td data-label="{{ __('media.admin.albums.table.album') }}" class="px-4 py-3 align-top">
                                <div class="flex items-start gap-3">
                                    <div class="h-14 w-14 overflow-hidden border border-border bg-surface">
                                        @if ($album->coverFile)
                                            <img src="{{ Storage::disk($album->coverFile->disk)->url($album->coverFile->path) }}" alt="{{ $album->title_en }}" class="h-full w-full object-cover">
                                        @else
                                            <div class="flex h-full w-full items-center justify-center bg-surface-2 text-base font-semibold text-text-muted">
                                                {{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($album->title_en, 0, 1)) }}
                                            </div>
                                        @endif
                                    </div>
                                    <div class="space-y-1">
                                        <p class="font-semibold text-text">{{ app()->getLocale() === 'ne' && $album->title_ne ? $album->title_ne : $album->title_en }}</p>
                                        <p class="text-xs text-text-muted">{{ \Illuminate\Support\Str::limit($album->description_en ?? '', 80) }}</p>
                                        @if ($album->is_featured)
                                            <span class="inline-flex items-center bg-brand-primary/10 px-2 py-0.5 text-[10px] font-semibold uppercase tracking-wider text-brand-primary">
                                                {{ __('media.admin.albums.labels.featured') }}
                                            </span>
                                        @endif
                                    </div>
                                </div>
                            </td>
                            <td data-label="{{ __('media.admin.albums.table.items') }}" class="px-4 py-3 align-top text-text">{{ $album->active_items_count }}</td>
                            <td data-label="{{ __('media.admin.albums.table.status') }}" class="px-4 py-3 align-top">
                                <span class="inline-flex items-center px-2 py-1 text-xs font-semibold bg-surface-2 text-text-muted">
                                    {{ __('media.admin.albums.labels.'. $album->publish_status) }}
                                </span>
                            </td>
                            <td data-label="{{ __('media.admin.albums.table.updated') }}" class="px-4 py-3 align-top text-text-muted">
                                {{ optional($album->updated_at)->diffForHumans() }}
                            </td>
                            <td data-actions class="px-4 py-3 align-top text-right">
                                <div class="flex flex-wrap items-center justify-end gap-3">
                                    <button type="button" wire:click="toggleFeatured({{ $album->id }})" class="text-text-muted hover:text-text">
                                        {{ $album->is_featured ? __('media.admin.albums.actions.unfeature') : __('media.admin.albums.actions.feature') }}
                                    </button>
                                    <x-admin.select wire:change="changeStatus({{ $album->id }}, $event.target.value)" class="border border-border px-2 py-1 text-xs text-text focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                        <option value="draft" @selected($album->publish_status === 'draft')>{{ __('media.admin.albums.labels.draft') }}</option>
                                        <option value="published" @selected($album->publish_status === 'published')>{{ __('media.admin.albums.labels.published') }}</option>
                                        <option value="archived" @selected($album->publish_status === 'archived')>{{ __('media.admin.albums.labels.archived') }}</option>
                                    </x-admin.select>
                                    <a href="{{ route('admin.media.albums.edit', $album) }}" class="text-brand-primary hover:underline">
                                        {{ __('media.admin.albums.actions.edit') }}
                                    </a>
                                    <button type="button"
                                        wire:click="deleteAlbum({{ $album->id }})"
                                        onclick="if(!confirm('{{ __('media.admin.albums.actions.delete_confirm') }}')) { event.stopImmediatePropagation(); }"
                                        class="text-status-danger hover:text-status-danger/80">
                                        {{ __('media.admin.albums.actions.delete') }}
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5">
                                <x-admin.empty-state icon="ph-images" title="No albums found" description="Try adjusting your filters." />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

    </div>

    <div class="border-t border-border">
        <x-pagination.summary :paginator="$albums" class="px-4 py-3" />
    </div>
</div>
