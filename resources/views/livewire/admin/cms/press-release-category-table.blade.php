<div>
    {{-- MOBILE (md:hidden): house style --}}
    <div class="md:hidden">
        <div class="am-caption">{{ trans_choice(':count category|:count categories', $categories->total(), ['count' => $categories->total()]) }}</div>
        @if ($categories->isNotEmpty())
            <x-admin.mobile.list>
                @foreach ($categories as $category)
                    <x-admin.mobile.list-row
                        :href="route('admin.cms.press-releases.categories.edit', $category)"
                        :title="$category->name_en"
                        :subtitle="$category->name_ne ?: null"
                        :status="$category->is_active ? 'success' : 'muted'"
                        :status-label="$category->is_active ? __('press_releases.admin.categories.filters.status_active') : __('press_releases.admin.categories.filters.status_inactive')" />
                @endforeach
            </x-admin.mobile.list>
        @else
            <x-admin.mobile.list>
                <div class="am-empty">
                    <i aria-hidden="true" class="ph ph-folders text-3xl"></i>
                    <p class="text-sm">{{ __('press_releases.admin.categories.table.empty') }}</p>
                </div>
            </x-admin.mobile.list>
        @endif
    </div>

    <section class="hidden md:block border border-border bg-white shadow-sm">
        <div class="relative overflow-x-auto">
            <div wire:loading.flex class="absolute inset-0 z-10 items-center justify-center bg-white/60">
                <svg class="h-5 w-5 animate-spin text-brand-primary" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
                </svg>
            </div>
            <table class="admin-table--cards min-w-full divide-y divide-border">
                <thead class="bg-surface">
                    <tr>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">
                            {{ __('press_releases.admin.categories.table.name') }}
                        </th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">
                            {{ __('press_releases.admin.categories.table.status') }}
                        </th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">
                            {{ __('press_releases.admin.categories.table.updated') }}
                        </th>
                        <th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    @forelse ($categories as $category)
                        <tr class="hover:bg-surface-2/60">
                            <td data-label="{{ __('press_releases.admin.categories.table.name') }}" class="px-4 py-3 text-sm font-medium text-text">
                                <div class="space-y-1">
                                    <span>{{ $category->name_en }}</span>
                                    @if ($category->name_ne)
                                        <span class="block text-xs text-text-muted">{{ $category->name_ne }}</span>
                                    @endif
                                </div>
                            </td>
                            <td data-label="{{ __('press_releases.admin.categories.table.status') }}" class="px-4 py-3 text-sm">
                                <span class="inline-flex items-center px-2.5 py-0.5 text-xs font-semibold
                                    {{ $category->is_active ? 'bg-status-success/10 text-status-success' : 'bg-surface-2 text-text-muted' }}">
                                    {{ $category->is_active ? __('press_releases.admin.categories.filters.status_active') : __('press_releases.admin.categories.filters.status_inactive') }}
                                </span>
                            </td>
                            <td data-label="{{ __('press_releases.admin.categories.table.updated') }}" class="px-4 py-3 text-sm text-text-muted">
                                {{ optional($category->updated_at)->diffForHumans() }}
                            </td>
                            <td data-actions class="px-4 py-3 text-right text-sm">
                                <div class="flex flex-wrap items-center justify-end gap-3">
                                    <a href="{{ route('admin.cms.press-releases.categories.edit', $category) }}" class="text-brand-primary hover:underline">
                                        {{ __('press_releases.admin.categories.actions.edit') }}
                                    </a>
                                    <button
                                        type="button"
                                        wire:click="toggleActive({{ $category->id }})"
                                        class="text-text-muted hover:text-text"
                                    >
                                        {{ $category->is_active ? __('press_releases.admin.categories.actions.deactivate') : __('press_releases.admin.categories.actions.activate') }}
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4">
                                <x-admin.empty-state icon="ph-folders" :title="__('press_releases.admin.categories.table.empty')" description="Create your first press release category." />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <x-pagination.summary :paginator="$categories" class="border-t border-border px-4 py-3" />
    </section>
</div>
