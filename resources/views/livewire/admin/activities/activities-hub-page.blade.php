<div class="space-y-4 md:space-y-6">
    {{-- MOBILE (md:hidden): house-style header + segmented tabs --}}
    <x-admin.mobile.header
        :title="$tab === 'categories' ? __('activities.tabs.categories') : __('activities.tabs.activities')"
        :eyebrow="__('nav.bottom.home')"
        :eyebrow-href="route('admin.dashboard')">
        @if (count($allowedTabs) > 1)
            <x-admin.mobile.segmented>
                @if (in_array('activities', $allowedTabs, true))
                    <button type="button" wire:click="switchTab('activities')" @class(['am-seg__btn', 'am-seg__btn--active' => $tab === 'activities'])>{{ __('activities.tabs.activities') }}</button>
                @endif
                @if (in_array('categories', $allowedTabs, true))
                    <button type="button" wire:click="switchTab('categories')" @class(['am-seg__btn', 'am-seg__btn--active' => $tab === 'categories'])>{{ __('activities.tabs.categories') }}</button>
                @endif
            </x-admin.mobile.segmented>
        @endif
    </x-admin.mobile.header>

    <div class="md:border md:border-border md:bg-white md:shadow-sm">
        {{-- Tabs (desktop) --}}
        @if (count($allowedTabs) > 1)
            <div class="hidden md:flex flex-wrap items-center justify-between gap-3 px-3 py-2">
                <div class="admin-tabs flex items-center gap-4">
                    @if (in_array('activities', $allowedTabs, true))
                        <button type="button" wire:click="switchTab('activities')"
                            class="inline-flex items-center px-1 py-1.5 text-sm font-semibold transition border-b-2 {{ $tab === 'activities' ? 'border-brand-primary text-brand-primary' : 'border-transparent text-text hover:text-brand-primary hover:border-brand-primary/40' }}">
                            {{ __('activities.tabs.activities') }}
                        </button>
                    @endif
                    @if (in_array('categories', $allowedTabs, true))
                        <button type="button" wire:click="switchTab('categories')"
                            class="inline-flex items-center px-1 py-1.5 text-sm font-semibold transition border-b-2 {{ $tab === 'categories' ? 'border-brand-primary text-brand-primary' : 'border-transparent text-text hover:text-brand-primary hover:border-brand-primary/40' }}">
                            {{ __('activities.tabs.categories') }}
                        </button>
                    @endif
                </div>
            </div>

            <div class="hidden md:block border-t border-border"></div>
        @endif

        {{-- Tab content --}}
        <div class="md:p-4">
            @if ($tab === 'categories')
                @livewire('admin.activities.categories-page', key('activities-categories'))
            @else
                @livewire('admin.activities.activities-page', key('activities-list'))
            @endif
        </div>
    </div>
</div>
