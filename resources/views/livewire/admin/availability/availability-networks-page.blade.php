<div class="space-y-4">
    {{-- Toolbar: heading + count + add link (mirrors Activities). --}}
    <div class="admin-toolbar flex items-center justify-between gap-3">
        <div>
            <h2 class="font-display text-lg font-semibold text-text">{{ __('availability.networks_title') }}</h2>
            <p class="text-sm text-text-muted">{{ trans_choice(':count network|:count networks', $networks->total(), ['count' => $networks->total()]) }}</p>
        </div>
        @if (\App\Support\Permissions\PermissionHelper::adminCan(auth('admin')->user(), 'availability.manage'))
            <a href="{{ route('admin.availability.networks.create') }}" wire:navigate
               class="inline-flex items-center gap-2 bg-brand-primary px-4 py-1.5 text-sm font-semibold text-white transition hover:bg-brand-primary/90">
                + {{ __('availability.new_network') }}
            </a>
        @endif
    </div>

    {{-- Filter bar: name/slug search + status filter (mirrors BusinessDirectory\Index). --}}
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center">
        <div class="relative flex-1">
            <i class="ph ph-magnifying-glass pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-text-muted"></i>
            <input type="search" wire:model.live.debounce.300ms="search"
                   placeholder="{{ __('availability.search_placeholder') }}"
                   class="w-full border border-border bg-surface py-2 pl-9 pr-3 text-sm text-text placeholder:text-text-muted focus:border-brand-primary focus:outline-none" />
        </div>
        <select wire:model.live="statusFilter"
                class="border border-border bg-surface px-3 py-2 text-sm text-text focus:border-brand-primary focus:outline-none">
            <option value="all">{{ __('availability.status_all') }}</option>
            <option value="draft">{{ __('availability.status_draft') }}</option>
            <option value="published">{{ __('availability.status_published') }}</option>
            <option value="closed">{{ __('availability.status_closed') }}</option>
        </select>
    </div>

    <div class="overflow-x-auto border border-border bg-surface">
        <table class="w-full text-sm text-text">
            <thead class="border-b border-border">
                <tr class="text-left">
                    <th class="px-6 py-2 font-medium text-text-muted">{{ __('availability.col_title') }}</th>
                    <th class="px-3 py-2 font-medium text-text-muted">{{ __('availability.col_status') }}</th>
                    <th class="px-3 py-2 text-center font-medium text-text-muted">{{ __('availability.col_pending') }}</th>
                    <th class="px-3 py-2 text-center font-medium text-text-muted">{{ __('availability.col_approved') }}</th>
                    <th class="px-3 py-2"></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($networks as $network)
                    @php($publicUrl = route('public.availability.show', $network->slug))
                    <tr class="border-b border-border">
                        <td class="px-6 py-3">
                            <div class="flex items-center gap-1.5">
                                <a href="{{ route('admin.availability.networks.edit', $network->id) }}"
                                   class="font-medium text-text hover:text-brand-primary" wire:navigate>{{ $network->title_en }}</a>
                                <x-copy-button :text="$publicUrl" :show-label="false"
                                               :label="__('availability.copy_link')" variant="admin" />
                                <a href="{{ $publicUrl }}" target="_blank" rel="noopener noreferrer"
                                   title="{{ __('availability.open_public') }}" aria-label="{{ __('availability.open_public') }}"
                                   class="inline-flex items-center rounded px-1.5 py-0.5 text-text-muted transition hover:bg-border/40 hover:text-text">
                                    <i class="ph ph-arrow-square-out text-sm"></i>
                                </a>
                            </div>
                            <div class="text-xs text-text-muted">/availability/{{ $network->slug }}</div>
                        </td>
                        <td class="px-3 py-3">
                            @php($status = $network->status)
                            <span @class([
                                'inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium',
                                'bg-status-success/10 text-status-success' => $status === 'published',
                                'bg-border/50 text-text-muted' => $status === 'draft',
                                'bg-status-danger/10 text-status-danger' => $status === 'closed',
                            ])>{{ __('availability.status_'.$status) }}</span>
                        </td>
                        <td class="px-3 py-3 text-center">
                            <a href="{{ route('admin.availability.networks.submissions', $network->id) }}" wire:navigate
                               class="{{ $network->pending_count > 0 ? 'inline-flex items-center rounded-full bg-status-warning/10 px-2 py-0.5 font-semibold text-status-warning hover:bg-status-warning/20' : 'text-text-muted hover:text-text' }}">
                                {{ $network->pending_count }}
                            </a>
                        </td>
                        <td class="px-3 py-3 text-center text-text-muted">{{ $network->approved_count }}</td>
                        <td class="px-3 py-3">
                            <div class="flex items-center justify-end gap-3">
                                <a href="{{ route('admin.availability.networks.submissions', $network->id) }}"
                                   class="text-xs text-text-muted hover:text-text" wire:navigate>{{ __('availability.submissions_title') }}</a>
                                <a href="{{ route('admin.availability.networks.fields', $network->id) }}"
                                   class="text-xs text-text-muted hover:text-text" wire:navigate>{{ __('availability.fields') }}</a>
                                <a href="{{ route('admin.availability.networks.reports', $network->id) }}"
                                   class="text-xs text-text-muted hover:text-text" wire:navigate>{{ __('availability.reports') }}</a>
                                <button type="button" wire:click="togglePublish({{ $network->id }})"
                                        class="text-xs text-text-muted hover:text-text">
                                    {{ $network->status === 'published' ? __('availability.unpublish') : __('availability.publish') }}
                                </button>
                                <button type="button" wire:click="duplicate({{ $network->id }})"
                                        class="text-xs text-text-muted hover:text-text">{{ __('availability.duplicate') }}</button>
                                <button type="button"
                                        wire:click="delete({{ $network->id }})"
                                        wire:confirm="{{ __('availability.confirm_delete') }}"
                                        class="text-xs text-status-danger">{{ __('availability.delete') }}</button>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="px-6 py-8 text-center text-text-muted">
                            {{ ($search !== '' || $statusFilter !== 'all') ? __('availability.no_results') : __('availability.empty') }}
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($networks->hasPages())
        <div class="border-t border-border px-6 py-3">
            {{ $networks->links() }}
        </div>
    @endif
</div>
