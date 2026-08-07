<div>
    {{-- MOBILE (md:hidden): house style --}}
    <div class="md:hidden">
        <x-admin.mobile.search wire:model.live.debounce.300ms="search" :placeholder="__('cms.app_slider.filters.search_placeholder')" class="mb-3" />

        <div class="am-caption">{{ trans_choice(':count slide|:count slides', $sliderItems->total(), ['count' => $sliderItems->total()]) }}</div>

        @if ($sliderItems->isNotEmpty())
            <x-admin.mobile.list>
                @foreach ($sliderItems as $item)
                    @php
                        $mAssignment = $item->assignments->first();
                        $mImage = optional($item->image)?->url();
                        $mVariant = match ($item->publish_status) {
                            'published' => 'success',
                            'draft' => 'muted',
                            'archived' => 'warning',
                            default => 'muted',
                        };
                    @endphp
                    <x-admin.mobile.list-row
                        :href="route('admin.cms.app-slider.edit', $item)"
                        :title="$item->title_en ?? $item->title_ne ?? __('cms.app_slider.table.untitled')"
                        :subtitle="__('cms.app_slider.table.weight_label', ['weight' => $mAssignment?->weight ?? 100, 'order' => $mAssignment?->order_index ?? 100])"
                        :avatar-url="$mImage ?: null"
                        :status="$mVariant"
                        :status-label="__('cms.app_slider.status.'.$item->publish_status)" />
                @endforeach
            </x-admin.mobile.list>
        @else
            <x-admin.mobile.list>
                <div class="am-empty">
                    <i aria-hidden="true" class="ph ph-images-square text-3xl"></i>
                    <p class="text-sm">{{ __('cms.app_slider.table.empty') }}</p>
                </div>
            </x-admin.mobile.list>
        @endif
    </div>

    <section class="hidden md:block border-t-0 border border-border bg-white p-4 shadow-sm">
        <div class="grid gap-4 md:grid-cols-3">
            <div>
                <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">
                    {{ __('cms.app_slider.filters.search') }}
                </label>
                <input
                    type="search"
                    wire:model.live.debounce.300ms="search"
                    placeholder="{{ __('cms.app_slider.filters.search_placeholder') }}"
                    class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                >
            </div>
            <div>
                <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">
                    {{ __('cms.app_slider.filters.status') }}
                </label>
                <x-admin.select
                    wire:model.live.debounce.150ms="status"
                    class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                >
                    <option value="all">{{ __('cms.app_slider.filters.status_all') }}</option>
                    <option value="draft">{{ __('cms.app_slider.status.draft') }}</option>
                    <option value="published">{{ __('cms.app_slider.status.published') }}</option>
                    <option value="archived">{{ __('cms.app_slider.status.archived') }}</option>
                </x-admin.select>
            </div>
            <div>
                <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">
                    {{ __('cms.app_slider.filters.active') }}
                </label>
                <x-admin.select
                    wire:model.live.debounce.150ms="active"
                    class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                >
                    <option value="all">{{ __('cms.app_slider.filters.active_all') }}</option>
                    <option value="active">{{ __('cms.app_slider.filters.active_only') }}</option>
                    <option value="inactive">{{ __('cms.app_slider.filters.inactive_only') }}</option>
                </x-admin.select>
            </div>
        </div>
    </section>

    <section class="hidden md:block border border-border bg-white shadow-sm">
        <div class="relative overflow-x-auto">
            <div wire:loading.flex wire:target="search,status,active,gotoPage,nextPage,previousPage" class="absolute inset-0 z-10 items-center justify-center bg-white/60">
                <svg class="h-5 w-5 animate-spin text-brand-primary" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
                </svg>
            </div>
            <table class="admin-table--cards min-w-full divide-y divide-border text-sm">
                <thead class="bg-surface">
                    <tr>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">
                            {{ __('cms.app_slider.table.slide') }}
                        </th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">
                            {{ __('cms.app_slider.table.status') }}
                        </th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">
                            {{ __('cms.app_slider.table.visibility') }}
                        </th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">
                            {{ __('cms.app_slider.table.schedule') }}
                        </th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">
                            {{ __('cms.app_slider.table.updated') }}
                        </th>
                        <th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    @forelse ($sliderItems as $item)
                        @php
                            $assignment = $item->assignments->first();
                            $imageUrl = optional($item->image)?->url();
                        @endphp
                        <tr class="hover:bg-surface-2/60">
                            <td data-label="{{ __('cms.app_slider.table.slide') }}" class="px-4 py-3 align-top">
                                <div class="flex items-start gap-3">
                                    <div class="h-16 w-28 flex-shrink-0 overflow-hidden bg-surface">
                                        @if ($imageUrl)
                                            <img src="{{ $imageUrl }}" alt="{{ $item->alt_text_en ?? $item->alt_text_ne ?? '' }}" class="h-full w-full object-cover">
                                        @else
                                            <div class="flex h-full w-full items-center justify-center text-xs text-text-muted">
                                                {{ __('cms.app_slider.table.no_image') }}
                                            </div>
                                        @endif
                                    </div>
                                    <div class="space-y-1">
                                        <div class="font-semibold text-text">
                                            {{ $item->title_en ?? $item->title_ne ?? __('cms.app_slider.table.untitled') }}
                                        </div>
                                        @if ($item->click_url)
                                            <a href="{{ $item->click_url }}" target="_blank" rel="noopener" class="text-xs font-semibold text-brand-primary hover:underline">
                                                {{ __('cms.app_slider.table.view_link') }}
                                            </a>
                                        @endif
                                        <div class="text-xs text-text-muted">
                                            {{ __('cms.app_slider.table.weight_label', ['weight' => $assignment?->weight ?? 100, 'order' => $assignment?->order_index ?? 100]) }}
                                        </div>
                                    </div>
                                </div>
                            </td>
                            <td data-label="{{ __('cms.app_slider.table.status') }}" class="px-4 py-3 align-top">
                                <span class="inline-flex items-center px-3 py-1 text-xs font-semibold
                                    {{ $item->publish_status === 'published' ? 'bg-status-success/10 text-status-success' : ($item->publish_status === 'draft' ? 'bg-surface-alt text-text-muted' : 'bg-status-warning/10 text-status-warning') }}">
                                    {{ __('cms.app_slider.status.'.$item->publish_status) }}
                                </span>
                            </td>
                            <td data-label="{{ __('cms.app_slider.table.visibility') }}" class="px-4 py-3 align-top">
                                <button
                                    type="button"
                                    wire:click="toggleActive({{ $item->id }})"
                                    class="inline-flex items-center border border-border px-3 py-1 text-xs font-semibold {{ ($assignment?->is_active ?? true) ? 'bg-brand-primary/10 text-brand-primary' : 'text-text-muted hover:text-text' }}"
                                >
                                    {{ ($assignment?->is_active ?? true) ? __('cms.app_slider.table.active_yes') : __('cms.app_slider.table.active_no') }}
                                </button>
                            </td>
                            <td data-label="{{ __('cms.app_slider.table.schedule') }}" class="px-4 py-3 align-top text-xs text-text-muted">
                                <div>
                                    <span class="font-semibold">{{ __('cms.app_slider.table.show_from') }}:</span>
                                    {{ optional($item->valid_from)?->format('Y-m-d H:i') ?? '—' }}
                                </div>
                                <div>
                                    <span class="font-semibold">{{ __('cms.app_slider.table.show_till') }}:</span>
                                    {{ optional($item->valid_to)?->format('Y-m-d H:i') ?? '—' }}
                                </div>
                            </td>
                            <td data-label="{{ __('cms.app_slider.table.updated') }}" class="px-4 py-3 align-top text-xs text-text-muted">
                                {{ optional($item->updated_at)?->format('Y-m-d H:i') }}
                            </td>
                            <td data-actions class="px-4 py-3 align-top text-right">
                                <div class="flex items-center justify-end gap-2 text-xs font-semibold">
                                    <a href="{{ route('admin.cms.app-slider.edit', $item) }}" class="text-brand-primary hover:underline">
                                        {{ __('cms.app_slider.actions.edit') }}
                                    </a>
                                    @if ($item->publish_status === 'draft')
                                        <button type="button" wire:click="publish({{ $item->id }})" class="text-status-success hover:underline">
                                            {{ __('cms.app_slider.actions.publish') }}
                                        </button>
                                    @elseif ($item->publish_status === 'published')
                                        <button type="button" wire:click="archive({{ $item->id }})" wire:confirm="{{ __('common.confirm_archive') }}" class="text-status-warning hover:underline">
                                            {{ __('cms.app_slider.actions.archive') }}
                                        </button>
                                    @else
                                        <button type="button" wire:click="markDraft({{ $item->id }})" class="text-text-muted hover:underline">
                                            {{ __('cms.app_slider.actions.restore_draft') }}
                                        </button>
                                    @endif
                                    <button
                                        type="button"
                                        class="text-status-danger hover:underline"
                                        x-data="{}"
                                        x-on:click.prevent="if (confirm('{{ __('cms.app_slider.actions.delete_confirm') }}')) { $wire.delete({{ $item->id }}) }"
                                    >
                                        {{ __('cms.app_slider.actions.delete') }}
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6">
                                <x-admin.empty-state icon="ph-images-square" :title="__('cms.app_slider.table.empty')" description="Upload an image to start your app slider." />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <x-pagination.summary :paginator="$sliderItems" class="border-t border-border px-4 py-3" />
    </section>
</div>
