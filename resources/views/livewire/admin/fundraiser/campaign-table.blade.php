<div>
    {{-- MOBILE (md:hidden): house style --}}
    <div class="md:hidden">
        <x-admin.mobile.search wire:model.live.debounce.300ms="search" :placeholder="__('Search campaigns…')" class="mb-3" />

        <div class="am-caption">{{ trans_choice(':count campaign|:count campaigns', $campaigns->total(), ['count' => $campaigns->total()]) }}</div>

        @if ($campaigns->isNotEmpty())
            <x-admin.mobile.list>
                @foreach ($campaigns as $campaign)
                    @php
                        $mVariant = match ($campaign->status) {
                            'active', 'completed' => 'success',
                            'published' => 'info',
                            'closed' => 'danger',
                            default => 'muted', // draft
                        };
                        $mGoal = $campaign->goal_amount_npr ? number_format((float) $campaign->goal_amount_npr, 2) : null;
                        $mRaised = number_format($campaign->totalConfirmedNpr(), 2);
                        $mSubtitle = ($mGoal ? __('Goal: NPR ').$mGoal.' · ' : '').(__('Raised: NPR ').$mRaised);
                    @endphp
                    <x-admin.mobile.list-row
                        :href="route('admin.fundraiser.campaigns.edit', $campaign)"
                        :title="$campaign->title_en"
                        :subtitle="$mSubtitle"
                        :status="$mVariant"
                        :status-label="$statuses[$campaign->status] ?? ucfirst($campaign->status)" />
                @endforeach
            </x-admin.mobile.list>
        @else
            <x-admin.mobile.list>
                <div class="am-empty">
                    <i aria-hidden="true" class="ph ph-megaphone text-3xl"></i>
                    <p class="text-sm">{{ __('No campaigns found') }}</p>
                </div>
            </x-admin.mobile.list>
        @endif

    </div>

    {{-- DESKTOP (md+): toolbar, filters, table --}}
    <div class="hidden md:block">
    {{-- Search --}}
    <div class="admin-toolbar flex flex-wrap items-center justify-end gap-3 px-3 py-2">
        <span wire:loading wire:target="search,status,gotoPage,nextPage,previousPage" class="text-xs text-text-muted">{{ __('Loading…') }}</span>
        <input type="search" wire:model.live.debounce.300ms="search" placeholder="{{ __('Search campaigns…') }}"
            class="w-full border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40 md:w-64">
    </div>

    <div class="border-t border-border"></div>

    {{-- Filters --}}
    <div class="grid gap-3 px-3 py-2 md:grid-cols-2">
        <div class="space-y-1">
            <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Status') }}</label>
            <x-admin.select wire:model.live.debounce.150ms="status"
                class="w-full border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                <option value="">{{ __('All statuses') }}</option>
                @foreach ($statuses as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </x-admin.select>
        </div>
    </div>

    <div class="border-t border-border"></div>

    {{-- Table --}}
    <div class="overflow-x-auto">
        <table class="admin-table--cards min-w-full divide-y divide-border text-sm">
            <thead class="bg-surface-alt text-xs uppercase tracking-wide text-text-muted">
                <tr>
                    <th class="px-4 py-3 text-left">{{ __('Title') }}</th>
                    <th class="px-4 py-3 text-left">{{ __('Status') }}</th>
                    <th class="px-4 py-3 text-left">{{ __('Goal (NPR)') }}</th>
                    <th class="px-4 py-3 text-left">{{ __('Raised (NPR)') }}</th>
                    <th class="px-4 py-3 text-left">{{ __('Donors') }}</th>
                    <th class="px-4 py-3 text-left">{{ __('Created') }}</th>
                    <th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-border">
                @forelse ($campaigns as $campaign)
                    <tr class="hover:bg-surface-alt/50">
                        <td data-label="{{ __('Title') }}" class="px-4 py-3 align-top font-semibold text-text">
                            {{ $campaign->title_en }}
                            @if ($campaign->is_featured)
                                <span class="ml-1 inline-flex items-center px-1.5 py-0.5 text-[10px] font-bold uppercase bg-status-warning/10 text-status-warning">{{ __('Featured') }}</span>
                            @endif
                        </td>
                        <td data-label="{{ __('Status') }}" class="px-4 py-3 align-top">
                            @php
                                // Map campaign statuses to status-badge keys.
                                // 'closed' has no badge key; route to 'rejected' (danger token).
                                // 'published' (scheduled-for-launch) routes to 'scheduled' (brand token).
                                $badgeStatus = match ($campaign->status) {
                                    'published' => 'scheduled',
                                    'closed' => 'rejected',
                                    default => $campaign->status,
                                };
                            @endphp
                            <x-admin.status-badge :status="$badgeStatus">
                                {{ $statuses[$campaign->status] ?? $campaign->status }}
                            </x-admin.status-badge>
                        </td>
                        <td data-label="{{ __('Goal (NPR)') }}" class="px-4 py-3 align-top text-text">{{ $campaign->goal_amount_npr ? number_format((float) $campaign->goal_amount_npr, 2) : '—' }}</td>
                        <td data-label="{{ __('Raised (NPR)') }}" class="px-4 py-3 align-top text-text">{{ number_format($campaign->totalConfirmedNpr(), 2) }}</td>
                        <td data-label="{{ __('Donors') }}" class="px-4 py-3 align-top text-text">{{ $campaign->donorCount() }}</td>
                        <td data-label="{{ __('Created') }}" class="px-4 py-3 align-top text-text">{{ $campaign->created_at->format('M d, Y') }}</td>
                        <td data-actions class="px-4 py-3 align-top text-right">
                            <div class="flex items-center justify-end gap-2 text-xs font-semibold">
                                <a href="{{ route('admin.fundraiser.campaigns.edit', $campaign) }}" class="text-brand-primary hover:underline">{{ __('Edit') }}</a>

                                @if ($campaign->status === 'draft')
                                    <button wire:click="publish({{ $campaign->id }})" wire:confirm="{{ __('Publish this campaign?') }}" class="text-brand-primary hover:underline">{{ __('Publish') }}</button>
                                    <button wire:click="deleteCampaign({{ $campaign->id }})" wire:confirm="{{ __('Delete this draft campaign?') }}" class="text-status-danger hover:underline">{{ __('Delete') }}</button>
                                @elseif ($campaign->status === 'published')
                                    <button wire:click="activate({{ $campaign->id }})" wire:confirm="{{ __('Activate this campaign to start accepting donations?') }}" class="text-status-success hover:underline">{{ __('Activate') }}</button>
                                @elseif ($campaign->status === 'active')
                                    <button wire:click="complete({{ $campaign->id }})" wire:confirm="{{ __('Mark this campaign as completed?') }}" class="text-status-success hover:underline">{{ __('Complete') }}</button>
                                    <button wire:click="close({{ $campaign->id }})" wire:confirm="{{ __('Close this campaign?') }}" class="text-status-danger hover:underline">{{ __('Close') }}</button>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7">
                            <x-admin.empty-state icon="ph-megaphone" title="No campaigns found" description="Create your first fundraising campaign to get started." />
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    </div>{{-- /desktop (hidden md:block) --}}

    <div class="border-t border-border">
        <x-pagination.summary :paginator="$campaigns" class="px-4 py-3" />
    </div>
</div>
