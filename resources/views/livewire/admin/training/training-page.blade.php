<div class="space-y-4 md:space-y-6">
    {{-- MOBILE (md:hidden): house style header + segmented tabs --}}
    <x-admin.mobile.header
        :title="$tab === 'categories' ? __('Categories') : __('Programs')"
        :eyebrow="__('nav.bottom.home')"
        :eyebrow-href="route('admin.dashboard')">
        <x-admin.mobile.segmented>
            <button type="button" wire:click="switchTab('programs')" @class(['am-seg__btn', 'am-seg__btn--active' => $tab === 'programs'])>{{ __('Programs') }}</button>
            <button type="button" wire:click="switchTab('categories')" @class(['am-seg__btn', 'am-seg__btn--active' => $tab === 'categories'])>{{ __('Categories') }}</button>
        </x-admin.mobile.segmented>
    </x-admin.mobile.header>

    @if ($tab === 'programs')
        <x-admin.mobile.fab :href="route('admin.training.create')" icon="plus" :label="__('New Training')" class="md:hidden" />
    @else
        <x-admin.mobile.fab :href="route('admin.training.categories.create')" icon="plus" :label="__('New Category')" class="md:hidden" />
    @endif

    <div class="md:border md:border-border md:bg-white md:shadow-sm">
        {{-- Tab bar (the child components carry their own create/action buttons). --}}
        <div class="hidden md:flex admin-tabs flex-wrap items-center gap-4 px-3 py-2">
            <button type="button" wire:click="switchTab('programs')"
                class="inline-flex items-center px-1 py-1.5 text-sm font-semibold transition border-b-2 {{ $tab === 'programs' ? 'border-brand-primary text-brand-primary' : 'border-transparent text-text hover:text-brand-primary hover:border-brand-primary/40' }}">
                {{ __('Programs') }}
            </button>
            <button type="button" wire:click="switchTab('categories')"
                class="inline-flex items-center px-1 py-1.5 text-sm font-semibold transition border-b-2 {{ $tab === 'categories' ? 'border-brand-primary text-brand-primary' : 'border-transparent text-text hover:text-brand-primary hover:border-brand-primary/40' }}">
                {{ __('Categories') }}
            </button>
        </div>

        <div class="hidden md:block border-t border-border"></div>

        {{-- Tab Content --}}
        @if ($tab === 'programs')
            @livewire('admin.training.training-table', key('training-programs'))
        @elseif ($tab === 'categories')
            @livewire('admin.training.category-table', key('training-categories'))
        @endif
    </div>
</div>
