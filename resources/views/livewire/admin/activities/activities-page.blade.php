<div class="space-y-4">
    @php $isNe = app()->getLocale() === 'ne'; @endphp

    {{-- Toolbar: heading + add button --}}
    <div class="admin-toolbar flex items-center justify-between gap-3">
        <div>
            <h2 class="font-display text-lg font-semibold text-text">{{ __('activities.activities') }}</h2>
            <p class="text-sm text-text-muted">{{ trans_choice(':count activity|:count activities', $activities->total(), ['count' => $activities->total()]) }}</p>
        </div>
        @if (\App\Support\Permissions\PermissionHelper::adminCan(auth('admin')->user(), 'activities.manage'))
            <a href="{{ route('admin.activities.create') }}"
               class="inline-flex items-center gap-2 bg-brand-primary px-4 py-1.5 text-sm font-semibold text-white transition hover:bg-brand-primary/90">
                {{ __('activities.add_activity') }}
            </a>
        @endif
    </div>

    {{-- Filters: search + status + category --}}
    <div class="flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-end">
        <div class="flex-1 min-w-[12rem]">
            <label class="mb-1 block text-xs text-text-muted">{{ __('activities.search_label') }}</label>
            <input type="search" wire:model.live.debounce.300ms="search"
                   placeholder="{{ __('activities.search_placeholder') }}"
                   class="w-full border border-border bg-surface px-3 py-1.5 text-sm text-text focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
        </div>

        <div>
            <label class="mb-1 block text-xs text-text-muted">{{ __('activities.col_status') }}</label>
            <x-admin.select wire:model.live="statusFilter" class="border border-border bg-surface px-3 py-1.5 text-sm text-text">
                <option value="all">{{ __('activities.filter_all_statuses') }}</option>
                <option value="published">{{ __('activities.published') }}</option>
                <option value="draft">{{ __('activities.draft') }}</option>
            </x-admin.select>
        </div>

        @if ($categories->isNotEmpty())
            <div>
                <label class="mb-1 block text-xs text-text-muted">{{ __('activities.col_category') }}</label>
                <x-admin.select wire:model.live="categoryFilter" class="border border-border bg-surface px-3 py-1.5 text-sm text-text">
                    <option value="">{{ __('activities.filter_all_categories') }}</option>
                    @foreach ($categories as $cat)
                        <option value="{{ $cat->id }}">{{ ($isNe && $cat->name_ne) ? $cat->name_ne : $cat->name_en }}</option>
                    @endforeach
                </x-admin.select>
            </div>
        @endif
    </div>

    {{-- MOBILE (md:hidden): house style --}}
    <div class="md:hidden">
        @if ($activities->isNotEmpty())
            <x-admin.mobile.list>
                @foreach ($activities as $activity)
                    @php
                        $mCat = $activity->category ? (($isNe && $activity->category->name_ne) ? $activity->category->name_ne : $activity->category->name_en) : null;
                        $mDate = $activity->event_date ? $activity->event_date->format('Y-m-d') : null;
                        $mSub = trim(($mCat ?? '').($mDate ? ' · '.$mDate : ''), ' ·');
                        $mCanManage = \App\Support\Permissions\PermissionHelper::adminCan(auth('admin')->user(), 'activities.manage');
                    @endphp
                    <x-admin.mobile.list-row
                        :href="$mCanManage ? route('admin.activities.edit', $activity->id) : null"
                        :title="$activity->displayTitle()"
                        :subtitle="$mSub ?: null"
                        :status="$activity->is_published ? 'success' : 'muted'"
                        :status-label="$activity->is_published ? __('activities.published') : __('activities.draft')"
                        :chevron="$mCanManage" />
                @endforeach
            </x-admin.mobile.list>
        @else
            <x-admin.mobile.list>
                <div class="am-empty">
                    <i aria-hidden="true" class="ph ph-calendar-blank text-3xl"></i>
                    <p class="text-sm">{{ __('activities.no_activities') }}</p>
                </div>
            </x-admin.mobile.list>
        @endif
    </div>

    {{-- Table --}}
    <div class="hidden md:block border border-border bg-surface">
        <table class="w-full text-sm text-text">
            <thead class="border-b border-border bg-surface/60">
                <tr class="text-left text-xs uppercase tracking-wide text-text-muted">
                    <th class="px-4 py-2.5 font-semibold">{{ __('activities.col_activity') }}</th>
                    <th class="px-3 py-2.5 font-semibold">{{ __('activities.col_category') }}</th>
                    <th class="px-3 py-2.5 font-semibold">{{ __('activities.col_date') }}</th>
                    <th class="px-3 py-2.5 font-semibold">{{ __('activities.col_status') }}</th>
                    <th class="px-3 py-2.5 text-right font-semibold">{{ __('activities.col_actions') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($activities as $activity)
                    <tr class="border-b border-border last:border-0 hover:bg-surface/50">
                        {{-- Activity: banner thumb + title --}}
                        <td class="px-4 py-2.5">
                            <div class="flex items-center gap-3">
                                <div class="flex h-10 w-14 shrink-0 items-center justify-center overflow-hidden border border-border bg-white">
                                    @if ($activity->banner)
                                        <img src="{{ $activity->banner->url() }}" alt="" class="h-full w-full object-cover">
                                    @else
                                        <i aria-hidden="true" class="ph ph-image text-lg text-text-muted"></i>
                                    @endif
                                </div>
                                <div class="min-w-0">
                                    <div class="truncate font-medium text-text">{{ $activity->displayTitle() }}</div>
                                    @if ($activity->is_example)
                                        <span class="mt-0.5 inline-block border border-border px-1 py-0.5 text-[11px] text-text-muted">[{{ __('activities.example') }}]</span>
                                    @endif
                                </div>
                            </div>
                        </td>
                        <td class="px-3 py-2.5 text-text-muted">
                            {{ $activity->category ? (($isNe && $activity->category->name_ne) ? $activity->category->name_ne : $activity->category->name_en) : '—' }}
                        </td>
                        <td class="px-3 py-2.5 text-text-muted">
                            {{ $activity->event_date ? $activity->event_date->format('Y-m-d') : '—' }}
                        </td>
                        <td class="px-3 py-2.5">
                            @if ($activity->is_published)
                                <span class="inline-flex items-center gap-1 border border-status-success/30 bg-status-success/10 px-2 py-0.5 text-xs font-medium text-status-success">
                                    <span class="h-1.5 w-1.5 rounded-full bg-status-success"></span>{{ __('activities.published') }}
                                </span>
                            @else
                                <span class="inline-flex items-center gap-1 border border-border bg-surface px-2 py-0.5 text-xs font-medium text-text-muted">
                                    <span class="h-1.5 w-1.5 rounded-full bg-text-muted"></span>{{ __('activities.draft') }}
                                </span>
                            @endif
                        </td>
                        <td class="px-3 py-2.5">
                            <div class="flex items-center justify-end gap-3">
                                @if (\App\Support\Permissions\PermissionHelper::adminCan(auth('admin')->user(), 'activities.manage'))
                                    <a href="{{ route('admin.activities.edit', $activity->id) }}"
                                       class="text-xs text-text-muted hover:text-text">{{ __('activities.edit') }}</a>
                                    <button wire:click="togglePublished({{ $activity->id }})"
                                            class="text-xs text-text-muted hover:text-text">
                                        {{ $activity->is_published ? __('activities.unpublish') : __('activities.publish') }}
                                    </button>
                                    <button wire:click="delete({{ $activity->id }})"
                                            wire:confirm="{{ __('activities.confirm_delete_activity') }}"
                                            class="text-xs text-status-danger hover:underline">{{ __('activities.delete') }}</button>
                                @else
                                    <span class="text-xs text-text-muted">—</span>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="px-6 py-8 text-center text-text-muted">
                            {{ __('activities.no_activities') }}
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($activities->hasPages())
        <div class="border-t border-border px-6 py-3">
            {{ $activities->links() }}
        </div>
    @endif
</div>
