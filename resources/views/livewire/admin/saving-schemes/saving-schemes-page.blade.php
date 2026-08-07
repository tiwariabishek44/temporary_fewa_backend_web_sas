<div class="space-y-4 md:space-y-6">
    {{-- MOBILE (md:hidden): house style header + segmented tabs --}}
    <x-admin.mobile.header
        :title="$tab === 'categories' ? __('saving_schemes.categories') : __('saving_schemes.schemes')"
        :eyebrow="__('nav.bottom.home')"
        :eyebrow-href="route('admin.dashboard')">
        <x-admin.mobile.segmented>
            <button type="button" wire:click="switchTab('schemes')" @class(['am-seg__btn', 'am-seg__btn--active' => $tab === 'schemes'])>{{ __('saving_schemes.schemes') }}</button>
            <button type="button" wire:click="switchTab('categories')" @class(['am-seg__btn', 'am-seg__btn--active' => $tab === 'categories'])>{{ __('saving_schemes.categories') }}</button>
        </x-admin.mobile.segmented>
    </x-admin.mobile.header>

    <div class="md:border md:border-border md:bg-white md:shadow-sm">
        {{-- Tabs --}}
        <div class="hidden md:flex admin-tabs flex-wrap items-center gap-4 px-3 py-2">
            <button type="button" wire:click="switchTab('schemes')"
                class="inline-flex items-center px-1 py-1.5 text-sm font-semibold transition border-b-2 {{ $tab === 'schemes' ? 'border-brand-primary text-brand-primary' : 'border-transparent text-text hover:text-brand-primary hover:border-brand-primary/40' }}">
                {{ __('saving_schemes.schemes') }}
            </button>
            <button type="button" wire:click="switchTab('categories')"
                class="inline-flex items-center px-1 py-1.5 text-sm font-semibold transition border-b-2 {{ $tab === 'categories' ? 'border-brand-primary text-brand-primary' : 'border-transparent text-text hover:text-brand-primary hover:border-brand-primary/40' }}">
                {{ __('saving_schemes.categories') }}
            </button>
        </div>

        <div class="hidden md:block border-t border-border"></div>

        {{-- Tab Content --}}
        <div class="md:p-3">
            @if ($tab === 'schemes')
                @livewire('admin.saving-schemes.saving-scheme-table', key('scheme-list'))
            @elseif ($tab === 'categories')
                @livewire('admin.saving-schemes.saving-scheme-category-table', key('scheme-categories'))
            @endif
        </div>
    </div>
</div>
