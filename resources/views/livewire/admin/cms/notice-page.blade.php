<div class="space-y-4 md:space-y-6">
    {{-- MOBILE (md:hidden): house-style header + segmented tabs --}}
    <x-admin.mobile.header
        :title="$tab === 'delivery-reports' ? __('Delivery Reports') : __('nav.admin.notices')"
        :eyebrow="__('nav.bottom.home')"
        :eyebrow-href="route('admin.dashboard')">
        <x-admin.mobile.segmented>
            <button type="button" wire:click="switchTab('notices')" @class(['am-seg__btn', 'am-seg__btn--active' => $tab === 'notices'])>{{ __('nav.admin.notices') }}</button>
            <button type="button" wire:click="switchTab('delivery-reports')" @class(['am-seg__btn', 'am-seg__btn--active' => $tab === 'delivery-reports'])>{{ __('nav.sections.reports') }}</button>
        </x-admin.mobile.segmented>
    </x-admin.mobile.header>

    @if ($tab === 'notices')
        <x-admin.mobile.fab :href="route('admin.cms.notices.create')" icon="plus" :label="__('Create Notice')" class="md:hidden" />
    @endif

    <div class="md:border md:border-border md:bg-white md:shadow-sm">
        {{-- Row 1: Tabs + Action Buttons --}}
        <div class="hidden md:flex flex-wrap items-center justify-between gap-3 px-3 py-2">
            <div class="admin-tabs flex items-center gap-4">
                <button type="button" wire:click="switchTab('notices')"
                    class="inline-flex items-center px-1 py-1.5 text-sm font-semibold transition border-b-2 {{ $tab === 'notices' ? 'border-brand-primary text-brand-primary' : 'border-transparent text-text hover:text-brand-primary hover:border-brand-primary/40' }}">
                    {{ __('nav.admin.notices') }}
                </button>
                <button type="button" wire:click="switchTab('delivery-reports')"
                    class="inline-flex items-center px-1 py-1.5 text-sm font-semibold transition border-b-2 {{ $tab === 'delivery-reports' ? 'border-brand-primary text-brand-primary' : 'border-transparent text-text hover:text-brand-primary hover:border-brand-primary/40' }}">
                    {{ __('Delivery Reports') }}
                </button>
            </div>
            <div class="flex items-center gap-2">
                @if ($tab === 'notices')
                    <a href="{{ route('admin.cms.notices.create') }}"
                        class="inline-flex items-center gap-2 bg-brand-primary px-3 py-1.5 text-sm font-semibold text-white transition hover:bg-brand-primary/90 focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        {{ __('Create Notice') }}
                    </a>
                @else
                    <span class="invisible inline-flex items-center px-3 py-1.5 text-sm">&nbsp;</span>
                @endif
            </div>
        </div>

        <div class="hidden md:block border-t border-border"></div>

        {{-- Tab Content --}}
        @if ($tab === 'notices')
            @livewire('admin.cms.notice-table', key('notice-table'))
        @elseif ($tab === 'delivery-reports')
            @livewire('admin.cms.notice-delivery-report', key('notice-delivery-report'))
        @endif
    </div>
</div>
