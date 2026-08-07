<div class="space-y-6">
    @if (session('ok'))
        <div class="border-l-4 border-status-success bg-status-success/10 px-4 py-3 text-sm text-status-success">
            {{ session('ok') }}
        </div>
    @endif

    {{-- MOBILE (md:hidden): house style --}}
    <div class="md:hidden">
        <x-admin.mobile.search
            wire:model.live.debounce.300ms="search"
            :placeholder="__('ncda_business_directory.admin.search_placeholder')"
            class="mb-3" />

        <div class="am-caption">{{ trans_choice(':count listing|:count listings', $listings->total(), ['count' => $listings->total()]) }}</div>

        @if ($listings->isNotEmpty())
            <x-admin.mobile.list>
                @foreach ($listings as $listing)
                    @php
                        $mVariant = match ($listing->status) {
                            'active'   => 'success',
                            'pending'  => 'warning',
                            'rejected' => 'danger',
                            'unlisted' => 'muted',
                            default    => 'muted',
                        };
                        $mSubParts = array_filter([
                            $listing->user?->name ?? null,
                            $listing->category?->name_en ?? null,
                            $listing->phone_primary ?? null,
                        ]);
                        $mSub = implode(' · ', $mSubParts) ?: null;
                    @endphp
                    <x-admin.mobile.list-row
                        :href="route('admin.ncda-business-directory.show', $listing)"
                        :title="$listing->business_name"
                        :subtitle="$mSub"
                        :avatar-url="null"
                        :status="$mVariant"
                        :status-label="__('ncda_business_directory.admin.status_'.$listing->status)" />
                @endforeach
            </x-admin.mobile.list>
        @else
            <x-admin.mobile.list>
                <div class="am-empty">
                    <i aria-hidden="true" class="ph ph-buildings text-3xl"></i>
                    <p class="text-sm">{{ __('ncda_business_directory.admin.no_listings') }}</p>
                </div>
            </x-admin.mobile.list>
        @endif
    </div>

    {{-- DESKTOP (md+): toolbar, filters, table --}}
    <div class="hidden md:block">
    <div class="border border-border bg-white shadow-sm">
        {{-- Header: title + pending badge --}}
        <div class="flex flex-wrap items-center justify-between gap-3 px-3 py-2">
            <div class="flex items-center gap-4">
                <span class="inline-flex items-center px-1 py-1.5 text-sm font-semibold border-b-2 border-brand-primary text-brand-primary">
                    {{ __('ncda_business_directory.module_name') }}
                </span>
                @if ($pendingCount > 0)
                    <span class="inline-flex items-center gap-1 bg-status-warning/10 px-2 py-0.5 text-xs font-semibold text-status-warning"
                          data-testid="pending-count-badge">
                        <i class="ph ph-clock"></i>
                        {{ __('ncda_business_directory.admin.pending_count_badge', ['count' => $pendingCount]) }}
                    </span>
                @endif
            </div>

            @if (\App\Support\Permissions\PermissionHelper::adminCan(auth('admin')->user(), 'ncda_business_directory.moderate'))
                <a href="{{ route('admin.ncda-business-directory.create') }}"
                   class="inline-flex items-center gap-1 bg-brand-primary px-3 py-1.5 text-sm font-semibold text-white hover:opacity-90"
                   data-testid="add-business-button">
                    <i class="ph ph-plus"></i>
                    {{ __('ncda_business_directory.admin.add_business_button') }}
                </a>
            @endif
        </div>

        <div class="border-t border-border"></div>

        {{-- Filters --}}
        <div class="flex flex-wrap items-end justify-end gap-3 px-3 py-2">
            <span wire:loading wire:target="search,statusFilter,gotoPage,nextPage,previousPage" class="self-center text-xs text-text-muted">{{ __('Loading…') }}</span>
            <x-admin.select wire:model.live="statusFilter" data-testid="status-filter"
                    class="border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                <option value="pending">{{ __('ncda_business_directory.admin.status_pending') }}</option>
                <option value="active">{{ __('ncda_business_directory.admin.status_active') }}</option>
                <option value="rejected">{{ __('ncda_business_directory.admin.status_rejected') }}</option>
                <option value="unlisted">{{ __('ncda_business_directory.admin.status_unlisted') }}</option>
                <option value="all">{{ __('ncda_business_directory.admin.status_all') }}</option>
            </x-admin.select>
            <input type="search" wire:model.live.debounce.300ms="search"
                   placeholder="{{ __('ncda_business_directory.admin.search_placeholder') }}"
                   class="w-full border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40 md:w-72">
        </div>

        <div class="border-t border-border"></div>

        {{-- Table --}}
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-border text-sm">
                <thead class="bg-surface-alt text-xs uppercase tracking-wide text-text-muted">
                    <tr>
                        <th class="px-4 py-3 text-left">{{ __('ncda_business_directory.fields.business_name') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('ncda_business_directory.member.field_category') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('ncda_business_directory.fields.phone_primary') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('ncda_business_directory.fields.local_level') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('ncda_business_directory.admin.submitted_column') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('ncda_business_directory.admin.status_column') }}</th>
                        <th class="px-4 py-3 text-right">{{ __('Actions') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    @forelse ($listings as $listing)
                        @php
                            $badgeClass = match ($listing->status) {
                                'active'   => 'bg-status-success/10 text-status-success',
                                'pending'  => 'bg-status-warning/10 text-status-warning',
                                'rejected' => 'bg-status-danger/10 text-status-danger',
                                'unlisted' => 'bg-surface-alt text-text-muted',
                                default    => 'bg-surface-alt text-text-muted',
                            };
                        @endphp
                        <tr class="hover:bg-surface-alt/50">
                            <td class="px-4 py-3 align-top">
                                <a href="{{ route('admin.ncda-business-directory.show', $listing) }}"
                                   class="font-medium text-text hover:text-brand-primary hover:underline">
                                    {{ $listing->business_name }}
                                </a>
                                @if ($listing->user)
                                    <div class="text-xs text-text-muted">{{ $listing->user->email }}</div>
                                @endif
                            </td>
                            <td class="px-4 py-3 align-top text-text-muted">
                                {{ $listing->category?->name_en ?? '—' }}
                            </td>
                            <td class="px-4 py-3 align-top text-text">{{ $listing->phone_primary }}</td>
                            <td class="px-4 py-3 align-top text-text-muted">
                                {{ $listing->district?->name_en }}
                                @if ($listing->localLevel)
                                    <span class="text-text-muted/70"> · {{ $listing->localLevel->name_en }}</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 align-top text-text-muted">
                                {{ $listing->submitted_at?->diffForHumans() ?? '—' }}
                            </td>
                            <td class="px-4 py-3 align-top">
                                <span class="inline-flex items-center px-2 py-0.5 text-xs font-semibold {{ $badgeClass }}"
                                      data-testid="listing-status-badge">
                                    {{ __('ncda_business_directory.admin.status_'.$listing->status) }}
                                </span>
                            </td>
                            <td class="px-4 py-3 align-top text-right">
                                <a href="{{ route('admin.ncda-business-directory.show', $listing) }}"
                                   class="text-brand-primary hover:underline">
                                    {{ __('ncda_business_directory.admin.view') }}
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7">
                                <x-admin.empty-state icon="ph-buildings"
                                                      title="{{ __('ncda_business_directory.admin.no_listings') }}"
                                                      description="{{ __('ncda_business_directory.admin.fields_subtitle') }}" />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

    </div>
    </div>{{-- /desktop --}}

    @if ($listings->hasPages())
        <div class="border-t border-border px-4 py-3">
            {{ $listings->links() }}
        </div>
    @endif
</div>
