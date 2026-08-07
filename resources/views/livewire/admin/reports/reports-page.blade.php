<div class="space-y-6">
    {{-- MOBILE (md:hidden): house style header + segmented tabs --}}
    <x-admin.mobile.header :title="$tab === 'membership' ? __('Membership Reports') : __('Financial Reports')"
                           :eyebrow="__('nav.bottom.home')"
                           :eyebrow-href="route('admin.dashboard')">
        <x-admin.mobile.segmented>
            <button type="button" wire:click="switchTab('financial')" @class(['am-seg__btn', 'am-seg__btn--active' => $tab === 'financial'])>{{ __('Financial') }}</button>
            <button type="button" wire:click="switchTab('membership')" @class(['am-seg__btn', 'am-seg__btn--active' => $tab === 'membership'])>{{ __('reports.tab_membership') }}</button>
        </x-admin.mobile.segmented>
    </x-admin.mobile.header>

    <div class="md:border md:border-border md:bg-white md:shadow-sm">
        {{-- Row 1: Tabs --}}
        <div class="hidden md:flex flex-wrap items-center justify-between gap-3 px-3 py-2">
            <div class="admin-tabs flex items-center gap-4">
                <button type="button" wire:click="switchTab('financial')"
                    class="inline-flex items-center px-1 py-1.5 text-sm font-semibold transition border-b-2 {{ $tab === 'financial' ? 'border-brand-primary text-brand-primary' : 'border-transparent text-text hover:text-brand-primary hover:border-brand-primary/40' }}">
                    {{ __('Financial Reports') }}
                </button>
                <button type="button" wire:click="switchTab('membership')"
                    class="inline-flex items-center px-1 py-1.5 text-sm font-semibold transition border-b-2 {{ $tab === 'membership' ? 'border-brand-primary text-brand-primary' : 'border-transparent text-text hover:text-brand-primary hover:border-brand-primary/40' }}">
                    {{ __('Membership Reports') }}
                </button>
            </div>
            <div class="flex items-center gap-2">
                <span class="invisible inline-flex items-center px-3 py-1.5 text-sm">&nbsp;</span>
            </div>
        </div>

        <div class="hidden md:block border-t border-border"></div>

        {{-- Tab Content --}}
        @if ($tab === 'financial')
            @livewire('admin.reports.financial-report', key('financial-report'))
        @elseif ($tab === 'membership')
            @livewire('admin.reports.membership-report', key('membership-report'))
        @endif
    </div>
</div>
