<div class="space-y-6">
    {{-- MOBILE (md:hidden): house style header + search + grouped list --}}
    <div class="md:hidden">
        <a href="{{ route('admin.dashboard') }}" class="am-eyebrow inline-flex items-center gap-0.5">
            {{ __('nav.bottom.home') }}<i aria-hidden="true" class="ph ph-caret-right text-[12px] opacity-50"></i>
        </a>
        <h1 class="am-title mb-3">{{ __('ad_banner.ad_banners') }}</h1>

        <div class="mb-3">
            <x-admin.mobile.search wire:model.live.debounce.350ms="search" :placeholder="__('ad_banner.search_placeholder')" />
        </div>
        <div class="am-caption">{{ $banners->total() }}</div>

        @if ($banners->isNotEmpty())
            <x-admin.mobile.list>
                @foreach ($banners as $mBanner)
                    @php
                        $mTitle = $mBanner->title ?: __('ad_banner.untitled_banner', ['id' => $mBanner->id]);
                        if ($mBanner->isLiveAt()) {
                            $mStatus = 'success'; $mStatusLabel = __('ad_banner.badge_live');
                        } elseif (! $mBanner->is_active) {
                            $mStatus = 'muted'; $mStatusLabel = __('ad_banner.badge_inactive');
                        } elseif ($mBanner->show_until && $mBanner->show_until->isPast()) {
                            $mStatus = 'danger'; $mStatusLabel = __('ad_banner.badge_expired');
                        } elseif ($mBanner->show_from && $mBanner->show_from->isFuture()) {
                            $mStatus = 'info'; $mStatusLabel = __('ad_banner.badge_scheduled');
                        } else {
                            $mStatus = 'muted'; $mStatusLabel = '—';
                        }
                        $mImageUrl = $mBanner->image ? \Storage::disk($mBanner->image->disk)->url($mBanner->image->path) : null;
                        $mSubtitle = number_format($mBanner->impression_count).' '.__('ad_banner.views').' · '.number_format($mBanner->click_count).' '.__('ad_banner.clicks');
                    @endphp
                    <x-admin.mobile.list-row
                        :title="$mTitle"
                        :subtitle="$mSubtitle"
                        :avatar-url="$mImageUrl ?: null"
                        :status="$mStatus"
                        :status-label="$mStatusLabel"
                    >
                        @if ($canManage)
                            <button type="button" wire:click="openEdit({{ $mBanner->id }})" class="text-xs font-semibold text-brand-primary">
                                {{ __('ad_banner.edit') }}
                            </button>
                        @endif
                    </x-admin.mobile.list-row>
                @endforeach
            </x-admin.mobile.list>
        @else
            <x-admin.mobile.list>
                <div class="am-empty"><i class="ph ph-flag-banner text-3xl"></i><p class="text-sm">{{ __('ad_banner.no_banners_yet') }}</p></div>
            </x-admin.mobile.list>
        @endif
    </div>

    @if ($canManage)
        <x-admin.mobile.fab wire:click="openCreate" icon="plus" :label="__('ad_banner.new_ad_banner')" class="md:hidden" />
    @endif

    <header class="hidden md:flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
        <div>
            <h1 class="font-display text-2xl font-semibold text-text">{{ __('ad_banner.ad_banners') }}</h1>
            <p class="mt-1 text-sm text-text-muted">
                {{ __('ad_banner.intro') }}
            </p>
        </div>

        @if ($canManage)
            <button
                type="button"
                wire:click="openCreate"
                class="inline-flex items-center gap-2 bg-brand-primary px-3 py-1.5 text-sm font-semibold text-white transition hover:bg-brand-primary/90 focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
            >
                {{ __('ad_banner.new_ad_banner') }}
            </button>
        @endif
    </header>

    <section class="hidden md:block border border-border bg-white p-4 shadow-sm">
        <div class="grid gap-4 md:grid-cols-3">
            <div class="md:col-span-2">
                <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">
                    {{ __('ad_banner.search') }}
                </label>
                <input
                    type="search"
                    wire:model.live.debounce.350ms="search"
                    placeholder="{{ __('ad_banner.search_placeholder') }}"
                    class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                >
            </div>
            <div>
                <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">
                    {{ __('ad_banner.status') }}
                </label>
                <x-admin.select
                    wire:model.live="statusFilter"
                    class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                >
                    <option value="all">{{ __('ad_banner.filter_all') }}</option>
                    <option value="active">{{ __('ad_banner.filter_active') }}</option>
                    <option value="inactive">{{ __('ad_banner.filter_inactive') }}</option>
                </x-admin.select>
            </div>
        </div>
    </section>

    <section class="hidden md:block border border-border bg-white shadow-sm">
        <div class="relative overflow-x-auto">
            <div wire:loading.flex wire:target="search,statusFilter,gotoPage,nextPage,previousPage" class="absolute inset-0 z-10 items-center justify-center bg-white/60">
                <svg class="h-5 w-5 animate-spin text-brand-primary" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
                </svg>
            </div>
            <table class="min-w-full divide-y divide-border text-sm">
                <thead class="bg-surface">
                    <tr>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('ad_banner.col_banner') }}</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('ad_banner.col_targeting') }}</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('ad_banner.col_window') }}</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('ad_banner.col_stats') }}</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('ad_banner.col_status') }}</th>
                        <th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    @forelse ($banners as $banner)
                        <tr class="hover:bg-surface-2/60">
                            <td class="px-4 py-3 align-top">
                                <div class="flex items-start gap-3">
                                    <div class="h-16 w-24 flex-shrink-0 overflow-hidden bg-surface">
                                        @if ($banner->image)
                                            <img
                                                src="{{ \Storage::disk($banner->image->disk)->url($banner->image->path) }}"
                                                alt="{{ $banner->title ?: __('ad_banner.untitled_banner', ['id' => $banner->id]) }}"
                                                class="h-full w-full object-cover"
                                                style="aspect-ratio: 3 / 2;"
                                            >
                                        @else
                                            <div class="flex h-full w-full items-center justify-center text-xs text-text-muted">
                                                {{ __('ad_banner.no_image') }}
                                            </div>
                                        @endif
                                    </div>
                                    <div class="min-w-0 space-y-1">
                                        <div class="truncate font-semibold text-text">
                                            {{ $banner->title ?: __('ad_banner.untitled_banner', ['id' => $banner->id]) }}
                                        </div>
                                        <a href="{{ $banner->redirect_url }}" target="_blank" rel="noopener" class="block truncate text-xs font-semibold text-brand-primary hover:underline">
                                            {{ $banner->redirect_url }}
                                        </a>
                                    </div>
                                </div>
                            </td>
                            <td class="px-4 py-3 align-top">
                                <div class="flex flex-wrap gap-1">
                                    @foreach (($banner->target_pages ?? []) as $page)
                                        <span class="inline-flex items-center bg-brand-primary/10 px-2 py-0.5 text-xs font-semibold text-brand-primary">
                                            {{ $pageLabels[$page] ?? ucfirst($page) }}
                                        </span>
                                    @endforeach
                                    @if ($banner->show_as_overlay)
                                        <span class="inline-flex items-center bg-brand-primary/10 px-2 py-0.5 text-xs font-semibold text-brand-primary">
                                            {{ __('ad_banner.overlay') }}
                                        </span>
                                    @endif
                                    @if (empty($banner->target_pages) && ! $banner->show_as_overlay)
                                        <span class="text-xs italic text-text-muted">{{ __('ad_banner.no_placements') }}</span>
                                    @endif
                                </div>
                                <div class="mt-1 text-xs text-text-muted">
                                    @if ($banner->show_on_web) {{ __('ad_banner.web') }} @endif
                                    @if ($banner->show_on_web && $banner->show_on_mobile) · @endif
                                    @if ($banner->show_on_mobile) {{ __('ad_banner.mobile') }} @endif
                                </div>
                            </td>
                            <td class="px-4 py-3 align-top text-xs text-text-muted">
                                <div>
                                    <span class="font-semibold">{{ __('ad_banner.from') }}</span>
                                    {{-- Pre-existing bug found via Task 19c's tests: optional($x)?->copy()->... never
                                         short-circuits, since optional() always returns a truthy wrapper object even when
                                         $x is null -- ->setTimezone() then runs on the wrapper's null __call() result and
                                         throws. A plain nullsafe chain (?-> once, at the true source of the null) short-
                                         circuits the whole chain correctly, as PHP's nullsafe operator is documented to do. --}}
                                    {{ $banner->show_from?->copy()->setTimezone('Asia/Kathmandu')->format('Y-m-d H:i') ?? '—' }}
                                </div>
                                <div>
                                    <span class="font-semibold">{{ __('ad_banner.until') }}</span>
                                    {{ $banner->show_until?->copy()->setTimezone('Asia/Kathmandu')->format('Y-m-d H:i') ?? '—' }}
                                </div>
                            </td>
                            <td class="px-4 py-3 align-top text-xs text-text-muted">
                                <div><span class="font-semibold text-text">{{ number_format($banner->impression_count) }}</span> {{ __('ad_banner.views') }}</div>
                                <div><span class="font-semibold text-text">{{ number_format($banner->click_count) }}</span> {{ __('ad_banner.clicks') }}</div>
                                @if ($banner->show_as_overlay)
                                    <div><span class="font-semibold text-text">{{ number_format($banner->dismiss_count) }}</span> {{ __('ad_banner.dismisses') }}</div>
                                @endif
                            </td>
                            <td class="px-4 py-3 align-top">
                                @if ($banner->isLiveAt())
                                    <x-admin.status-badge status="live" :label="__('ad_banner.badge_live')" />
                                @elseif (! $banner->is_active)
                                    <x-admin.status-badge status="inactive" :label="__('ad_banner.badge_inactive')" />
                                @elseif ($banner->show_until && $banner->show_until->isPast())
                                    <x-admin.status-badge status="expired" :label="__('ad_banner.badge_expired')" />
                                @elseif ($banner->show_from && $banner->show_from->isFuture())
                                    <x-admin.status-badge status="scheduled" :label="__('ad_banner.badge_scheduled')" />
                                @else
                                    <x-admin.status-badge status="draft" label="—" />
                                @endif
                            </td>
                            <td class="px-4 py-3 align-top text-right">
                                <div class="flex items-center justify-end gap-3 text-xs font-semibold">
                                    @if ($canManage)
                                        <button type="button" wire:click="toggleActive({{ $banner->id }})" class="text-brand-primary hover:underline">
                                            {{ $banner->is_active ? __('ad_banner.pause') : __('ad_banner.activate') }}
                                        </button>
                                        <button type="button" wire:click="openEdit({{ $banner->id }})" class="text-brand-primary hover:underline">
                                            {{ __('ad_banner.edit') }}
                                        </button>
                                        <button
                                            type="button"
                                            wire:click="delete({{ $banner->id }})"
                                            wire:confirm="{{ __('ad_banner.confirm_delete') }}"
                                            class="text-status-danger hover:underline"
                                        >
                                            {{ __('ad_banner.delete') }}
                                        </button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6">
                                <x-admin.empty-state icon="ph-flag-banner" :title="__('ad_banner.no_banners_yet')" description="Upload your first ad banner to display in the app." />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <x-pagination.summary :paginator="$banners" class="border-t border-border px-4 py-3" />
    </section>

    @if ($showForm)
        <div class="fixed inset-0 z-[9999] flex items-start justify-center overflow-y-auto p-4 sm:p-8" wire:key="ad-banner-form" @keydown.escape.window="$wire.cancel()">
            <div class="fixed inset-0 bg-black/50 backdrop-blur-sm" wire:click="cancel"></div>
            <div class="relative z-10 w-full max-w-2xl border border-border bg-white shadow-2xl">
                <div class="flex items-center justify-between border-b border-border px-5 py-3">
                    <h2 class="font-display text-lg font-semibold text-text">
                        {{ $editingId ? __('ad_banner.edit_ad_banner') : __('ad_banner.new_ad_banner_heading') }}
                    </h2>
                    <button type="button" wire:click="cancel" class="text-text-muted transition hover:text-text" aria-label="{{ __('ad_banner.close') }}">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-5 w-5">
                            <path d="M6.28 5.22a.75.75 0 0 0-1.06 1.06L8.94 10l-3.72 3.72a.75.75 0 1 0 1.06 1.06L10 11.06l3.72 3.72a.75.75 0 1 0 1.06-1.06L11.06 10l3.72-3.72a.75.75 0 0 0-1.06-1.06L10 8.94 6.28 5.22Z"/>
                        </svg>
                    </button>
                </div>

                <form wire:submit="save" class="space-y-5 px-5 py-5">
                    <div class="space-y-3 border border-border bg-surface p-4">
                        <div class="flex items-center justify-between">
                            <h3 class="text-sm font-semibold text-text">{{ __('ad_banner.banner_image') }}</h3>
                            <span class="text-xs text-text-muted">{{ __('ad_banner.image_hint') }}</span>
                        </div>
                        <div class="grid gap-4 md:grid-cols-2">
                            <div class="border border-border bg-white p-3 text-center">
                                @if ($imagePreviewUrl)
                                    <img src="{{ $imagePreviewUrl }}" class="mx-auto w-full object-cover" style="aspect-ratio: 3 / 2;" alt="">
                                @else
                                    <div class="flex w-full items-center justify-center bg-surface text-xs text-text-muted" style="aspect-ratio: 3 / 2;">
                                        {{ __('ad_banner.no_preview') }}
                                    </div>
                                @endif
                            </div>
                            <x-image-cropper
                                name="imageUpload"
                                :aspect-ratio="3/2"
                                accept="image/jpeg,image/png,image/webp"
                                help="{{ __('ad_banner.cropper_help') }}"
                            />
                        </div>
                        @error('imageUpload') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('ad_banner.title_label') }}</label>
                        <input
                            type="text"
                            wire:model="title"
                            class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                        >
                        @error('title') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('ad_banner.redirect_url') }}</label>
                        <input
                            type="text"
                            wire:model="redirectUrl"
                            placeholder="{{ __('ad_banner.redirect_url_placeholder') }}"
                            class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                        >
                        <p class="mt-1 text-xs text-text-muted">{{ __('ad_banner.redirect_url_hint') }}</p>
                        @error('redirectUrl') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('ad_banner.show_from') }}</label>
                            <input
                                type="datetime-local"
                                wire:model="showFrom"
                                class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                            >
                            @error('showFrom') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('ad_banner.show_until') }}</label>
                            <input
                                type="datetime-local"
                                wire:model="showUntil"
                                class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                            >
                            @error('showUntil') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('ad_banner.target_pages') }}</label>
                        <div class="mt-2 grid grid-cols-2 gap-2 sm:grid-cols-3">
                            @foreach ($pages as $page)
                                <label class="inline-flex items-center gap-2 text-sm text-text">
                                    <input
                                        type="checkbox"
                                        value="{{ $page }}"
                                        wire:model="targetPages"
                                        class="h-4 w-4 border-border text-brand-primary focus:ring-brand-primary"
                                    >
                                    {{ $pageLabels[$page] ?? ucfirst($page) }}
                                </label>
                            @endforeach
                        </div>
                        @error('targetPages') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                    </div>

                    <div class="space-y-2 border border-border bg-surface p-4">
                        <label class="flex items-center gap-2 text-sm text-text">
                            <input type="checkbox" wire:model="showAsOverlay" class="h-4 w-4 border-border text-brand-primary focus:ring-brand-primary">
                            {{ __('ad_banner.show_as_overlay') }}
                        </label>
                        <label class="flex items-center gap-2 text-sm text-text">
                            <input type="checkbox" wire:model="showOnWeb" class="h-4 w-4 border-border text-brand-primary focus:ring-brand-primary">
                            {{ __('ad_banner.show_on_web') }}
                        </label>
                        <label class="flex items-center gap-2 text-sm text-text">
                            <input type="checkbox" wire:model="showOnMobile" class="h-4 w-4 border-border text-brand-primary focus:ring-brand-primary">
                            {{ __('ad_banner.show_on_mobile') }}
                        </label>
                        <label class="flex items-center gap-2 text-sm text-text">
                            <input type="checkbox" wire:model="isActive" class="h-4 w-4 border-border text-brand-primary focus:ring-brand-primary">
                            {{ __('ad_banner.active') }}
                        </label>
                    </div>

                    {{-- Sub-Orgs SP1 Phase B (Task 19c): share-scope control, mirrors event-form.blade.php --}}
                    @if ($suborgsEnabled)
                        <x-admin.suborg-share-scope
                            :share-scope="$shareScope"
                            :share-targets="$shareTargets"
                            :is-master-admin="$isMasterAdmin"
                            :scope-options="$shareScopeOptions"
                            :target-options="$shareTargetOptions"
                        />
                    @endif

                    <div class="flex justify-end gap-2 border-t border-border pt-4">
                        <button
                            type="button"
                            wire:click="cancel"
                            class="inline-flex items-center border border-border bg-white px-3 py-1.5 text-sm font-semibold text-text transition hover:bg-surface"
                        >
                            {{ __('ad_banner.cancel') }}
                        </button>
                        <button
                            type="submit"
                            wire:loading.attr="disabled"
                            class="inline-flex items-center gap-2 bg-brand-primary px-3 py-1.5 text-sm font-semibold text-white transition hover:bg-brand-primary/90 focus:outline-none focus:ring-2 focus:ring-brand-primary/40 disabled:opacity-60"
                        >
                            <span wire:loading.remove wire:target="save">{{ __('ad_banner.save') }}</span>
                            <span wire:loading wire:target="save">{{ __('ad_banner.saving') }}</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
