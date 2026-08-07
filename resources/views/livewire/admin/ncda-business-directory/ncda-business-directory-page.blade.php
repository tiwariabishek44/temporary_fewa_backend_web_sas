@php
    $mobileTitles = [
        'listings' => __('Business Directory'),
        'categories' => __('Categories'),
        'fields' => __('Directory Fields'),
        'settings' => __('nav.admin.settings'),
    ];
    $mobileTitle = $mobileTitles[$tab] ?? __('Business Directory');
@endphp

<div class="space-y-6">
    {{-- MOBILE (md:hidden): house style. Four tabs no longer fit a plain
         segmented control, so the strip scrolls horizontally — mirrors the
         pattern used by the global admin Settings page for its own tab row. --}}
    <x-admin.mobile.header
        :title="$mobileTitle"
        :eyebrow="__('nav.bottom.home')"
        :eyebrow-href="route('admin.dashboard')">
        <div class="-mx-1 overflow-x-auto px-1 pb-1">
            <div class="am-seg w-max">
                <button type="button" wire:click="switchTab('listings')"
                    @class(['am-seg__btn flex-none whitespace-nowrap px-3', 'am-seg__btn--active' => $tab === 'listings'])>
                    {{ __('Listings') }}
                </button>
                <button type="button" wire:click="switchTab('categories')"
                    @class(['am-seg__btn flex-none whitespace-nowrap px-3', 'am-seg__btn--active' => $tab === 'categories'])>
                    {{ __('Categories') }}
                </button>
                <button type="button" wire:click="switchTab('fields')"
                    @class(['am-seg__btn flex-none whitespace-nowrap px-3', 'am-seg__btn--active' => $tab === 'fields'])>
                    {{ __('Directory Fields') }}
                </button>
                <button type="button" wire:click="switchTab('settings')"
                    @class(['am-seg__btn flex-none whitespace-nowrap px-3', 'am-seg__btn--active' => $tab === 'settings'])>
                    {{ __('nav.admin.settings') }}
                </button>
            </div>
        </div>
    </x-admin.mobile.header>

    @if ($tab === 'listings')
        <x-admin.mobile.fab
            :href="route('admin.ncda-business-directory.create')"
            icon="plus"
            :label="__('ncda_business_directory.admin.add_business_button')"
            class="md:hidden" />
    @endif

    <div class="md:border md:border-border md:bg-white md:shadow-sm">
        {{-- Row 1: Tabs (desktop only) --}}
        <div class="hidden md:flex flex-wrap items-center justify-between gap-3 px-3 py-2">
            <div class="admin-tabs flex items-center gap-4">
                <button type="button" wire:click="switchTab('listings')"
                    class="inline-flex items-center px-1 py-1.5 text-sm font-semibold transition border-b-2 {{ $tab === 'listings' ? 'border-brand-primary text-brand-primary' : 'border-transparent text-text hover:text-brand-primary hover:border-brand-primary/40' }}">
                    {{ __('Business Listings') }}
                </button>
                <button type="button" wire:click="switchTab('categories')"
                    class="inline-flex items-center px-1 py-1.5 text-sm font-semibold transition border-b-2 {{ $tab === 'categories' ? 'border-brand-primary text-brand-primary' : 'border-transparent text-text hover:text-brand-primary hover:border-brand-primary/40' }}">
                    {{ __('Categories') }}
                </button>
                <button type="button" wire:click="switchTab('fields')"
                    class="inline-flex items-center px-1 py-1.5 text-sm font-semibold transition border-b-2 {{ $tab === 'fields' ? 'border-brand-primary text-brand-primary' : 'border-transparent text-text hover:text-brand-primary hover:border-brand-primary/40' }}">
                    {{ __('Directory Fields') }}
                </button>
                <button type="button" wire:click="switchTab('settings')"
                    class="inline-flex items-center px-1 py-1.5 text-sm font-semibold transition border-b-2 {{ $tab === 'settings' ? 'border-brand-primary text-brand-primary' : 'border-transparent text-text hover:text-brand-primary hover:border-brand-primary/40' }}">
                    {{ __('nav.admin.settings') }}
                </button>
            </div>
        </div>

        <div class="hidden md:block border-t border-border"></div>

        {{-- Tab Content --}}
        @if ($tab === 'listings')
            @livewire('admin.ncda-business-directory.index', key('ncda-bd-listings'))
        @elseif ($tab === 'categories')
            @livewire('admin.ncda-business-directory.categories-index', key('ncda-bd-categories'))
        @elseif ($tab === 'fields')
            @livewire('admin.ncda-business-directory.fields-config', key('ncda-bd-fields'))
        @elseif ($tab === 'settings')
            @livewire('admin.ncda-business-directory.settings', key('ncda-bd-settings'))
        @endif
    </div>
</div>
