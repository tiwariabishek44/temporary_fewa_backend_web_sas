<div class="space-y-4 md:space-y-6">
    {{-- MOBILE (md:hidden): house-style header + segmented tabs --}}
    <x-admin.mobile.header
        :title="$tab === 'types' ? __('associates.tabs.types') : __('associates.tabs.associates')"
        :eyebrow="__('nav.bottom.home')"
        :eyebrow-href="route('admin.dashboard')">
        <x-admin.mobile.segmented>
            <button type="button" wire:click="switchTab('associates')" @class(['am-seg__btn', 'am-seg__btn--active' => $tab === 'associates'])>{{ __('associates.tabs.associates') }}</button>
            <button type="button" wire:click="switchTab('types')" @class(['am-seg__btn', 'am-seg__btn--active' => $tab === 'types'])>{{ __('associates.tabs.types') }}</button>
        </x-admin.mobile.segmented>
    </x-admin.mobile.header>

    <div class="md:border md:border-border md:bg-white md:shadow-sm">
        {{-- Tabs --}}
        <div class="hidden md:flex flex-wrap items-center justify-between gap-3 px-3 py-2">
            <div class="admin-tabs flex items-center gap-4">
                <button type="button" wire:click="switchTab('associates')"
                    class="inline-flex items-center px-1 py-1.5 text-sm font-semibold transition border-b-2 {{ $tab === 'associates' ? 'border-brand-primary text-brand-primary' : 'border-transparent text-text hover:text-brand-primary hover:border-brand-primary/40' }}">
                    {{ __('associates.tabs.associates') }}
                </button>
                <button type="button" wire:click="switchTab('types')"
                    class="inline-flex items-center px-1 py-1.5 text-sm font-semibold transition border-b-2 {{ $tab === 'types' ? 'border-brand-primary text-brand-primary' : 'border-transparent text-text hover:text-brand-primary hover:border-brand-primary/40' }}">
                    {{ __('associates.tabs.types') }}
                </button>
            </div>
        </div>

        <div class="hidden md:block border-t border-border"></div>

        {{-- Tab Content --}}
        <div class="md:p-4">
            @if ($tab === 'associates')
                @livewire('admin.associates.associate-table', key('associate-table'))
            @elseif ($tab === 'types')
                @livewire('admin.associates.associate-type-table', key('associate-type-table'))
            @endif
        </div>
    </div>
</div>
