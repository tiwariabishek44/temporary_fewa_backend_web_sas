<div class="space-y-4 md:space-y-6">
    {{-- MOBILE (md:hidden): house-style header + segmented tabs --}}
    <x-admin.mobile.header
        :title="$tab === 'categories' ? __('News Categories') : __('nav.admin.news')"
        :eyebrow="__('nav.bottom.home')"
        :eyebrow-href="route('admin.dashboard')">
        <x-admin.mobile.segmented>
            <button type="button" wire:click="switchTab('news')" @class(['am-seg__btn', 'am-seg__btn--active' => $tab === 'news'])>{{ __('nav.admin.news') }}</button>
            <button type="button" wire:click="switchTab('categories')" @class(['am-seg__btn', 'am-seg__btn--active' => $tab === 'categories'])>{{ __('Categories') }}</button>
        </x-admin.mobile.segmented>
    </x-admin.mobile.header>

    <x-admin.mobile.fab
        :href="$tab === 'categories' ? route('admin.cms.news.categories.create') : route('admin.cms.news.create')"
        icon="plus"
        :label="$tab === 'categories' ? __('Create Category') : __('Create News')"
        class="md:hidden" />

    <div class="md:border md:border-border md:bg-white md:shadow-sm">
        {{-- Row 1: Tabs + Action Buttons --}}
        <div class="hidden md:flex flex-wrap items-center justify-between gap-3 px-3 py-2">
            <div class="admin-tabs flex items-center gap-4">
                <button type="button" wire:click="switchTab('news')"
                    class="inline-flex items-center px-1 py-1.5 text-sm font-semibold transition border-b-2 {{ $tab === 'news' ? 'border-brand-primary text-brand-primary' : 'border-transparent text-text hover:text-brand-primary hover:border-brand-primary/40' }}">
                    {{ __('nav.admin.news') }}
                </button>
                <button type="button" wire:click="switchTab('categories')"
                    class="inline-flex items-center px-1 py-1.5 text-sm font-semibold transition border-b-2 {{ $tab === 'categories' ? 'border-brand-primary text-brand-primary' : 'border-transparent text-text hover:text-brand-primary hover:border-brand-primary/40' }}">
                    {{ __('News Categories') }}
                </button>
            </div>
            <div class="flex items-center gap-2">
                @if ($tab === 'news')
                    <a href="{{ route('admin.cms.news.create') }}"
                        class="inline-flex items-center gap-2 bg-brand-primary px-3 py-1.5 text-sm font-semibold text-white transition hover:bg-brand-primary/90 focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        {{ __('Create News') }}
                    </a>
                @elseif ($tab === 'categories')
                    <a href="{{ route('admin.cms.news.categories.create') }}"
                        class="inline-flex items-center gap-2 bg-brand-primary px-3 py-1.5 text-sm font-semibold text-white transition hover:bg-brand-primary/90 focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        {{ __('Create Category') }}
                    </a>
                @endif
            </div>
        </div>

        <div class="hidden md:block border-t border-border"></div>

        {{-- Tab Content --}}
        @if ($tab === 'news')
            @livewire('admin.cms.news-table', key('news-table'))
        @elseif ($tab === 'categories')
            @livewire('admin.cms.news-category-table', key('news-category-table'))
        @endif
    </div>
</div>
