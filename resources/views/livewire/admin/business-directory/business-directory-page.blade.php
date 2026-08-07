@php
    $mobileTitle = $tab === 'categories' ? __('Categories') : __('Business Directory');
@endphp

<div class="space-y-6">
    {{-- MOBILE (md:hidden): house style --}}
    <x-admin.mobile.header
        :title="$mobileTitle"
        :eyebrow="__('nav.bottom.home')"
        :eyebrow-href="route('admin.dashboard')">
        <x-admin.mobile.segmented>
            <button type="button" wire:click="switchTab('listings')"
                @class(['am-seg__btn', 'am-seg__btn--active' => $tab === 'listings'])>
                {{ __('Listings') }}
            </button>
            <button type="button" wire:click="switchTab('categories')"
                @class(['am-seg__btn', 'am-seg__btn--active' => $tab === 'categories'])>
                {{ __('Categories') }}
            </button>
        </x-admin.mobile.segmented>
    </x-admin.mobile.header>

    @if ($tab === 'listings')
        <x-admin.mobile.fab
            :href="route('admin.business-directory.create')"
            icon="plus"
            :label="__('business_directory.admin.add_business_button')"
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
            </div>
        </div>

        <div class="hidden md:block border-t border-border"></div>

        {{-- Tab Content --}}
        @if ($tab === 'listings')
            @livewire('admin.business-directory.index', key('bd-listings'))
        @elseif ($tab === 'categories')
            @livewire('admin.business-directory.categories-index', key('bd-categories'))
        @endif
    </div>
</div>
