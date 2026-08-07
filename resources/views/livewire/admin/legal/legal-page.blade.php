@php
    $canManageLegal = \App\Support\Permissions\PermissionHelper::adminCan(auth('admin')->user(), 'legal.manage');
@endphp
<div class="space-y-4 md:space-y-6">
    {{-- MOBILE (md:hidden): house-style header + segmented tabs --}}
    <x-admin.mobile.header
        :title="$tab === 'categories' ? __('legal.admin.tabs.categories') : __('legal.admin.tabs.documents')"
        :eyebrow="__('nav.bottom.home')"
        :eyebrow-href="route('admin.dashboard')">
        <x-admin.mobile.segmented>
            <button type="button" wire:click="switchTab('documents')" @class(['am-seg__btn', 'am-seg__btn--active' => $tab === 'documents'])>{{ __('legal.admin.tabs.documents') }}</button>
            <button type="button" wire:click="switchTab('categories')" @class(['am-seg__btn', 'am-seg__btn--active' => $tab === 'categories'])>{{ __('legal.admin.tabs.categories') }}</button>
        </x-admin.mobile.segmented>
    </x-admin.mobile.header>

    @if ($canManageLegal)
        <x-admin.mobile.fab
            :href="$tab === 'categories' ? route('admin.legal.categories.create') : route('admin.legal.documents.create')"
            icon="plus"
            :label="$tab === 'categories' ? __('legal.admin.actions.create_category') : __('legal.admin.actions.create_document')"
            class="md:hidden" />
    @endif

    <div class="hidden md:flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-2xl font-bold text-text">{{ __('legal.admin.page_title') }}</h1>
            <p class="mt-1 text-sm text-text-muted">{{ __('legal.admin.page_subtitle') }}</p>
        </div>
        @if ($canManageLegal)
        <div class="flex flex-wrap gap-2">
            @if ($tab === 'documents')
                <a href="{{ route('admin.legal.documents.create') }}"
                   class="inline-flex items-center gap-2 bg-brand-primary px-5 py-2.5 text-sm font-medium text-white transition hover:bg-brand-primary-hover"
                   wire:navigate>
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
                    </svg>
                    {{ __('legal.admin.actions.create_document') }}
                </a>
            @else
                <a href="{{ route('admin.legal.categories.create') }}"
                   class="inline-flex items-center gap-2 bg-brand-primary px-5 py-2.5 text-sm font-medium text-white transition hover:bg-brand-primary-hover"
                   wire:navigate>
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
                    </svg>
                    {{ __('legal.admin.actions.create_category') }}
                </a>
            @endif
        </div>
        @endif
    </div>

    <nav class="hidden md:flex admin-tabs gap-2 border-b border-border text-sm">
        <button type="button" wire:click="switchTab('documents')" @class([
            'px-3 py-2 -mb-px border-b-2',
            'border-brand-primary text-brand-primary' => $tab === 'documents',
            'border-transparent text-text-muted hover:text-text' => $tab !== 'documents',
        ])>{{ __('legal.admin.tabs.documents') }}</button>
        <button type="button" wire:click="switchTab('categories')" @class([
            'px-3 py-2 -mb-px border-b-2',
            'border-brand-primary text-brand-primary' => $tab === 'categories',
            'border-transparent text-text-muted hover:text-text' => $tab !== 'categories',
        ])>{{ __('legal.admin.tabs.categories') }}</button>
    </nav>

    @if ($tab === 'documents')
        @livewire('admin.legal.legal-document-table')
    @else
        @livewire('admin.legal.legal-category-table')
    @endif
</div>
