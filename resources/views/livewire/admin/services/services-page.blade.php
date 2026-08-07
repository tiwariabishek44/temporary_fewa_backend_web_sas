<div class="space-y-4">
    {{-- MOBILE (md:hidden): house style --}}
    <div class="md:hidden">
        <x-admin.mobile.header
            :title="__('services.services')"
            :eyebrow="__('services.hub_title')"
            :eyebrow-href="route('admin.services.index')" />

        <div class="am-caption">{{ trans_choice(':count service|:count services', $services->total(), ['count' => $services->total()]) }}</div>

        @if ($services->isNotEmpty())
            <x-admin.mobile.list>
                @foreach ($services as $mService)
                    @php
                        $mIsNe = app()->getLocale() === 'ne';
                        $mTitle = $mService->displayTitle();
                        $mCat = $mService->category
                            ? (($mIsNe && $mService->category->name_ne) ? $mService->category->name_ne : $mService->category->name_en)
                            : null;
                        $mStatusVariant = $mService->is_active ? 'success' : 'muted';
                        $mStatusLabel = $mService->is_active ? __('services.yes') : __('services.no');
                    @endphp
                    @if (\App\Support\Permissions\PermissionHelper::adminCan(auth('admin')->user(), 'services.manage'))
                        <x-admin.mobile.list-row
                            :href="route('admin.services.edit', $mService->id)"
                            :title="$mTitle"
                            :subtitle="$mCat"
                            :status="$mStatusVariant"
                            :status-label="$mStatusLabel" />
                    @else
                        <x-admin.mobile.list-row
                            :title="$mTitle"
                            :subtitle="$mCat"
                            :status="$mStatusVariant"
                            :status-label="$mStatusLabel"
                            :chevron="false" />
                    @endif
                @endforeach
            </x-admin.mobile.list>
        @else
            <x-admin.mobile.list>
                <div class="am-empty">
                    <i aria-hidden="true" class="ph ph-list text-3xl"></i>
                    <p class="text-sm">{{ __('services.no_services') }}</p>
                </div>
            </x-admin.mobile.list>
        @endif
    </div>

    @if (\App\Support\Permissions\PermissionHelper::adminCan(auth('admin')->user(), 'services.manage'))
        <x-admin.mobile.fab :href="route('admin.services.create')" icon="plus" :label="__('services.add_service')" class="md:hidden" />
    @endif

    {{-- DESKTOP (md+): original header + table --}}

    {{-- Back to hub --}}
    <a href="{{ route('admin.services.index') }}"
       class="hidden md:inline-flex items-center gap-1 text-sm text-text-muted hover:text-brand-primary">
        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M11 17l-5-5m0 0l5-5m-5 5h12"/>
        </svg>
        {{ __('services.back_to_services') }}
    </a>

    {{-- Header --}}
    <div class="hidden md:flex items-center justify-between">
        <h1 class="text-xl font-semibold text-text">{{ __('services.services') }}</h1>
        @if (\App\Support\Permissions\PermissionHelper::adminCan(auth('admin')->user(), 'services.manage'))
            <a href="{{ route('admin.services.create') }}"
               class="bg-brand-primary px-4 py-1.5 text-sm text-white hover:bg-brand-primary/90">
                + {{ __('services.add_service') }}
            </a>
        @endif
    </div>

    {{-- Table --}}
    <div class="hidden md:block border border-border bg-surface">
        <table class="w-full text-sm text-text">
            <thead class="border-b border-border">
                <tr class="text-left">
                    <th class="px-6 py-2">{{ __('services.col_title') }}</th>
                    <th class="px-3 py-2">{{ __('services.col_category') }}</th>
                    <th class="px-3 py-2">{{ __('services.col_status') }}</th>
                    <th class="px-3 py-2"></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($services as $service)
                    <tr class="border-b border-border">
                        <td class="px-6 py-2">
                            {{ $service->displayTitle() }}
                            @if ($service->is_example)
                                <span class="ml-1 border border-border px-1 py-0.5 text-xs text-text-muted">[{{ __('services.example') }}]</span>
                            @endif
                        </td>
                        <td class="px-3 py-2 text-text-muted">
                            @php $isNe = app()->getLocale() === 'ne'; @endphp
                            {{ $service->category ? (($isNe && $service->category->name_ne) ? $service->category->name_ne : $service->category->name_en) : '—' }}
                        </td>
                        <td class="px-3 py-2">
                            {{ $service->is_active ? __('services.yes') : __('services.no') }}
                        </td>
                        <td class="px-3 py-2">
                            <div class="flex items-center gap-3">
                                @if (\App\Support\Permissions\PermissionHelper::adminCan(auth('admin')->user(), 'services.manage'))
                                    <a href="{{ route('admin.services.edit', $service->id) }}"
                                       class="text-xs text-text-muted hover:text-text">{{ __('services.edit') }}</a>
                                    <button wire:click="delete({{ $service->id }})"
                                            wire:confirm="{{ __('services.confirm_delete_service') }}"
                                            class="text-xs text-status-danger">{{ __('services.delete') }}</button>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="4" class="px-6 py-8 text-center text-text-muted">
                            {{ __('services.no_services') }}
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($services->hasPages())
        <div class="border-t border-border px-6 py-3">
            {{ $services->links() }}
        </div>
    @endif
</div>
