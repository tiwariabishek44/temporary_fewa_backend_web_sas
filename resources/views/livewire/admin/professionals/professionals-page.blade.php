<div class="space-y-4 md:space-y-6">
    {{-- MOBILE (md:hidden): house style header + segmented tabs --}}
    <x-admin.mobile.header
        :title="$tab === 'categories' ? __('Categories') : __('professionals.professionals')"
        :eyebrow="__('nav.bottom.home')"
        :eyebrow-href="route('admin.dashboard')">
        <x-admin.mobile.segmented>
            <button type="button" wire:click="switchTab('professionals')" @class(['am-seg__btn', 'am-seg__btn--active' => $tab === 'professionals'])>{{ __('professionals.professionals') }}</button>
            <button type="button" wire:click="switchTab('categories')" @class(['am-seg__btn', 'am-seg__btn--active' => $tab === 'categories'])>{{ __('Categories') }}</button>
        </x-admin.mobile.segmented>
    </x-admin.mobile.header>

    @if ($tab === 'professionals')
        <x-admin.mobile.fab :href="route('admin.professionals.create')" icon="plus" :label="__('New Professional')" class="md:hidden" />
    @else
        <x-admin.mobile.fab :href="route('admin.professionals.categories.create')" icon="plus" :label="__('professionals.new_category')" class="md:hidden" />
    @endif

    <div class="md:border md:border-border md:bg-white md:shadow-sm">
        {{-- Row 1: Tabs + Action Button --}}
        <div class="hidden md:flex flex-wrap items-center justify-between gap-3 px-3 py-2">
            <div class="admin-tabs flex items-center gap-4">
                <button type="button" wire:click="switchTab('professionals')"
                    class="inline-flex items-center px-1 py-1.5 text-sm font-semibold transition border-b-2 {{ $tab === 'professionals' ? 'border-brand-primary text-brand-primary' : 'border-transparent text-text hover:text-brand-primary hover:border-brand-primary/40' }}">
                    {{ __('professionals.professionals') }}
                </button>
                <button type="button" wire:click="switchTab('categories')"
                    class="inline-flex items-center px-1 py-1.5 text-sm font-semibold transition border-b-2 {{ $tab === 'categories' ? 'border-brand-primary text-brand-primary' : 'border-transparent text-text hover:text-brand-primary hover:border-brand-primary/40' }}">
                    {{ __('Categories') }}
                </button>
            </div>
            <div class="flex items-center gap-2">
                @if ($tab === 'professionals')
                    <a href="{{ route('admin.professionals.create') }}"
                        class="inline-flex items-center gap-2 bg-brand-primary px-3 py-1.5 text-sm font-semibold text-white transition hover:bg-brand-primary/90 focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        <x-icon name="plus" class="h-4 w-4 text-white" />
                        {{ __('New Professional') }}
                    </a>
                @else
                    <a href="{{ route('admin.professionals.categories.create') }}"
                        class="inline-flex items-center gap-2 bg-brand-primary px-3 py-1.5 text-sm font-semibold text-white transition hover:bg-brand-primary/90 focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        <x-icon name="plus" class="h-4 w-4 text-white" />
                        {{ __('professionals.new_category') }}
                    </a>
                @endif
            </div>
        </div>

        <div class="hidden md:block border-t border-border"></div>

        {{-- Tab Content --}}
        @if ($tab === 'professionals')
            @livewire('admin.professionals.professional-table', key('prof-professionals'))
        @elseif ($tab === 'categories')
            @livewire('admin.professionals.professional-category-table', key('prof-categories'))
        @endif
    </div>
</div>
