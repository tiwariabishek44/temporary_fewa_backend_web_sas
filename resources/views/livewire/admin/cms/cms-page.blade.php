@php
    $cmsMobileTitle = match ($tab) {
        'about' => __('About Us'),
        'contact' => __('cms.tab_contact'),
        default => __('Home Page'),
    };
@endphp

<div class="space-y-6">
    {{-- MOBILE (md:hidden): house style header + segmented tabs --}}
    <x-admin.mobile.header :title="$cmsMobileTitle"
        :eyebrow="__('nav.bottom.home')" :eyebrow-href="route('admin.dashboard')">
        <div class="am-seg">
            <button type="button" wire:click="switchTab('home')" @class(['am-seg__btn', 'am-seg__btn--active' => $tab === 'home'])>{{ __('Home Page') }}</button>
            <button type="button" wire:click="switchTab('about')" @class(['am-seg__btn', 'am-seg__btn--active' => $tab === 'about'])>{{ __('About Us') }}</button>
            <button type="button" wire:click="switchTab('contact')" @class(['am-seg__btn', 'am-seg__btn--active' => $tab === 'contact'])>{{ __('cms.tab_contact') }}</button>
        </div>
    </x-admin.mobile.header>

    <div class="md:border md:border-border md:bg-white md:shadow-sm">
        {{-- Row 1: Tabs + Action Buttons --}}
        <div class="hidden md:flex flex-wrap items-center justify-between gap-3 px-3 py-2">
            <div class="admin-tabs flex items-center gap-4">
                <button type="button" wire:click="switchTab('home')"
                    class="inline-flex items-center px-1 py-1.5 text-sm font-semibold transition border-b-2 {{ $tab === 'home' ? 'border-brand-primary text-brand-primary' : 'border-transparent text-text hover:text-brand-primary hover:border-brand-primary/40' }}">
                    {{ __('Home Page') }}
                </button>
                <button type="button" wire:click="switchTab('about')"
                    class="inline-flex items-center px-1 py-1.5 text-sm font-semibold transition border-b-2 {{ $tab === 'about' ? 'border-brand-primary text-brand-primary' : 'border-transparent text-text hover:text-brand-primary hover:border-brand-primary/40' }}">
                    {{ __('About Us') }}
                </button>
                <button type="button" wire:click="switchTab('contact')"
                    class="inline-flex items-center px-1 py-1.5 text-sm font-semibold transition border-b-2 {{ $tab === 'contact' ? 'border-brand-primary text-brand-primary' : 'border-transparent text-text hover:text-brand-primary hover:border-brand-primary/40' }}">
                    {{ __('cms.tab_contact') }}
                </button>
            </div>
            <div class="flex items-center gap-2">
                <span class="invisible inline-flex items-center px-3 py-1.5 text-sm">&nbsp;</span>
            </div>
        </div>

        <div class="hidden md:block border-t border-border"></div>

        {{-- Tab Content --}}
        @if ($tab === 'home')
            @livewire('admin.cms.home-page-editor', key('home-page-editor'))
        @elseif ($tab === 'about')
            @livewire('admin.cms.about-page-editor', key('about-page-editor'))
        @elseif ($tab === 'contact')
            @livewire('admin.cms.contact-page-editor', key('contact-page-editor'))
        @endif
    </div>
</div>
