<div class="space-y-6">
    {{-- MOBILE (md:hidden): house style --}}
    <div class="md:hidden">
        <x-admin.mobile.header
            :title="__('services.hub_title')"
            :eyebrow="__('nav.bottom.home')"
            :eyebrow-href="route('admin.dashboard')" />

        <x-admin.mobile.list>
            {{-- Services card --}}
            <x-admin.mobile.list-row
                :href="route('admin.services.manage')"
                :title="__('services.services')"
                :subtitle="trans_choice('services.hub_count_services', $servicesCount, ['count' => $servicesCount])"
                :status="'info'"
                :status-label="trans_choice('services.hub_count_services', $servicesCount, ['count' => $servicesCount])">
                <i class="ph ph-list text-text-muted text-base"></i>
            </x-admin.mobile.list-row>

            {{-- Categories card --}}
            @if ($canManageCategories)
                <x-admin.mobile.list-row
                    :href="route('admin.services.categories')"
                    :title="__('services.categories')"
                    :subtitle="trans_choice('services.hub_count_categories', $categoriesCount, ['count' => $categoriesCount])"
                    :status="'info'"
                    :status-label="trans_choice('services.hub_count_categories', $categoriesCount, ['count' => $categoriesCount])">
                    <i class="ph ph-squares-four text-text-muted text-base"></i>
                </x-admin.mobile.list-row>
            @else
                <x-admin.mobile.list-row
                    :title="__('services.categories')"
                    :subtitle="trans_choice('services.hub_count_categories', $categoriesCount, ['count' => $categoriesCount])"
                    :status="'muted'"
                    :status-label="__('No access')"
                    :chevron="false">
                </x-admin.mobile.list-row>
            @endif

            {{-- Custom Fields card --}}
            @if ($canManageFields)
                <x-admin.mobile.list-row
                    :href="route('admin.services.fields')"
                    :title="__('services.custom_fields')"
                    :subtitle="trans_choice('services.hub_count_fields', $fieldsCount, ['count' => $fieldsCount])"
                    :status="'info'"
                    :status-label="trans_choice('services.hub_count_fields', $fieldsCount, ['count' => $fieldsCount])">
                    <i class="ph ph-sliders text-text-muted text-base"></i>
                </x-admin.mobile.list-row>
            @else
                <x-admin.mobile.list-row
                    :title="__('services.custom_fields')"
                    :subtitle="trans_choice('services.hub_count_fields', $fieldsCount, ['count' => $fieldsCount])"
                    :status="'muted'"
                    :status-label="__('No access')"
                    :chevron="false">
                </x-admin.mobile.list-row>
            @endif
        </x-admin.mobile.list>
    </div>

    {{-- DESKTOP (md+): original hub header + 3-card grid --}}
    <div class="hidden md:block">
        <h1 class="text-xl font-semibold text-text">{{ __('services.hub_title') }}</h1>
        <p class="mt-1 text-sm text-text-muted">{{ __('services.hub_subtitle') }}</p>
    </div>

    {{-- 3-card hub --}}
    <div class="hidden md:grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">

        {{-- Card 1: Services (the list) — reachable by any services.view holder --}}
        <a href="{{ route('admin.services.manage') }}"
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
            <h2 class="mt-4 text-base font-semibold text-text">{{ __('services.services') }}</h2>
            <p class="mt-1 text-sm text-text-muted">{{ __('services.hub_services_desc') }}</p>
            <p class="mt-4 text-sm font-medium text-brand-primary">{{ trans_choice('services.hub_count_services', $servicesCount, ['count' => $servicesCount]) }}</p>
        </a>

        {{-- Card 2: Categories --}}
        @if ($canManageCategories)
            <a href="{{ route('admin.services.categories') }}"
               class="group flex flex-col border border-border bg-surface p-5 transition-colors hover:border-brand-primary">
                <div class="flex items-start justify-between">
                    <span class="inline-flex h-10 w-10 items-center justify-center bg-brand-primary/10 text-brand-primary">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6A2.25 2.25 0 016 3.75h2.25A2.25 2.25 0 0110.5 6v2.25a2.25 2.25 0 01-2.25 2.25H6a2.25 2.25 0 01-2.25-2.25V6zM3.75 15.75A2.25 2.25 0 016 13.5h2.25a2.25 2.25 0 012.25 2.25V18a2.25 2.25 0 01-2.25 2.25H6A2.25 2.25 0 013.75 18v-2.25zM13.5 6a2.25 2.25 0 012.25-2.25H18A2.25 2.25 0 0120.25 6v2.25A2.25 2.25 0 0118 10.5h-2.25a2.25 2.25 0 01-2.25-2.25V6zM13.5 15.75a2.25 2.25 0 012.25-2.25H18a2.25 2.25 0 012.25 2.25V18A2.25 2.25 0 0118 20.25h-2.25A2.25 2.25 0 0113.5 18v-2.25z"/>
                        </svg>
                    </span>
                    <svg class="h-5 w-5 text-text-muted transition-transform group-hover:translate-x-0.5 group-hover:text-brand-primary" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M13 7l5 5m0 0l-5 5m5-5H6"/>
                    </svg>
                </div>
                <h2 class="mt-4 text-base font-semibold text-text">{{ __('services.categories') }}</h2>
                <p class="mt-1 text-sm text-text-muted">{{ __('services.hub_categories_desc') }}</p>
                <p class="mt-4 text-sm font-medium text-brand-primary">{{ trans_choice('services.hub_count_categories', $categoriesCount, ['count' => $categoriesCount]) }}</p>
            </a>
        @else
            <div class="flex flex-col border border-border bg-surface p-5 opacity-60">
                <span class="inline-flex h-10 w-10 items-center justify-center bg-border/40 text-text-muted">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6A2.25 2.25 0 016 3.75h2.25A2.25 2.25 0 0110.5 6v2.25a2.25 2.25 0 01-2.25 2.25H6a2.25 2.25 0 01-2.25-2.25V6zM3.75 15.75A2.25 2.25 0 016 13.5h2.25a2.25 2.25 0 012.25 2.25V18a2.25 2.25 0 01-2.25 2.25H6A2.25 2.25 0 013.75 18v-2.25zM13.5 6a2.25 2.25 0 012.25-2.25H18A2.25 2.25 0 0120.25 6v2.25A2.25 2.25 0 0118 10.5h-2.25a2.25 2.25 0 01-2.25-2.25V6zM13.5 15.75a2.25 2.25 0 012.25-2.25H18a2.25 2.25 0 012.25 2.25V18A2.25 2.25 0 0118 20.25h-2.25A2.25 2.25 0 0113.5 18v-2.25z"/>
                    </svg>
                </span>
                <h2 class="mt-4 text-base font-semibold text-text">{{ __('services.categories') }}</h2>
                <p class="mt-1 text-sm text-text-muted">{{ __('services.hub_categories_desc') }}</p>
                <p class="mt-4 text-sm font-medium text-text-muted">{{ trans_choice('services.hub_count_categories', $categoriesCount, ['count' => $categoriesCount]) }}</p>
            </div>
        @endif

        {{-- Card 3: Custom Fields --}}
        @if ($canManageFields)
            <a href="{{ route('admin.services.fields') }}"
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
                <h2 class="mt-4 text-base font-semibold text-text">{{ __('services.custom_fields') }}</h2>
                <p class="mt-1 text-sm text-text-muted">{{ __('services.hub_fields_desc') }}</p>
                <p class="mt-4 text-sm font-medium text-brand-primary">{{ trans_choice('services.hub_count_fields', $fieldsCount, ['count' => $fieldsCount]) }}</p>
            </a>
        @else
            <div class="flex flex-col border border-border bg-surface p-5 opacity-60">
                <span class="inline-flex h-10 w-10 items-center justify-center bg-border/40 text-text-muted">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 6h9.75M10.5 6a1.5 1.5 0 11-3 0m3 0a1.5 1.5 0 10-3 0M3.75 6H7.5m3 12h9.75m-9.75 0a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m-3.75 0H7.5m9-6h3.75m-3.75 0a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m-9.75 0h9.75"/>
                    </svg>
                </span>
                <h2 class="mt-4 text-base font-semibold text-text">{{ __('services.custom_fields') }}</h2>
                <p class="mt-1 text-sm text-text-muted">{{ __('services.hub_fields_desc') }}</p>
                <p class="mt-4 text-sm font-medium text-text-muted">{{ trans_choice('services.hub_count_fields', $fieldsCount, ['count' => $fieldsCount]) }}</p>
            </div>
        @endif
    </div>
</div>
