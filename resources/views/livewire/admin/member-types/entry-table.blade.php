@php
    $locale = app()->getLocale();
    $hasCreate = \Illuminate\Support\Facades\Route::has('admin.member-types.entries.create');
    $hasEdit = \Illuminate\Support\Facades\Route::has('admin.member-types.entries.edit');
@endphp

<div class="space-y-6">
    @if ($hasLoadError)
        <x-admin.table-error />
    @endif

    {{-- MOBILE (md:hidden): house style search + grouped list --}}
    <div class="md:hidden">
        <x-admin.mobile.search wire:model.live.debounce.300ms="search" :placeholder="__('Search…')" class="mb-3" />

        <div class="am-caption">{{ trans_choice(':count entry|:count entries', $entries->total(), ['count' => $entries->total()]) }}</div>

        @if ($entries->isNotEmpty())
            <x-admin.mobile.list>
                @foreach ($entries as $mEntry)
                    @php
                        $mPrimaryVal = $primarySlug ? ($mEntry->values[$primarySlug] ?? null) : null;
                        $mTitle = is_array($mPrimaryVal) ? ($mPrimaryVal[$locale] ?? $mPrimaryVal['en'] ?? '') : (string) ($mPrimaryVal ?? '');
                        $mTitle = $mTitle !== '' ? $mTitle : '—';
                        // Subtitle: first non-primary column value.
                        $mSub = '';
                        foreach ($columns as $mCol) {
                            if (($mCol['slug'] ?? null) === $primarySlug) { continue; }
                            $mv = $mEntry->values[$mCol['slug']] ?? null;
                            $md = is_array($mv) ? ($mv[$locale] ?? $mv['en'] ?? '') : (string) ($mv ?? '');
                            $md = (($mCol['type'] ?? '') === 'richtext') ? strip_tags($md) : $md;
                            if (trim($md) !== '') { $mSub = \Illuminate\Support\Str::limit($md, 60); break; }
                        }
                        $mPhoto = $mEntry->photo_path ? Storage::disk('public')->url($mEntry->photo_path) : null;
                        $mVariant = $mEntry->is_active ? 'success' : 'danger';
                        $mStatusLabel = $mEntry->is_active ? __('Active') : __('Inactive');
                    @endphp
                    <x-admin.mobile.list-row
                        :href="$hasEdit ? route('admin.member-types.entries.edit', [$memberType, $mEntry]) : null"
                        :title="$mTitle"
                        :subtitle="$mSub ?: null"
                        :avatar-url="$mPhoto"
                        :status="$mVariant"
                        :status-label="$mStatusLabel" />
                @endforeach
            </x-admin.mobile.list>
        @else
            <x-admin.mobile.list>
                <div class="am-empty">
                    <i aria-hidden="true" class="ph ph-users text-3xl"></i>
                    <p class="text-sm">{{ __('member-types.entries.empty') }}</p>
                </div>
            </x-admin.mobile.list>
        @endif
    </div>
    {{-- Note: the mobile create FAB is rendered by the parent membership-page hub
         (admin.member-types.entries.create) for curated types, so it is omitted here
         to avoid a duplicate floating button. --}}

    {{-- DESKTOP (md+): header, search, filters, table --}}
    <div class="hidden md:block border border-border bg-white shadow-sm">
        {{-- Header --}}
        <div class="flex flex-wrap items-center justify-between gap-3 px-3 py-2">
            <div class="flex items-center gap-4">
                <span class="inline-flex items-center px-1 py-1.5 text-sm font-semibold border-b-2 border-brand-primary text-brand-primary">
                    {{ $locale === 'ne' && filled($memberType->name_ne) ? $memberType->name_ne : $memberType->name_en }}
                </span>
            </div>
            @if ($hasCreate)
                <div class="flex items-center gap-2">
                    <a href="{{ route('admin.member-types.entries.create', $memberType) }}"
                        class="inline-flex items-center gap-2 bg-brand-primary px-3 py-1.5 text-sm font-semibold text-white transition hover:bg-brand-primary/90 focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        {{ __('member-types.entries.add') }}
                    </a>
                </div>
            @endif
        </div>

        <div class="border-t border-border"></div>

        {{-- Search --}}
        <div class="admin-toolbar flex flex-wrap items-center justify-end gap-3 px-3 py-2">
            <input type="search" wire:model.live.debounce.300ms="search" placeholder="{{ __('Search…') }}"
                class="w-full border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40 md:w-64">
        </div>

        <div class="border-t border-border"></div>

        {{-- Filters --}}
        <div class="grid gap-3 px-3 py-2 md:grid-cols-2">
            <div class="space-y-1">
                <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Publish status') }}</label>
                <x-admin.select wire:model.live.debounce.150ms="status"
                    class="w-full border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    <option value="">{{ __('All statuses') }}</option>
                    <option value="draft">{{ __('Draft') }}</option>
                    <option value="published">{{ __('Published') }}</option>
                    <option value="archived">{{ __('Archived') }}</option>
                </x-admin.select>
            </div>
            <div class="space-y-1">
                <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Visibility') }}</label>
                <x-admin.select wire:model.live.debounce.150ms="visibility"
                    class="w-full border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    <option value="">{{ __('All') }}</option>
                    <option value="active">{{ __('Active') }}</option>
                    <option value="inactive">{{ __('Inactive') }}</option>
                </x-admin.select>
            </div>
        </div>

        <div class="border-t border-border"></div>

        {{-- Loading --}}
        <div wire:loading.delay class="flex items-center gap-2 px-3 py-2 text-xs text-text-muted">
            <i class="ph ph-circle-notch animate-spin"></i>
            {{ __('Loading…') }}
        </div>

        {{-- Table --}}
        <div class="overflow-x-auto">
            <table class="admin-table--cards min-w-full divide-y divide-border text-sm">
                <thead class="bg-surface-alt text-xs uppercase tracking-wide text-text-muted">
                    <tr>
                        <th class="w-10 px-2 py-3"></th>
                        <th class="px-4 py-3 text-left">{{ __('member-types.entries.photo_column') }}</th>
                        @foreach ($columns as $column)
                            <th class="px-4 py-3 text-left">
                                {{ $locale === 'ne' && filled($column['label_ne'] ?? null) ? $column['label_ne'] : $column['label_en'] }}
                            </th>
                        @endforeach
                        <th class="px-4 py-3 text-left">{{ __('member-types.entries.status_column') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('member-types.entries.order_column') }}</th>
                        <th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border" id="member-type-entry-rows">
                    @forelse ($entries as $entry)
                        @php
                            $primaryValue = $primarySlug ? ($entry->values[$primarySlug] ?? null) : null;
                            $primaryDisplay = is_array($primaryValue)
                                ? ($primaryValue[$locale] ?? $primaryValue['en'] ?? '')
                                : (string) ($primaryValue ?? '');
                        @endphp
                        <tr class="hover:bg-surface-alt/50"
                            wire:key="member-type-entry-{{ $entry->id }}"
                            data-entry-id="{{ $entry->id }}"
                            draggable="true">
                            <td data-fullwidth class="w-10 px-2 py-3 align-top text-center">
                                <span class="inline-flex h-6 w-6 cursor-grab items-center justify-center text-text-muted active:cursor-grabbing" title="{{ __('member-types.entries.drag_handle') }}">
                                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4">
                                        <path d="M7 4a1 1 0 1 0 0 2 1 1 0 0 0 0-2Zm0 5a1 1 0 1 0 0 2 1 1 0 0 0 0-2Zm0 5a1 1 0 1 0 0 2 1 1 0 0 0 0-2Zm6-10a1 1 0 1 0 0 2 1 1 0 0 0 0-2Zm0 5a1 1 0 1 0 0 2 1 1 0 0 0 0-2Zm0 5a1 1 0 1 0 0 2 1 1 0 0 0 0-2Z"/>
                                    </svg>
                                </span>
                            </td>
                            <td data-label="{{ __('member-types.entries.photo_column') }}" class="px-4 py-3 align-top">
                                @if ($entry->photo_path)
                                    <img src="{{ Storage::disk('public')->url($entry->photo_path) }}" alt="" class="h-12 w-12 object-cover">
                                @else
                                    <div class="flex h-12 w-12 items-center justify-center bg-surface-2 text-sm font-semibold text-text-muted">
                                        {{ \Illuminate\Support\Str::substr($primaryDisplay ?: '—', 0, 1) }}
                                    </div>
                                @endif
                            </td>
                            @foreach ($columns as $column)
                                @php
                                    $val = $entry->values[$column['slug']] ?? null;
                                    $display = is_array($val) ? ($val[$locale] ?? $val['en'] ?? '') : (string) ($val ?? '');
                                @endphp
                                <td data-label="{{ $locale === 'ne' && filled($column['label_ne'] ?? null) ? $column['label_ne'] : $column['label_en'] }}" class="px-4 py-3 align-top text-text">
                                    @if (($column['type'] ?? '') === 'richtext')
                                        {{ \Illuminate\Support\Str::limit(strip_tags($display), 60) ?: '—' }}
                                    @else
                                        {{ \Illuminate\Support\Str::limit($display, 60) ?: '—' }}
                                    @endif
                                </td>
                            @endforeach
                            <td data-label="{{ __('member-types.entries.status_column') }}" class="px-4 py-3 align-top">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="inline-flex items-center px-2 py-1 text-xs font-semibold {{ $entry->is_active ? 'bg-status-success/10 text-status-success' : 'bg-status-danger/10 text-status-danger' }}">
                                        {{ $entry->is_active ? __('Active') : __('Inactive') }}
                                    </span>
                                    <span class="inline-flex items-center px-2 py-1 text-xs font-semibold bg-surface-2 text-text-muted">
                                        {{ ucfirst($entry->publish_status) }}
                                    </span>
                                </div>
                            </td>
                            <td data-label="{{ __('member-types.entries.order_column') }}" class="px-4 py-3 align-top text-text">{{ $entry->order_index }}</td>
                            <td data-actions class="px-4 py-3 align-top text-right">
                                <div class="flex flex-wrap items-center justify-end gap-3">
                                    <div class="flex items-center gap-1">
                                        <button type="button" wire:click="moveUp({{ $entry->id }})"
                                            class="p-1 text-text-muted hover:text-text" title="{{ __('member-types.entries.move_up') }}">
                                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4">
                                                <path fill-rule="evenodd" d="M10 17a.75.75 0 0 1-.75-.75V5.612L5.29 9.77a.75.75 0 0 1-1.08-1.04l5.25-5.5a.75.75 0 0 1 1.08 0l5.25 5.5a.75.75 0 1 1-1.08 1.04l-3.96-4.158V16.25A.75.75 0 0 1 10 17Z" clip-rule="evenodd" />
                                            </svg>
                                        </button>
                                        <button type="button" wire:click="moveDown({{ $entry->id }})"
                                            class="p-1 text-text-muted hover:text-text" title="{{ __('member-types.entries.move_down') }}">
                                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4">
                                                <path fill-rule="evenodd" d="M10 3a.75.75 0 0 1 .75.75v10.638l3.96-4.158a.75.75 0 1 1 1.08 1.04l-5.25 5.5a.75.75 0 0 1-1.08 0l-5.25-5.5a.75.75 0 1 1 1.08-1.04l3.96 4.158V3.75A.75.75 0 0 1 10 3Z" clip-rule="evenodd" />
                                            </svg>
                                        </button>
                                    </div>
                                    <button type="button" wire:click="toggleActive({{ $entry->id }})" class="text-text-muted hover:text-text">{{ $entry->is_active ? __('Hide') : __('Show') }}</button>
                                    <x-admin.select wire:change="changeStatus({{ $entry->id }}, $event.target.value)" class="border border-border px-2 py-1 text-xs text-text focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                        <option value="draft" @selected($entry->publish_status === 'draft')>{{ __('Draft') }}</option>
                                        <option value="published" @selected($entry->publish_status === 'published')>{{ __('Published') }}</option>
                                        <option value="archived" @selected($entry->publish_status === 'archived')>{{ __('Archived') }}</option>
                                    </x-admin.select>
                                    @if ($hasEdit)
                                        <a href="{{ route('admin.member-types.entries.edit', [$memberType, $entry]) }}" class="text-brand-primary hover:underline">{{ __('Edit') }}</a>
                                    @endif
                                    <button type="button"
                                        wire:click="deleteEntry({{ $entry->id }})"
                                        onclick="if(!confirm('{{ __('member-types.entries.delete_confirm') }}')) { event.stopImmediatePropagation(); }"
                                        class="text-status-danger hover:text-status-danger">
                                        {{ __('member-types.entries.delete') }}
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ 5 + count($columns) }}">
                                <x-admin.empty-state icon="ph-users" title="{{ __('member-types.entries.empty') }}" description="{{ __('Try adjusting your search or filters.') }}" />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

    </div>

    <div class="border-t border-border">
        <x-pagination.summary :paginator="$entries" class="px-4 py-3" />
    </div>
</div>

@push('scripts')
<script>
(function () {
    function initEntryDragDrop() {
        const list = document.getElementById('member-type-entry-rows');
        if (!list || list.dataset.dndBound === '1') return;
        list.dataset.dndBound = '1';

        let draggedEl = null;
        let longPressTimer = null;

        list.addEventListener('dragstart', (e) => {
            const row = e.target.closest('[data-entry-id]');
            if (!row) return;
            draggedEl = row;
            row.style.opacity = '0.5';
            e.dataTransfer.effectAllowed = 'move';
        });

        list.addEventListener('dragend', () => {
            if (draggedEl) draggedEl.style.opacity = '';
            draggedEl = null;
            list.querySelectorAll('[data-entry-id]').forEach(el => el.classList.remove('outline', 'outline-2', 'outline-brand-primary'));
        });

        list.addEventListener('dragover', (e) => {
            e.preventDefault();
            const target = e.target.closest('[data-entry-id]');
            if (!target || target === draggedEl) return;
            list.querySelectorAll('[data-entry-id]').forEach(el => el.classList.remove('outline', 'outline-2', 'outline-brand-primary'));
            target.classList.add('outline', 'outline-2', 'outline-brand-primary');
        });

        list.addEventListener('drop', (e) => {
            e.preventDefault();
            const target = e.target.closest('[data-entry-id]');
            if (!target || !draggedEl || target === draggedEl) return;

            const draggedId = parseInt(draggedEl.dataset.entryId, 10);
            const rows = [...list.querySelectorAll('[data-entry-id]')];
            const draggedIdx = rows.indexOf(draggedEl);
            const targetIdx = rows.indexOf(target);
            if (draggedIdx === -1 || targetIdx === -1) return;
            const direction = targetIdx > draggedIdx ? 1 : -1;
            const steps = Math.abs(targetIdx - draggedIdx);

            for (let i = 0; i < steps; i++) {
                @this.call(direction > 0 ? 'moveDown' : 'moveUp', draggedId);
            }
        });

        list.addEventListener('touchstart', (e) => {
            const row = e.target.closest('[data-entry-id]');
            if (!row) return;
            longPressTimer = setTimeout(() => {
                row.style.opacity = '0.5';
                draggedEl = row;
            }, 500);
        }, { passive: true });

        list.addEventListener('touchend', () => {
            clearTimeout(longPressTimer);
            if (draggedEl) draggedEl.style.opacity = '';
            draggedEl = null;
        }, { passive: true });

        list.addEventListener('touchmove', () => {
            clearTimeout(longPressTimer);
        }, { passive: true });
    }

    document.addEventListener('DOMContentLoaded', initEntryDragDrop);
    document.addEventListener('livewire:navigated', initEntryDragDrop);
    document.addEventListener('livewire:initialized', initEntryDragDrop);
})();
</script>
@endpush
