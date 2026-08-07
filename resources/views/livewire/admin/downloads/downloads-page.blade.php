<div class="space-y-4 md:space-y-6">
    {{-- MOBILE (md:hidden): house-style header --}}
    <x-admin.mobile.header
        :title="__('downloads.admin.page_title')"
        :eyebrow="__('nav.bottom.home')"
        :eyebrow-href="route('admin.dashboard')" />

    <x-admin.mobile.fab :href="route('admin.downloads.create')" icon="plus" :label="__('downloads.admin.actions.create')" class="md:hidden" />

    <div class="hidden md:flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-2xl font-bold text-text">{{ __('downloads.admin.page_title') }}</h1>
            <p class="mt-1 text-sm text-text-muted">{{ __('downloads.admin.page_subtitle') }}</p>
        </div>
        <a href="{{ route('admin.downloads.create') }}"
           class="inline-flex items-center gap-2 bg-brand-primary px-5 py-2.5 text-sm font-medium text-white transition hover:bg-brand-primary-hover"
           wire:navigate>
            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
            </svg>
            {{ __('downloads.admin.actions.create') }}
        </a>
    </div>

    <livewire:admin.downloads.download-table />
</div>
