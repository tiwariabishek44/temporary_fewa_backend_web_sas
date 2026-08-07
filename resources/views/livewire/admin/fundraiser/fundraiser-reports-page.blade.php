<div class="space-y-6">
    {{-- MOBILE (md:hidden): house style header + segmented tabs --}}
    <x-admin.mobile.header :title="match($tab) { 'campaign' => __('Campaign Detail'), 'export' => __('Export'), default => __('Fundraiser Reports') }"
                           :eyebrow="__('nav.bottom.home')"
                           :eyebrow-href="route('admin.dashboard')">
        <x-admin.mobile.segmented>
            <button type="button" wire:click="switchTab('overview')" @class(['am-seg__btn', 'am-seg__btn--active' => $tab === 'overview'])>{{ __('Overview') }}</button>
            <button type="button" wire:click="switchTab('campaign')" @class(['am-seg__btn', 'am-seg__btn--active' => $tab === 'campaign'])>{{ __('Campaign') }}</button>
            <button type="button" wire:click="switchTab('export')" @class(['am-seg__btn', 'am-seg__btn--active' => $tab === 'export'])>{{ __('Export') }}</button>
        </x-admin.mobile.segmented>
    </x-admin.mobile.header>

    <div class="md:border md:border-border md:bg-white md:shadow-sm">
        {{-- Tabs --}}
        <div class="hidden md:flex admin-tabs flex-wrap items-center gap-4 px-3 py-2">
            <button type="button" wire:click="switchTab('overview')"
                class="inline-flex items-center px-1 py-1.5 text-sm font-semibold transition border-b-2 {{ $tab === 'overview' ? 'border-brand-primary text-brand-primary' : 'border-transparent text-text hover:text-brand-primary hover:border-brand-primary/40' }}">
                {{ __('Overview') }}
            </button>
            <button type="button" wire:click="switchTab('campaign')"
                class="inline-flex items-center px-1 py-1.5 text-sm font-semibold transition border-b-2 {{ $tab === 'campaign' ? 'border-brand-primary text-brand-primary' : 'border-transparent text-text hover:text-brand-primary hover:border-brand-primary/40' }}">
                {{ __('Campaign Detail') }}
            </button>
            <button type="button" wire:click="switchTab('export')"
                class="inline-flex items-center px-1 py-1.5 text-sm font-semibold transition border-b-2 {{ $tab === 'export' ? 'border-brand-primary text-brand-primary' : 'border-transparent text-text hover:text-brand-primary hover:border-brand-primary/40' }}">
                {{ __('Export') }}
            </button>
        </div>

        <div class="hidden md:block border-t border-border"></div>

        <div class="md:p-6">
            @if ($tab === 'overview')
                {{-- Overall Summary --}}
                <div class="grid gap-4 md:grid-cols-2 lg:grid-cols-4">
                    <div class="border border-border bg-surface p-4">
                        <div class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Total Raised (NPR)') }}</div>
                        <div class="mt-1 text-2xl font-bold text-text">{{ number_format($overallSummary['total_raised'], 2) }}</div>
                    </div>
                    <div class="border border-border bg-surface p-4">
                        <div class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Total Donors') }}</div>
                        <div class="mt-1 text-2xl font-bold text-text">{{ number_format($overallSummary['total_donors']) }}</div>
                    </div>
                    <div class="border border-border bg-surface p-4">
                        <div class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Active Campaigns') }}</div>
                        <div class="mt-1 text-2xl font-bold text-text">{{ $overallSummary['active_campaigns'] }}</div>
                    </div>
                    <div class="border border-border bg-surface p-4">
                        <div class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Completed Campaigns') }}</div>
                        <div class="mt-1 text-2xl font-bold text-text">{{ $overallSummary['completed_campaigns'] }}</div>
                    </div>
                </div>

            @elseif ($tab === 'campaign')
                {{-- Campaign Selector --}}
                <div class="mb-6 max-w-sm">
                    <label class="block text-sm font-semibold text-text">{{ __('Select Campaign') }}</label>
                    <x-admin.select wire:model.live="selectedCampaignId" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        <option value="">{{ __('Choose a campaign…') }}</option>
                        @foreach ($campaigns as $c)
                            <option value="{{ $c->id }}">{{ $c->title_en }} ({{ $c->status }})</option>
                        @endforeach
                    </x-admin.select>
                </div>

                @if ($campaignSummary)
                    <div class="grid gap-4 md:grid-cols-2 lg:grid-cols-4">
                        <div class="border border-border bg-surface p-4">
                            <div class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Confirmed Amount (NPR)') }}</div>
                            <div class="mt-1 text-2xl font-bold text-text">{{ number_format($campaignSummary['confirmed_amount'], 2) }}</div>
                        </div>
                        <div class="border border-border bg-surface p-4">
                            <div class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Pending Amount (NPR)') }}</div>
                            <div class="mt-1 text-2xl font-bold text-status-warning">{{ number_format($campaignSummary['pending_amount'], 2) }}</div>
                        </div>
                        <div class="border border-border bg-surface p-4">
                            <div class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Unique Donors') }}</div>
                            <div class="mt-1 text-2xl font-bold text-text">{{ $campaignSummary['unique_donors'] }}</div>
                        </div>
                        <div class="border border-border bg-surface p-4">
                            <div class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Avg Donation (NPR)') }}</div>
                            <div class="mt-1 text-2xl font-bold text-text">{{ number_format($campaignSummary['avg_donation'], 2) }}</div>
                        </div>
                    </div>
                    @if ($campaignSummary['goal_amount_npr'])
                        <div class="mt-4 border border-border bg-surface p-4">
                            <div class="flex items-center justify-between text-sm">
                                <span class="font-semibold text-text">{{ __('Progress') }}</span>
                                <span class="text-text-muted">{{ $campaignSummary['progress_percent'] ?? 0 }}%</span>
                            </div>
                            <div class="mt-2 h-3 w-full overflow-hidden bg-border">
                                <div class="h-full bg-brand-primary transition-all" style="width: {{ min($campaignSummary['progress_percent'] ?? 0, 100) }}%"></div>
                            </div>
                            <div class="mt-1 text-xs text-text-muted">
                                {{ number_format($campaignSummary['confirmed_amount'], 2) }} / {{ number_format($campaignSummary['goal_amount_npr'], 2) }} NPR
                            </div>
                        </div>
                    @endif
                @else
                    <p class="text-sm text-text-muted">{{ __('Select a campaign to view its report.') }}</p>
                @endif

            @elseif ($tab === 'export')
                <div class="max-w-sm space-y-4">
                    <div>
                        <label class="block text-sm font-semibold text-text">{{ __('Select Campaign to Export') }}</label>
                        <x-admin.select wire:model="selectedCampaignId" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                            <option value="">{{ __('Choose a campaign…') }}</option>
                            @foreach ($campaigns as $c)
                                <option value="{{ $c->id }}">{{ $c->title_en }}</option>
                            @endforeach
                        </x-admin.select>
                    </div>
                    <button type="button" wire:click="exportCampaign" @disabled(!$selectedCampaignId)
                        class="bg-brand-primary px-4 py-2 text-sm font-semibold text-white transition hover:bg-brand-primary/90 disabled:opacity-50 focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        {{ __('Export CSV') }}
                    </button>
                </div>
            @endif
        </div>
    </div>
</div>
