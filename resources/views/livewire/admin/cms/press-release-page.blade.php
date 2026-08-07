<div class="space-y-4 md:space-y-6">
    {{-- MOBILE (md:hidden): house-style header + segmented tabs --}}
    <x-admin.mobile.header
        :title="$tab === 'categories' ? __('press_releases.admin.categories.heading') : __('press_releases.admin.heading')"
        :eyebrow="__('nav.bottom.home')"
        :eyebrow-href="route('admin.dashboard')">
        <x-admin.mobile.segmented>
            <button type="button" wire:click="switchTab('press-releases')" @class(['am-seg__btn', 'am-seg__btn--active' => $tab === 'press-releases'])>{{ __('press_releases.admin.heading') }}</button>
            <button type="button" wire:click="switchTab('categories')" @class(['am-seg__btn', 'am-seg__btn--active' => $tab === 'categories'])>{{ __('Categories') }}</button>
        </x-admin.mobile.segmented>
    </x-admin.mobile.header>

    <x-admin.mobile.fab
        :href="$tab === 'categories' ? route('admin.cms.press-releases.categories.create') : route('admin.cms.press-releases.create')"
        icon="plus"
        :label="$tab === 'categories' ? __('press_releases.admin.categories.actions.add') : __('press_releases.admin.actions.add')"
        class="md:hidden" />

    <div class="md:border md:border-border md:bg-white md:shadow-sm">
        {{-- Row 1: Tabs + Action Buttons --}}
        <div class="hidden md:flex flex-wrap items-center justify-between gap-3 px-3 py-2">
            <div class="admin-tabs flex items-center gap-4">
                <button type="button" wire:click="switchTab('press-releases')"
                    class="inline-flex items-center px-1 py-1.5 text-sm font-semibold transition border-b-2 {{ $tab === 'press-releases' ? 'border-brand-primary text-brand-primary' : 'border-transparent text-text hover:text-brand-primary hover:border-brand-primary/40' }}">
                    {{ __('press_releases.admin.heading') }}
                </button>
                <button type="button" wire:click="switchTab('categories')"
                    class="inline-flex items-center px-1 py-1.5 text-sm font-semibold transition border-b-2 {{ $tab === 'categories' ? 'border-brand-primary text-brand-primary' : 'border-transparent text-text hover:text-brand-primary hover:border-brand-primary/40' }}">
                    {{ __('press_releases.admin.categories.heading') }}
                </button>
            </div>
            <div class="flex items-center gap-2">
                @if ($tab === 'press-releases')
                    <a href="{{ route('admin.cms.press-releases.create') }}"
                        class="inline-flex items-center gap-2 bg-brand-primary px-3 py-1.5 text-sm font-semibold text-white transition hover:bg-brand-primary/90 focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        {{ __('press_releases.admin.actions.add') }}
                    </a>
                @elseif ($tab === 'categories')
                    <a href="{{ route('admin.cms.press-releases.categories.create') }}"
                        class="inline-flex items-center gap-2 bg-brand-primary px-3 py-1.5 text-sm font-semibold text-white transition hover:bg-brand-primary/90 focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        {{ __('press_releases.admin.categories.actions.add') }}
                    </a>
                @endif
            </div>
        </div>

        <div class="hidden md:block border-t border-border"></div>

        {{-- Tab Content --}}
        @if ($tab === 'press-releases')
            @livewire('admin.cms.press-release-table', key('press-release-table'))
        @elseif ($tab === 'categories')
            @livewire('admin.cms.press-release-category-table', key('press-release-category-table'))
        @endif
    </div>
</div>
