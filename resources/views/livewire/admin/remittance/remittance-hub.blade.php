<div class="space-y-6">
    {{-- MOBILE (md:hidden): house style --}}
    <div class="md:hidden">
        <x-admin.mobile.header
            :title="__('remittance.hub_title')"
            :eyebrow="__('nav.bottom.home')"
            :eyebrow-href="route('admin.dashboard')" />

        <x-admin.mobile.list>
            {{-- Providers card --}}
            @if ($canManageEntries)
                <x-admin.mobile.list-row
                    :href="route('admin.remittance.entries')"
                    :title="__('remittance.providers')"
                    :subtitle="trans_choice('remittance.hub_count_entries', $entriesCount, ['count' => $entriesCount])"
                    :status="'info'"
                    :status-label="trans_choice('remittance.hub_count_entries', $entriesCount, ['count' => $entriesCount])">
                    <i class="ph ph-list text-text-muted text-base"></i>
                </x-admin.mobile.list-row>
            @else
                <x-admin.mobile.list-row
                    :title="__('remittance.providers')"
                    :subtitle="trans_choice('remittance.hub_count_entries', $entriesCount, ['count' => $entriesCount])"
                    :status="'muted'"
                    :status-label="__('No access')"
                    :chevron="false" />
            @endif

            {{-- Page Content card --}}
            @if ($canManageEntries)
                <x-admin.mobile.list-row
                    :href="route('admin.remittance.page')"
                    :title="__('remittance.page_content')"
                    :subtitle="__('remittance.hub_page_desc')"
                    :status="'info'"
                    :status-label="__('remittance.page_content')">
                    <i class="ph ph-article text-text-muted text-base"></i>
                </x-admin.mobile.list-row>
            @else
                <x-admin.mobile.list-row
                    :title="__('remittance.page_content')"
                    :subtitle="__('remittance.hub_page_desc')"
                    :status="'muted'"
                    :status-label="__('No access')"
                    :chevron="false" />
            @endif

            {{-- Custom Fields card --}}
            @if ($canManageFields)
                <x-admin.mobile.list-row
                    :href="route('admin.remittance.fields')"
                    :title="__('remittance.custom_fields')"
                    :subtitle="trans_choice('remittance.hub_count_fields', $fieldsCount, ['count' => $fieldsCount])"
                    :status="'info'"
                    :status-label="trans_choice('remittance.hub_count_fields', $fieldsCount, ['count' => $fieldsCount])">
                    <i class="ph ph-sliders text-text-muted text-base"></i>
                </x-admin.mobile.list-row>
            @else
                <x-admin.mobile.list-row
                    :title="__('remittance.custom_fields')"
                    :subtitle="trans_choice('remittance.hub_count_fields', $fieldsCount, ['count' => $fieldsCount])"
                    :status="'muted'"
                    :status-label="__('No access')"
                    :chevron="false" />
            @endif
        </x-admin.mobile.list>
    </div>

    {{-- DESKTOP (md+): hub header + 3-card grid --}}
    <div class="hidden md:block">
        <h1 class="text-xl font-semibold text-text">{{ __('remittance.hub_title') }}</h1>
        <p class="mt-1 text-sm text-text-muted">{{ __('remittance.hub_subtitle') }}</p>
    </div>

    <div class="hidden md:grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">

        {{-- Card 1: Providers (the list) --}}
        @if ($canManageEntries)
            <a href="{{ route('admin.remittance.entries') }}"
               class="group flex flex-col border border-border bg-surface p-5 transition-colors hover:border-brand-primary">
                <div class="flex items-start justify-between">
                    <span class="inline-flex h-10 w-10 items-center justify-center bg-brand-primary/10 text-brand-primary">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5"/>
                        </svg>
                    </span>
                    <svg class="h-5 w-5 text-text-muted transition-transform group-hover:translate-x-0.5 group-hover:text-brand-primary" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M13 7l5 5m0 0l-5 5m5-5H6"/>
                    </svg>
                </div>
                <h2 class="mt-4 text-base font-semibold text-text">{{ __('remittance.providers') }}</h2>
                <p class="mt-1 text-sm text-text-muted">{{ __('remittance.hub_entries_desc') }}</p>
                <p class="mt-4 text-sm font-medium text-brand-primary">{{ trans_choice('remittance.hub_count_entries', $entriesCount, ['count' => $entriesCount]) }}</p>
            </a>
        @else
            <div class="flex flex-col border border-border bg-surface p-5 opacity-60">
                <span class="inline-flex h-10 w-10 items-center justify-center bg-border/40 text-text-muted">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5"/>
                    </svg>
                </span>
                <h2 class="mt-4 text-base font-semibold text-text">{{ __('remittance.providers') }}</h2>
                <p class="mt-1 text-sm text-text-muted">{{ __('remittance.hub_entries_desc') }}</p>
                <p class="mt-4 text-sm font-medium text-text-muted">{{ trans_choice('remittance.hub_count_entries', $entriesCount, ['count' => $entriesCount]) }}</p>
            </div>
        @endif

        {{-- Card 2: Page Content --}}
        @if ($canManageEntries)
            <a href="{{ route('admin.remittance.page') }}"
               class="group flex flex-col border border-border bg-surface p-5 transition-colors hover:border-brand-primary">
                <div class="flex items-start justify-between">
                    <span class="inline-flex h-10 w-10 items-center justify-center bg-brand-primary/10 text-brand-primary">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m2.25 0H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9z"/>
                        </svg>
                    </span>
                    <svg class="h-5 w-5 text-text-muted transition-transform group-hover:translate-x-0.5 group-hover:text-brand-primary" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M13 7l5 5m0 0l-5 5m5-5H6"/>
                    </svg>
                </div>
                <h2 class="mt-4 text-base font-semibold text-text">{{ __('remittance.page_content') }}</h2>
                <p class="mt-1 text-sm text-text-muted">{{ __('remittance.hub_page_desc') }}</p>
            </a>
        @else
            <div class="flex flex-col border border-border bg-surface p-5 opacity-60">
                <span class="inline-flex h-10 w-10 items-center justify-center bg-border/40 text-text-muted">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25"/>
                    </svg>
                </span>
                <h2 class="mt-4 text-base font-semibold text-text">{{ __('remittance.page_content') }}</h2>
                <p class="mt-1 text-sm text-text-muted">{{ __('remittance.hub_page_desc') }}</p>
            </div>
        @endif

        {{-- Card 3: Custom Fields --}}
        @if ($canManageFields)
            <a href="{{ route('admin.remittance.fields') }}"
               class="group flex flex-col border border-border bg-surface p-5 transition-colors hover:border-brand-primary">
                <div class="flex items-start justify-between">
                    <span class="inline-flex h-10 w-10 items-center justify-center bg-brand-primary/10 text-brand-primary">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 6h9.75M10.5 6a1.5 1.5 0 11-3 0m3 0a1.5 1.5 0 10-3 0M3.75 6H7.5m3 12h9.75m-9.75 0a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m-3.75 0H7.5m9-6h3.75m-3.75 0a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m-9.75 0h9.75"/>
                        </svg>
                    </span>
                    <svg class="h-5 w-5 text-text-muted transition-transform group-hover:translate-x-0.5 group-hover:text-brand-primary" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M13 7l5 5m0 0l-5 5m5-5H6"/>
                    </svg>
                </div>
                <h2 class="mt-4 text-base font-semibold text-text">{{ __('remittance.custom_fields') }}</h2>
                <p class="mt-1 text-sm text-text-muted">{{ __('remittance.hub_fields_desc') }}</p>
                <p class="mt-4 text-sm font-medium text-brand-primary">{{ trans_choice('remittance.hub_count_fields', $fieldsCount, ['count' => $fieldsCount]) }}</p>
            </a>
        @else
            <div class="flex flex-col border border-border bg-surface p-5 opacity-60">
                <span class="inline-flex h-10 w-10 items-center justify-center bg-border/40 text-text-muted">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 6h9.75M10.5 6a1.5 1.5 0 11-3 0m3 0a1.5 1.5 0 10-3 0M3.75 6H7.5m3 12h9.75"/>
                    </svg>
                </span>
                <h2 class="mt-4 text-base font-semibold text-text">{{ __('remittance.custom_fields') }}</h2>
                <p class="mt-1 text-sm text-text-muted">{{ __('remittance.hub_fields_desc') }}</p>
                <p class="mt-4 text-sm font-medium text-text-muted">{{ trans_choice('remittance.hub_count_fields', $fieldsCount, ['count' => $fieldsCount]) }}</p>
            </div>
        @endif
    </div>
</div>
