<div class="space-y-4 md:space-y-6">
    {{-- MOBILE (md:hidden): house-style header + segmented tabs --}}
    <x-admin.mobile.header
        :title="$tab === 'categories' ? __('nav.admin.event_categories') : ($tab === 'calendar' ? __('events.admin.calendar.tab') : __('nav.admin.events'))"
        :eyebrow="__('nav.bottom.home')"
        :eyebrow-href="route('admin.dashboard')">
        <x-admin.mobile.segmented>
            <button type="button" wire:click="switchTab('events')" @class(['am-seg__btn', 'am-seg__btn--active' => $tab === 'events'])>{{ __('nav.admin.events') }}</button>
            <button type="button" wire:click="switchTab('categories')" @class(['am-seg__btn', 'am-seg__btn--active' => $tab === 'categories'])>{{ __('Categories') }}</button>
            <button type="button" wire:click="switchTab('calendar')" @class(['am-seg__btn', 'am-seg__btn--active' => $tab === 'calendar'])>{{ __('events.admin.calendar.tab') }}</button>
        </x-admin.mobile.segmented>
    </x-admin.mobile.header>

    @if ($tab === 'events')
        <x-admin.mobile.fab :href="route('admin.cms.events.create')" icon="plus" :label="__('events.admin.actions.create')" class="md:hidden" />
    @elseif ($tab === 'categories')
        <x-admin.mobile.fab :href="route('admin.cms.events.categories.create')" icon="plus" :label="__('events.admin.categories.actions.create')" class="md:hidden" />
    @endif

    <div class="md:border md:border-border md:bg-white md:shadow-sm">
        {{-- Row 1: Tabs + Action Buttons --}}
        <div class="hidden md:flex flex-wrap items-center justify-between gap-3 px-3 py-2">
            <div class="admin-tabs flex items-center gap-4">
                <button type="button" wire:click="switchTab('events')"
                    class="inline-flex items-center px-1 py-1.5 text-sm font-semibold transition border-b-2 {{ $tab === 'events' ? 'border-brand-primary text-brand-primary' : 'border-transparent text-text hover:text-brand-primary hover:border-brand-primary/40' }}">
                    {{ __('nav.admin.events') }}
                </button>
                <button type="button" wire:click="switchTab('categories')"
                    class="inline-flex items-center px-1 py-1.5 text-sm font-semibold transition border-b-2 {{ $tab === 'categories' ? 'border-brand-primary text-brand-primary' : 'border-transparent text-text hover:text-brand-primary hover:border-brand-primary/40' }}">
                    {{ __('nav.admin.event_categories') }}
                </button>
                <button type="button" wire:click="switchTab('calendar')"
                    class="inline-flex items-center px-1 py-1.5 text-sm font-semibold transition border-b-2 {{ $tab === 'calendar' ? 'border-brand-primary text-brand-primary' : 'border-transparent text-text hover:text-brand-primary hover:border-brand-primary/40' }}">
                    {{ __('events.admin.calendar.tab') }}
                </button>
            </div>
            <div class="flex items-center gap-2">
                @if ($tab === 'events')
                    <a href="{{ route('admin.cms.events.create') }}"
                        class="inline-flex items-center gap-2 bg-brand-primary px-3 py-1.5 text-sm font-semibold text-white transition hover:bg-brand-primary/90 focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        {{ __('events.admin.actions.create') }}
                    </a>
                @elseif ($tab === 'categories')
                    <a href="{{ route('admin.cms.events.categories.create') }}"
                        class="inline-flex items-center gap-2 bg-brand-primary px-3 py-1.5 text-sm font-semibold text-white transition hover:bg-brand-primary/90 focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        {{ __('events.admin.categories.actions.create') }}
                    </a>
                @endif
            </div>
        </div>

        <div class="hidden md:block border-t border-border"></div>

        {{-- Tab Content --}}
        @if ($tab === 'events')
            @livewire('admin.cms.event-table', key('event-table'))
        @elseif ($tab === 'categories')
            @livewire('admin.cms.event-category-table', key('event-category-table'))
        @elseif ($tab === 'calendar')
            @livewire('admin.cms.event-calendar', key('event-calendar'))
        @endif
    </div>
</div>
