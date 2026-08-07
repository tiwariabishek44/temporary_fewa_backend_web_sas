<div class="space-y-6">
    <header class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
        <div>
            <h1 class="font-display text-2xl font-semibold text-text">{{ __('announcements.page_title') }}</h1>
            <p class="mt-1 text-sm text-text-muted">
                {{ __('announcements.page_subtitle') }}
            </p>
        </div>

        @if ($canManage)
            <button
                type="button"
                wire:click="openCreate"
                class="inline-flex items-center gap-2 bg-brand-primary px-3 py-1.5 text-sm font-semibold text-white transition hover:bg-brand-primary/90 focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
            >
                {{ __('announcements.new_announcement') }}
            </button>
        @endif
    </header>

    <section class="border border-border bg-white p-4 shadow-sm">
        <div class="grid gap-4 md:grid-cols-3">
            <div class="md:col-span-2">
                <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('announcements.search_label') }}</label>
                <input
                    type="search"
                    wire:model.live.debounce.350ms="search"
                    placeholder="{{ __('announcements.search_placeholder') }}"
                    class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                >
            </div>
            <div>
                <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('announcements.status_label') }}</label>
                <x-admin.select
                    wire:model.live="statusFilter"
                    class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                >
                    <option value="all">{{ __('announcements.status_all') }}</option>
                    <option value="active">{{ __('announcements.status_active') }}</option>
                    <option value="inactive">{{ __('announcements.status_inactive') }}</option>
                </x-admin.select>
            </div>
        </div>
    </section>

    <section class="border border-border bg-white shadow-sm">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-border text-sm">
                <thead class="bg-surface">
                    <tr>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('announcements.col_banner') }}</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('announcements.col_schedule') }}</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('announcements.col_order') }}</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('announcements.col_status') }}</th>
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
                                                alt=""
                                                class="h-full w-full object-cover"
                                            >
                                        @else
                                            <div class="flex h-full w-full items-center justify-center text-xs text-text-muted">
                                                {{ __('announcements.no_image') }}
                                            </div>
                                        @endif
                                    </div>
                                    <div class="min-w-0 space-y-1">
                                        <div class="font-semibold text-text">{{ $banner->title }}</div>
                                        @if ($banner->link_url)
                                            <a href="{{ $banner->link_url }}" target="_blank" rel="noopener" class="block truncate text-xs font-semibold text-brand-primary hover:underline">
                                                {{ $banner->link_url }}
                                            </a>
                                        @endif
                                        @if ($banner->pdf)
                                            <span class="inline-flex items-center bg-surface-alt px-2 py-0.5 text-xs font-semibold text-text-muted">{{ __('announcements.pdf_attached') }}</span>
                                        @endif
                                    </div>
                                </div>
                            </td>
                            <td class="px-4 py-3 align-top text-xs text-text-muted">
                                @if ($banner->starts_at || $banner->ends_at)
                                    <div>{{ __('announcements.schedule_from') }}: {{ $banner->starts_at ? $banner->starts_at->format('d M Y H:i') : '—' }}</div>
                                    <div>{{ __('announcements.schedule_to') }}: {{ $banner->ends_at ? $banner->ends_at->format('d M Y H:i') : '—' }}</div>
                                @else
                                    <span class="text-text-muted">{{ __('announcements.schedule_always') }}</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 align-top">
                                <span class="font-mono text-sm text-text">{{ $banner->display_order }}</span>
                            </td>
                            <td class="px-4 py-3 align-top">
                                @php
                                    $isLive = $banner->is_active
                                        && (! $banner->starts_at || $banner->starts_at->isPast())
                                        && (! $banner->ends_at || $banner->ends_at->isFuture());
                                @endphp
                                @if ($isLive)
                                    <x-admin.status-badge status="live">{{ __('announcements.badge_live') }}</x-admin.status-badge>
                                @elseif (! $banner->is_active)
                                    <x-admin.status-badge status="inactive">{{ __('announcements.badge_inactive') }}</x-admin.status-badge>
                                @elseif ($banner->ends_at && $banner->ends_at->isPast())
                                    <x-admin.status-badge status="expired">{{ __('announcements.badge_expired') }}</x-admin.status-badge>
                                @elseif ($banner->starts_at && $banner->starts_at->isFuture())
                                    <x-admin.status-badge status="scheduled">{{ __('announcements.badge_scheduled') }}</x-admin.status-badge>
                                @else
                                    <x-admin.status-badge status="inactive">—</x-admin.status-badge>
                                @endif
                            </td>
                            <td class="px-4 py-3 align-top text-right">
                                <div class="flex items-center justify-end gap-3 text-xs font-semibold">
                                    @if ($canManage)
                                        <button type="button" wire:click="toggleActive({{ $banner->id }})" class="text-brand-primary hover:underline">
                                            {{ $banner->is_active ? __('announcements.action_pause') : __('announcements.action_activate') }}
                                        </button>
                                        <button type="button" wire:click="openEdit({{ $banner->id }})" class="text-brand-primary hover:underline">
                                            {{ __('announcements.action_edit') }}
                                        </button>
                                        <button
                                            type="button"
                                            wire:click="delete({{ $banner->id }})"
                                            wire:confirm="{{ __('announcements.delete_confirm') }}"
                                            class="text-status-danger hover:underline"
                                        >
                                            {{ __('announcements.action_delete') }}
                                        </button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-4 py-8 text-center text-sm text-text-muted">
                                {{ __('announcements.empty_state') }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <x-pagination.summary :paginator="$banners" class="border-t border-border px-4 py-3" />
    </section>

    @if ($showForm)
        <div class="fixed inset-0 z-[9999] flex items-start justify-center overflow-y-auto p-4 sm:p-8" wire:key="announcement-banner-form" @keydown.escape.window="$wire.cancel()">
            <div class="fixed inset-0 bg-black/50 backdrop-blur-sm" wire:click="cancel"></div>
            <div class="relative z-10 w-full max-w-2xl border border-border bg-white shadow-2xl">
                <div class="flex items-center justify-between border-b border-border px-5 py-3">
                    <h2 class="font-display text-lg font-semibold text-text">
                        {{ $editingId ? __('announcements.form_edit_title') : __('announcements.form_new_title') }}
                    </h2>
                    <button type="button" wire:click="cancel" class="text-text-muted transition hover:text-text" aria-label="{{ __('announcements.form_close') }}">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-5 w-5">
                            <path d="M6.28 5.22a.75.75 0 0 0-1.06 1.06L8.94 10l-3.72 3.72a.75.75 0 1 0 1.06 1.06L10 11.06l3.72 3.72a.75.75 0 1 0 1.06-1.06L11.06 10l3.72-3.72a.75.75 0 0 0-1.06-1.06L10 8.94 6.28 5.22Z"/>
                        </svg>
                    </button>
                </div>

                <form wire:submit="save" class="space-y-5 px-5 py-5">

                    {{-- Title --}}
                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">
                            {{ __('announcements.field_title') }} <span class="text-status-danger">*</span>
                        </label>
                        <input
                            type="text"
                            wire:model="title"
                            maxlength="200"
                            class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                            placeholder="{{ __('announcements.field_title_placeholder') }}"
                        >
                        @error('title') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                    </div>

                    {{-- Image upload --}}
                    <div class="space-y-2 border border-border bg-surface p-4">
                        <div class="flex items-center justify-between">
                            <h3 class="text-sm font-semibold text-text">{{ __('announcements.field_banner_image') }}</h3>
                            <span class="text-xs text-text-muted">{{ __('announcements.field_banner_image_hint') }}</span>
                        </div>
                        @if ($imagePreviewUrl)
                            <img src="{{ $imagePreviewUrl }}" class="max-h-40 w-auto object-contain" alt="">
                        @endif
                        <input
                            type="file"
                            wire:model="imageUpload"
                            accept="image/jpeg,image/png,image/webp"
                            class="block w-full text-sm text-text-muted file:mr-3 file:border-0 file:bg-surface file:px-3 file:py-1 file:text-xs file:font-semibold file:text-brand-primary"
                        >
                        @error('imageUpload') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                    </div>

                    {{-- PDF upload --}}
                    <div class="space-y-2 border border-border bg-surface p-4">
                        <div class="flex items-center justify-between">
                            <h3 class="text-sm font-semibold text-text">{{ __('announcements.field_pdf_document') }}</h3>
                            <span class="text-xs text-text-muted">{{ __('announcements.field_pdf_document_hint') }}</span>
                        </div>
                        @if ($pdfPreviewUrl)
                            <p class="text-xs text-text-muted">{{ __('announcements.field_pdf_replace_hint') }}</p>
                        @endif
                        <input
                            type="file"
                            wire:model="pdfUpload"
                            accept="application/pdf"
                            class="block w-full text-sm text-text-muted file:mr-3 file:border-0 file:bg-surface file:px-3 file:py-1 file:text-xs file:font-semibold file:text-brand-primary"
                        >
                        @error('pdfUpload') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                    </div>

                    {{-- Link URL --}}
                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('announcements.field_link_url') }}</label>
                        <input
                            type="url"
                            wire:model="linkUrl"
                            maxlength="1024"
                            class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                            placeholder="{{ __('announcements.field_link_url_placeholder') }}"
                        >
                        @error('linkUrl') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                    </div>

                    {{-- Display order --}}
                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('announcements.field_display_order') }}</label>
                        <input
                            type="number"
                            wire:model="displayOrder"
                            min="0"
                            class="mt-1 w-32 border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                        >
                        @error('displayOrder') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                    </div>

                    {{-- Scheduling window --}}
                    <div class="grid gap-4 md:grid-cols-2">
                        <div>
                            <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('announcements.field_starts_at') }}</label>
                            <input
                                type="datetime-local"
                                wire:model="startsAt"
                                class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                            >
                            @error('startsAt') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('announcements.field_ends_at') }}</label>
                            <input
                                type="datetime-local"
                                wire:model="endsAt"
                                class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                            >
                            @error('endsAt') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                        </div>
                    </div>

                    {{-- Active toggle --}}
                    <div class="flex items-center gap-3">
                        <input
                            type="checkbox"
                            id="isActive"
                            wire:model="isActive"
                            class="h-4 w-4 border-border text-brand-primary focus:ring-brand-primary/40"
                        >
                        <label for="isActive" class="text-sm font-semibold text-text">{{ __('announcements.field_active') }}</label>
                    </div>

                    {{-- Sub-Orgs SP1 Phase B (Task 19b): share-scope control, mirrors event-form.blade.php --}}
                    @if ($suborgsEnabled)
                        <x-admin.suborg-share-scope
                            :share-scope="$shareScope"
                            :share-targets="$shareTargets"
                            :is-master-admin="$isMasterAdmin"
                            :scope-options="$shareScopeOptions"
                            :target-options="$shareTargetOptions"
                        />
                    @endif

                    {{-- Actions --}}
                    <div class="flex items-center justify-end gap-3 border-t border-border pt-4">
                        <button type="button" wire:click="cancel" class="px-4 py-2 text-sm font-semibold text-text-muted hover:text-text">
                            {{ __('announcements.cancel') }}
                        </button>
                        <button
                            type="submit"
                            class="bg-brand-primary px-5 py-2 text-sm font-semibold text-white transition hover:bg-brand-primary/90 focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                        >
                            {{ $editingId ? __('announcements.save_changes') : __('announcements.create_announcement') }}
                        </button>
                    </div>

                </form>
            </div>
        </div>
    @endif
</div>
