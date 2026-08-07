@php
    $mobileTitle = match ($tab) {
        'donations' => __('Donations'),
        'review'    => __('Payment Review'),
        'settings'  => __('nav.admin.settings'),
        default     => __('Campaigns'),
    };
@endphp

<div class="space-y-6">
    {{-- MOBILE (md:hidden): house style --}}
    <x-admin.mobile.header
        :title="$mobileTitle"
        :eyebrow="__('nav.bottom.home')"
        :eyebrow-href="route('admin.dashboard')"
    >
        <x-admin.mobile.segmented>
            <button type="button" wire:click="switchTab('campaigns')" @class(['am-seg__btn', 'am-seg__btn--active' => $tab === 'campaigns'])>{{ __('Campaigns') }}</button>
            <button type="button" wire:click="switchTab('donations')" @class(['am-seg__btn', 'am-seg__btn--active' => $tab === 'donations'])>{{ __('Donations') }}</button>
            <button type="button" wire:click="switchTab('review')" @class(['am-seg__btn', 'am-seg__btn--active' => $tab === 'review'])>{{ __('Review') }}</button>
            <button type="button" wire:click="switchTab('settings')" @class(['am-seg__btn', 'am-seg__btn--active' => $tab === 'settings'])>{{ __('nav.admin.settings') }}</button>
        </x-admin.mobile.segmented>
    </x-admin.mobile.header>

    @if ($tab === 'campaigns')
        <x-admin.mobile.fab :href="route('admin.fundraiser.campaigns.create')" icon="plus" :label="__('Create')" class="md:hidden" />
    @endif

    <div class="md:border md:border-border md:bg-white md:shadow-sm">
        {{-- Desktop Tabs + Action Buttons --}}
        <div class="hidden md:flex flex-wrap items-center justify-between gap-3 px-3 py-2">
            <div class="admin-tabs flex items-center gap-4">
                <button type="button" wire:click="switchTab('campaigns')"
                    class="inline-flex items-center px-1 py-1.5 text-sm font-semibold transition border-b-2 {{ $tab === 'campaigns' ? 'border-brand-primary text-brand-primary' : 'border-transparent text-text hover:text-brand-primary hover:border-brand-primary/40' }}">
                    {{ __('Campaigns') }}
                </button>
                <button type="button" wire:click="switchTab('donations')"
                    class="inline-flex items-center px-1 py-1.5 text-sm font-semibold transition border-b-2 {{ $tab === 'donations' ? 'border-brand-primary text-brand-primary' : 'border-transparent text-text hover:text-brand-primary hover:border-brand-primary/40' }}">
                    {{ __('Donations') }}
                </button>
                <button type="button" wire:click="switchTab('review')"
                    class="inline-flex items-center px-1 py-1.5 text-sm font-semibold transition border-b-2 {{ $tab === 'review' ? 'border-brand-primary text-brand-primary' : 'border-transparent text-text hover:text-brand-primary hover:border-brand-primary/40' }}">
                    {{ __('Payment Review') }}
                </button>
                <button type="button" wire:click="switchTab('settings')"
                    class="inline-flex items-center px-1 py-1.5 text-sm font-semibold transition border-b-2 {{ $tab === 'settings' ? 'border-brand-primary text-brand-primary' : 'border-transparent text-text hover:text-brand-primary hover:border-brand-primary/40' }}">
                    {{ __('nav.admin.settings') }}
                </button>
            </div>
            <div class="flex items-center gap-2">
                @if ($tab === 'campaigns')
                    <a href="{{ route('admin.fundraiser.campaigns.create') }}"
                        class="inline-flex items-center gap-2 bg-brand-primary px-3 py-1.5 text-sm font-semibold text-white transition hover:bg-brand-primary/90 focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        {{ __('Create Campaign') }}
                    </a>
                @else
                    <span class="invisible inline-flex items-center px-3 py-1.5 text-sm">&nbsp;</span>
                @endif
            </div>
        </div>

        <div class="hidden md:block border-t border-border"></div>

        {{-- Tab Content --}}
        @if ($tab === 'campaigns')
            @livewire('admin.fundraiser.campaign-table', key('fr-campaign-table'))
        @elseif ($tab === 'donations')
            @livewire('admin.fundraiser.donation-table', key('fr-donation-table'))
        @elseif ($tab === 'review')
            @livewire('admin.fundraiser.fr-payment-review-table', key('fr-payment-review-table'))
        @elseif ($tab === 'settings')
            @livewire('admin.fundraiser.campaign-settings', key('fr-campaign-settings'))
        @endif
    </div>
</div>
