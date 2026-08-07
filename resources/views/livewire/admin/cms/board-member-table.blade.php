<div class="space-y-6" data-board-member-table>
    {{-- MOBILE (md:hidden): house-style header --}}
    <x-admin.mobile.header
        :title="__('nav.admin.board_members')"
        :eyebrow="__('nav.bottom.home')"
        :eyebrow-href="route('admin.dashboard')" />

    <x-admin.mobile.fab :href="route('admin.board-members.create')" icon="plus" :label="__('cms.board.actions.create')" class="md:hidden" />

    {{-- DESKTOP header + create --}}
    <div class="hidden md:flex items-center justify-between">
        <div>
            <h1 class="text-lg font-semibold text-text">{{ __('nav.admin.board_members') }}</h1>
            <p class="mt-1 text-sm text-text-muted">{{ __('cms.board.description') }}</p>
        </div>
        <a href="{{ route('admin.board-members.create') }}"
            class="inline-flex items-center gap-2 bg-brand-primary px-3 py-1.5 text-sm font-semibold text-white transition hover:bg-brand-primary/90 focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
            {{ __('cms.board.actions.create') }}
        </a>
    </div>

    <div class="relative md:border md:border-border md:bg-white md:shadow-sm">
        {{-- Loading overlay --}}
        <div wire:loading.flex class="absolute inset-0 z-10 items-center justify-center bg-white/60">
            <svg class="h-5 w-5 animate-spin text-brand-primary" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
            </svg>
        </div>

        {{-- MOBILE list --}}
        <div class="md:hidden">
            <x-admin.mobile.list>
                @forelse ($members as $mItem)
                    @php
                        $mStatus = $mItem->publish_status;
                        $mVariant = match ($mStatus) {
                            'published' => 'success',
                            'archived' => 'muted',
                            default => 'info',
                        };
                    @endphp
                    <x-admin.mobile.list-row
                        :href="route('admin.board-members.edit', $mItem)"
                        :title="$mItem->full_name_en"
                        :subtitle="$mItem->role_title_en"
                        :status="$mVariant"
                        :status-label="__('cms.board.status.'.$mStatus)" />
                @empty
                    <div class="am-empty">
                        <i aria-hidden="true" class="ph ph-user-focus text-3xl"></i>
                        <p class="text-sm">{{ __('cms.board.empty') }}</p>
                    </div>
                @endforelse
            </x-admin.mobile.list>
        </div>

        {{-- DESKTOP table --}}
        <div class="hidden md:block overflow-x-auto">
            <table class="admin-table--cards min-w-full divide-y divide-border text-sm">
                <thead class="bg-surface-alt text-xs uppercase tracking-wide text-text-muted">
                    <tr>
                        <th class="px-4 py-3 text-left">{{ __('cms.board.table.member') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('cms.board.table.status') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('cms.board.table.order') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('cms.board.table.published_at') }}</th>
                        <th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    @forelse ($members as $item)
                        <tr class="hover:bg-surface-alt/50">
                            <td data-label="{{ __('cms.board.table.member') }}" class="px-4 py-3 align-top">
                                <div class="flex items-center gap-3">
                                    @if ($item->photo_path)
                                        <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($item->photo_path) }}"
                                            alt="" class="h-10 w-10 flex-shrink-0 object-cover">
                                    @else
                                        <span class="flex h-10 w-10 flex-shrink-0 items-center justify-center bg-surface-alt text-text-muted">
                                            <i aria-hidden="true" class="ph ph-user"></i>
                                        </span>
                                    @endif
                                    <div>
                                        <div class="font-semibold text-text">{{ $item->full_name_en }}</div>
                                        <div class="text-xs text-text-muted">{{ $item->role_title_en }}</div>
                                    </div>
                                </div>
                            </td>
                            <td data-label="{{ __('cms.board.table.status') }}" class="px-4 py-3 align-top">
                                <x-admin.status-badge :status="$item->publish_status" :label="__('cms.board.status.'.$item->publish_status)" />
                            </td>
                            <td data-label="{{ __('cms.board.table.order') }}" class="px-4 py-3 align-top text-xs text-text-muted">
                                {{ $item->order_index }}
                            </td>
                            <td data-label="{{ __('cms.board.table.published_at') }}" class="px-4 py-3 align-top text-xs text-text-muted">
                                {{ optional($item->published_at)?->format('Y-m-d H:i') ?? '—' }}
                            </td>
                            <td data-actions class="px-4 py-3 align-top text-right">
                                <div class="flex items-center justify-end gap-2 text-xs font-semibold">
                                    <a href="{{ route('admin.board-members.edit', $item) }}" class="text-brand-primary hover:underline">{{ __('cms.board.actions.edit') }}</a>
                                    @if ($item->publish_status === 'draft')
                                        <button type="button" wire:click="publish({{ $item->id }})" class="text-status-success hover:underline">{{ __('cms.board.actions.publish') }}</button>
                                    @elseif ($item->publish_status === 'published')
                                        <button type="button" wire:click="archive({{ $item->id }})" wire:confirm="{{ __('common.confirm_archive') }}" class="text-status-warning hover:underline">{{ __('cms.board.actions.archive') }}</button>
                                    @elseif ($item->publish_status === 'archived')
                                        <button type="button" wire:click="markDraft({{ $item->id }})" class="text-text-muted hover:underline">{{ __('cms.board.actions.restore_draft') }}</button>
                                    @endif
                                    <button type="button" wire:click="delete({{ $item->id }})" wire:confirm="{{ __('cms.board.actions.confirm_delete') }}" class="text-status-danger hover:underline">{{ __('cms.board.actions.delete') }}</button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5">
                                <x-admin.empty-state icon="ph-user-focus" :title="__('cms.board.empty')" :description="__('cms.board.empty_hint')" />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="border-t border-border">
            <x-pagination.summary :paginator="$members" class="px-4 py-3" />
        </div>
    </div>
</div>
