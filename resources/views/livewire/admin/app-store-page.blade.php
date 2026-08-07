<div class="space-y-8">
    {{-- MOBILE (md:hidden): house style header --}}
    <x-admin.mobile.header :title="__('App Store')" :eyebrow="__('nav.bottom.home')" :eyebrow-href="route('admin.dashboard')" />

    {{-- Header --}}
    <div class="hidden md:flex items-center justify-between">
        <div class="flex items-center gap-3">
            <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-brand-primary/10">
                <i aria-hidden="true" class="ph ph-storefront text-xl text-brand-primary"></i>
            </div>
            <div>
                <h2 class="text-xl font-semibold text-text">{{ __('App Store') }}</h2>
                <p class="text-sm text-text-muted">{{ __('Install and manage modules for your organization') }}</p>
            </div>
        </div>
        <div class="flex items-center gap-2 text-sm text-text-muted">
            <span class="inline-flex items-center gap-1.5 rounded-full bg-status-success/10 px-3 py-1 text-xs font-medium text-status-success">
                <span class="h-1.5 w-1.5 rounded-full bg-status-success"></span>
                {{ collect($modules)->where('installed', true)->count() }} {{ __('installed') }}
            </span>
            <span class="inline-flex items-center gap-1.5 rounded-full bg-surface px-3 py-1 text-xs font-medium text-text-muted">
                {{ count($modules) }} {{ __('total') }}
            </span>
        </div>
    </div>

    {{-- Module Grid --}}
    <div class="grid grid-cols-2 gap-5 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5">
        @foreach ($modules as $row)
            @php $module = $row['module']; @endphp
            <div class="group relative flex aspect-square flex-col overflow-hidden rounded-xl border border-border bg-white shadow-sm transition hover:shadow-md hover:border-border/80" wire:key="module-{{ $row['key'] }}">
                {{-- Icon area --}}
                <div class="flex flex-1 items-center justify-center">
                    <div class="flex h-20 w-20 items-center justify-center rounded-2xl" style="background-color: {{ $row['color'] ?? '#6366f1' }}15;">
                        <i aria-hidden="true" class="ph-fill {{ $row['icon'] ?? 'ph-puzzle-piece' }}" style="color: {{ $row['color'] ?? '#6366f1' }}; font-size: 40px;"></i>
                    </div>
                </div>

                {{-- Bottom section --}}
                <div class="w-full border-t border-border/60 px-4 py-3 space-y-2.5">
                    <div>
                        <h3 class="text-sm font-semibold text-text truncate">{{ $row['name'] }}</h3>
                        <p class="mt-0.5 line-clamp-2 text-[11px] leading-relaxed text-text-muted">{{ $row['description'] }}</p>
                    </div>
                    <div class="flex items-center gap-2">
                        @if ($row['installed'])
                            <button
                                type="button"
                                wire:click="confirmToggle('{{ $row['key'] }}', 'uninstall')"
                                class="inline-flex flex-1 items-center justify-center gap-1.5 rounded-lg border border-status-danger/30 bg-status-danger/5 px-3 py-1.5 text-xs font-medium text-status-danger transition hover:bg-status-danger/10"
                            >
                                <i aria-hidden="true" class="ph ph-trash text-sm"></i>
                                {{ __('Uninstall') }}
                            </button>
                        @else
                            <button
                                type="button"
                                wire:click="confirmToggle('{{ $row['key'] }}', 'install')"
                                class="inline-flex flex-1 items-center justify-center gap-1.5 rounded-lg bg-brand-primary px-3 py-1.5 text-xs font-medium text-white transition hover:bg-brand-primary-hover"
                            >
                                <i aria-hidden="true" class="ph ph-download-simple text-sm"></i>
                                {{ __('Install') }}
                            </button>
                        @endif
                        <a
                            href="{{ route('admin.app-store.detail', $row['key']) }}"
                            class="inline-flex items-center justify-center rounded-lg border border-border px-2.5 py-1.5 text-xs text-text-muted transition hover:bg-surface hover:text-text"
                        >
                            <i aria-hidden="true" class="ph ph-info text-sm"></i>
                        </a>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    {{-- Warning --}}
    <div class="rounded-xl border border-status-warning/30 bg-status-warning/10 p-4">
        <div class="flex items-start gap-3">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="mt-0.5 h-5 w-5 flex-shrink-0 text-status-warning">
                <path fill-rule="evenodd" d="M8.485 2.495c.673-1.167 2.357-1.167 3.03 0l6.28 10.875c.673 1.167-.17 2.625-1.516 2.625H3.72c-1.347 0-2.189-1.458-1.515-2.625L8.485 2.495ZM10 6a.75.75 0 0 1 .75.75v3.5a.75.75 0 0 1-1.5 0v-3.5A.75.75 0 0 1 10 6Zm0 9a1 1 0 1 0 0-2 1 1 0 0 0 0 2Z" clip-rule="evenodd" />
            </svg>
            <p class="text-sm text-status-warning">{{ __('Installing or uninstalling modules immediately changes what is visible across the admin panel, public website, and mobile app.') }}</p>
        </div>
    </div>

    {{-- Confirm Modal --}}
    @if ($confirmingModule)
        @php
            $confirmRow = collect($modules)->firstWhere('key', $confirmingModule);
            $isUninstall = $confirmAction === 'uninstall';
        @endphp
        <div class="fixed inset-0 z-[9999] flex items-center justify-center" @keydown.escape.window="$wire.cancelToggle()">
            <div class="fixed inset-0 bg-black/50 backdrop-blur-sm" wire:click="cancelToggle"></div>
            <div class="relative z-10 w-full max-w-md rounded-xl border border-border bg-white p-6 shadow-2xl">
                {{-- Icon --}}
                <div class="flex justify-center">
                    <div class="flex h-14 w-14 items-center justify-center rounded-2xl {{ $isUninstall ? 'bg-status-danger/10' : 'bg-brand-primary/10' }}">
                        <i aria-hidden="true" class="ph {{ $isUninstall ? 'ph-trash' : 'ph-download-simple' }} text-2xl {{ $isUninstall ? 'text-status-danger' : 'text-brand-primary' }}"></i>
                    </div>
                </div>

                {{-- Content --}}
                <div class="mt-4 text-center">
                    <h3 class="text-base font-semibold text-text">
                        {{ $isUninstall ? __('Uninstall module') : __('Install module') }}
                    </h3>
                    <p class="mt-2 text-sm text-text-muted">
                        @if ($isUninstall)
                            {{ __('Are you sure you want to uninstall') }} <span class="font-semibold text-text">{{ $confirmRow['name'] ?? '' }}</span>?
                            {{ __('This will hide it from the sidebar, website, and mobile app.') }}
                        @else
                            {{ __('Install') }} <span class="font-semibold text-text">{{ $confirmRow['name'] ?? '' }}</span>?
                            {{ __('This will enable it across the admin panel, website, and mobile app.') }}
                        @endif
                    </p>
                </div>

                {{-- Actions --}}
                <div class="mt-6 flex items-center gap-3">
                    <button
                        type="button"
                        wire:click="cancelToggle"
                        class="flex-1 rounded-lg border border-border px-4 py-2.5 text-sm font-medium text-text-muted transition hover:bg-surface"
                    >
                        {{ __('Cancel') }}
                    </button>
                    <button
                        type="button"
                        wire:click="toggle"
                        wire:loading.attr="disabled"
                        class="flex-1 rounded-lg px-4 py-2.5 text-sm font-medium text-white transition {{ $isUninstall ? 'bg-status-danger hover:bg-status-danger/90' : 'bg-brand-primary hover:bg-brand-primary-hover' }}"
                    >
                        <span wire:loading.remove wire:target="toggle">
                            {{ $isUninstall ? __('Uninstall') : __('Install') }}
                        </span>
                        <span wire:loading wire:target="toggle">
                            {{ $isUninstall ? __('Uninstalling...') : __('Installing...') }}
                        </span>
                    </button>
                </div>
            </div>
        </div>
    @endif
</div>
