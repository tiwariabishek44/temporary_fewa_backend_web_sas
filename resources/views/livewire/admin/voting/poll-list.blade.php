<div class="space-y-4">
    {{-- MOBILE (md:hidden): house style --}}
    <x-admin.mobile.header
        :title="__('voting.list_heading')"
        :eyebrow="__('nav.bottom.home')"
        :eyebrow-href="route('admin.dashboard')"
    >
        {{-- no segmented tabs; single list view --}}
    </x-admin.mobile.header>

    <div class="md:hidden">
        <x-admin.mobile.search wire:model.live.debounce.300ms="search" :placeholder="__('voting.search_placeholder')" class="mb-3" />

        <div class="am-caption">{{ trans_choice(':count poll|:count polls', $polls->total(), ['count' => $polls->total()]) }}</div>

        @if ($polls->isNotEmpty())
            <x-admin.mobile.list>
                @foreach ($polls as $poll)
                    @php
                        $mVariant = match ($poll->status) {
                            \App\Models\Poll::STATUS_PUBLISHED => 'success',
                            \App\Models\Poll::STATUS_DRAFT => 'warning',
                            \App\Models\Poll::STATUS_CLOSED => 'muted',
                            default => 'muted',
                        };
                        $mStatusLabels = [
                            \App\Models\Poll::STATUS_DRAFT => __('voting.status_draft'),
                            \App\Models\Poll::STATUS_PUBLISHED => __('voting.status_published'),
                            \App\Models\Poll::STATUS_CLOSED => __('voting.status_closed'),
                        ];
                        $mStatusLabel = $mStatusLabels[$poll->status] ?? ucfirst($poll->status);
                        $mVoters = number_format($poll->distinct_voters ?? 0);
                        $mSubtitle = __('voting.members_count', ['count' => number_format($this->audienceCount($poll))]).' · '.__('voting.col_votes').': '.$mVoters;
                        $mHref = $can['view_results'] ? route('admin.voting.results', $poll) : ($can['update'] && $poll->status === \App\Models\Poll::STATUS_DRAFT ? route('admin.voting.edit', $poll) : null);
                    @endphp
                    <x-admin.mobile.list-row
                        :href="$mHref"
                        :title="$poll->title"
                        :subtitle="$mSubtitle"
                        :status="$mVariant"
                        :status-label="$mStatusLabel" />
                @endforeach
            </x-admin.mobile.list>
        @else
            <x-admin.mobile.list>
                <div class="am-empty">
                    <i aria-hidden="true" class="ph ph-chart-bar text-3xl"></i>
                    <p class="text-sm">{{ __('voting.no_polls_found') }}</p>
                </div>
            </x-admin.mobile.list>
        @endif
    </div>

    @if ($can['create'])
        <x-admin.mobile.fab :href="route('admin.voting.create')" icon="plus" :label="__('voting.new_poll')" class="md:hidden" />
    @endif

    {{-- DESKTOP (md+): header, filters, table --}}
    <div class="hidden md:block border border-border bg-white shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-3 px-4 py-3">
            <h1 class="text-base font-semibold text-text">{{ __('voting.list_heading') }}</h1>
            @if ($can['create'])
                <a href="{{ route('admin.voting.create') }}"
                   class="inline-flex items-center gap-1.5 bg-brand-primary px-3 py-1.5 text-xs font-semibold text-white hover:bg-brand-primary/90">
                    <i class="ph ph-plus"></i>
                    {{ __('voting.new_poll') }}
                </a>
            @endif
        </div>

        <div class="border-t border-border"></div>

        {{-- Filters --}}
        <div class="flex flex-wrap items-end gap-3 px-4 py-2">
            <input type="search" wire:model.live.debounce.300ms="search"
                   placeholder="{{ __('voting.search_placeholder') }}"
                   class="w-full border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40 md:w-64">
            <x-admin.select wire:model.live="status"
                    class="border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                <option value="">{{ __('voting.all_statuses') }}</option>
                <option value="{{ \App\Models\Poll::STATUS_DRAFT }}">{{ __('voting.status_draft') }}</option>
                <option value="{{ \App\Models\Poll::STATUS_PUBLISHED }}">{{ __('voting.status_published') }}</option>
                <option value="{{ \App\Models\Poll::STATUS_CLOSED }}">{{ __('voting.status_closed') }}</option>
            </x-admin.select>
            @if ($search || $status)
                <button wire:click="clearFilters" class="text-xs font-semibold text-brand-primary hover:underline">{{ __('voting.clear') }}</button>
            @endif
        </div>

        <div class="border-t border-border"></div>

        <div wire:loading.delay class="flex items-center gap-2 px-4 py-2 text-xs text-text-muted">
            <i class="ph ph-circle-notch animate-spin"></i>
            {{ __('voting.loading') }}
        </div>

        {{-- Table --}}
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-border text-sm">
                <thead class="bg-surface-alt text-xs uppercase tracking-wide text-text-muted">
                    <tr>
                        <th class="px-4 py-3 text-left">{{ __('voting.col_title') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('voting.col_status') }}</th>
                        <th class="px-4 py-3 text-right">{{ __('voting.col_audience') }}</th>
                        <th class="px-4 py-3 text-right">{{ __('voting.col_votes') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('voting.col_window') }}</th>
                        <th class="px-4 py-3 text-right">{{ __('voting.col_actions') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    @forelse ($polls as $poll)
                        @php
                            $statusMeta = [
                                \App\Models\Poll::STATUS_DRAFT => ['label' => __('voting.status_draft'), 'class' => 'text-status-warning bg-status-warning/10'],
                                \App\Models\Poll::STATUS_PUBLISHED => ['label' => __('voting.status_published'), 'class' => 'text-brand-primary bg-brand-primary/10'],
                                \App\Models\Poll::STATUS_CLOSED => ['label' => __('voting.status_closed'), 'class' => 'text-text-muted bg-surface-alt'],
                            ];
                            $meta = $statusMeta[$poll->status] ?? ['label' => ucfirst($poll->status), 'class' => ''];
                        @endphp
                        <tr class="hover:bg-surface-alt/50">
                            <td class="px-4 py-3">
                                <p class="font-semibold text-text">{{ $poll->title }}</p>
                                @if ($poll->description)
                                    <p class="text-xs text-text-muted">{{ \Illuminate\Support\Str::limit($poll->description, 60) }}</p>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                <span class="inline-block px-2 py-0.5 text-xs font-semibold uppercase {{ $meta['class'] }}">
                                    {{ $meta['label'] }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-right">{{ __('voting.members_count', ['count' => number_format($this->audienceCount($poll))]) }}</td>
                            <td class="px-4 py-3 text-right font-semibold">{{ number_format($poll->distinct_voters ?? 0) }}</td>
                            <td class="px-4 py-3 text-xs text-text-muted">
                                @if ($poll->opens_at || $poll->closes_at)
                                    @if ($poll->opens_at)
                                        <p>{{ __('voting.opens_label') }}: {{ $poll->opens_at->timezone('Asia/Kathmandu')->format('M d, Y H:i') }}</p>
                                    @endif
                                    @if ($poll->closes_at)
                                        <p>{{ __('voting.closes_label') }}: {{ $poll->closes_at->timezone('Asia/Kathmandu')->format('M d, Y H:i') }}</p>
                                    @endif
                                @else
                                    <span>{{ __('voting.no_schedule') }}</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right">
                                <div class="inline-flex flex-wrap justify-end gap-2">
                                    @if ($can['update'] && $poll->status === \App\Models\Poll::STATUS_DRAFT)
                                        <a href="{{ route('admin.voting.edit', $poll) }}" class="text-xs font-semibold text-brand-primary hover:underline">{{ __('voting.edit') }}</a>
                                    @endif
                                    @if ($can['view_results'])
                                        <a href="{{ route('admin.voting.results', $poll) }}" class="text-xs font-semibold text-brand-primary hover:underline">{{ __('voting.results') }}</a>
                                    @endif
                                    @if ($can['publish'] && $poll->status === \App\Models\Poll::STATUS_DRAFT)
                                        <button type="button" wire:click="publish({{ $poll->id }})" wire:confirm="{{ __('voting.confirm_publish') }}" class="text-xs font-semibold text-status-success hover:underline">{{ __('voting.publish') }}</button>
                                    @endif
                                    @if ($can['close'] && $poll->status === \App\Models\Poll::STATUS_PUBLISHED)
                                        <button type="button" wire:click="close({{ $poll->id }})" wire:confirm="{{ __('voting.confirm_close') }}" class="text-xs font-semibold text-status-warning hover:underline">{{ __('voting.close') }}</button>
                                    @endif
                                    @if ($can['delete'])
                                        <button type="button" wire:click="delete({{ $poll->id }})" wire:confirm="{{ __('voting.confirm_delete') }}" class="text-xs font-semibold text-status-danger hover:underline">{{ __('voting.delete') }}</button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6">
                                <x-admin.empty-state icon="ph-chart-bar" :title="__('voting.no_polls_found')" :description="__('voting.no_polls_hint')" />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

    </div>{{-- /desktop (hidden md:block) --}}

    @if ($polls->hasPages())
        <div class="border-t border-border px-4 py-2">
            {{ $polls->links() }}
        </div>
    @endif
</div>
