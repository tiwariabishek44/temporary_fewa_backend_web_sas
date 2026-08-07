<div class="space-y-6">
    {{-- MOBILE (md:hidden): house style header --}}
    <x-admin.mobile.header :title="__('App Slider')"
        :eyebrow="__('nav.bottom.home')" :eyebrow-href="route('admin.dashboard')" />

    @if ($tab === 'app-slider')
        <x-admin.mobile.fab :href="route('admin.cms.app-slider.create')" icon="plus" :label="__('Add Slider')" class="md:hidden" />
    @endif

    <div class="md:border md:border-border md:bg-white md:shadow-sm">
        {{-- Row 1: Tabs + Action Buttons --}}
        <div class="hidden md:flex flex-wrap items-center justify-between gap-3 px-3 py-2">
            <div class="admin-tabs flex items-center gap-4">
                <button type="button" wire:click="switchTab('app-slider')"
                    class="inline-flex items-center px-1 py-1.5 text-sm font-semibold transition border-b-2 {{ $tab === 'app-slider' ? 'border-brand-primary text-brand-primary' : 'border-transparent text-text hover:text-brand-primary hover:border-brand-primary/40' }}">
                    {{ __('App Slider') }}
                </button>
            </div>
            <div class="flex items-center gap-2">
                @if ($tab === 'app-slider')
                    <a href="{{ route('admin.cms.app-slider.create') }}"
                        class="inline-flex items-center gap-2 bg-brand-primary px-3 py-1.5 text-sm font-semibold text-white transition hover:bg-brand-primary/90 focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        {{ __('Add Slider') }}
                    </a>
                @else
                    <span class="invisible inline-flex items-center px-3 py-1.5 text-sm">&nbsp;</span>
                @endif
            </div>
        </div>

        <div class="hidden md:block border-t border-border"></div>

        {{-- Tab Content --}}
        @if ($tab === 'app-slider')
            @livewire('admin.cms.app-slider-table', key('app-slider-table'))
        @endif
    </div>
</div>
