<div class="mx-auto max-w-4xl space-y-8">
    {{-- MOBILE (md:hidden): house style detail header --}}
    <x-admin.mobile.header :title="$module->name"
                           :eyebrow="__('Back to App Store')"
                           :eyebrow-href="route('admin.app-store')">
        <p class="-mt-2 text-sm text-text-muted">{{ $module->category }} &middot; v{{ $module->version }}</p>
    </x-admin.mobile.header>

    {{-- Back link --}}
    <a href="{{ route('admin.app-store') }}" class="hidden md:inline-flex items-center gap-1.5 text-sm text-text-muted transition hover:text-text">
        <i aria-hidden="true" class="ph ph-arrow-left text-base"></i>
        {{ __('Back to App Store') }}
    </a>

    {{-- Header Card --}}
    <div class="overflow-hidden rounded-xl border border-border bg-white shadow-sm">
        <div class="flex flex-col gap-6 p-6 sm:flex-row sm:items-start sm:justify-between">
            <div class="flex items-start gap-5">
                <div class="flex h-16 w-16 flex-shrink-0 items-center justify-center rounded-2xl" style="background-color: {{ $module->color ?? '#6366f1' }}15;">
                    <i aria-hidden="true" class="ph-fill {{ $module->icon ?? 'ph-puzzle-piece' }} text-3xl" style="color: {{ $module->color ?? '#6366f1' }};"></i>
                </div>
                <div class="space-y-1.5">
                    <h1 class="text-xl font-semibold text-text">{{ $module->name }}</h1>
                    <p class="text-sm text-text-muted">{{ $module->description }}</p>
                    <div class="flex flex-wrap items-center gap-2 pt-1">
                        <span class="inline-flex items-center gap-1 rounded-full bg-surface px-2.5 py-0.5 text-[11px] font-medium text-text-muted">
                            <i aria-hidden="true" class="ph ph-tag text-xs"></i>
                            {{ $module->category }}
                        </span>
                        <span class="inline-flex items-center gap-1 rounded-full bg-surface px-2.5 py-0.5 text-[11px] font-medium text-text-muted">
                            <i aria-hidden="true" class="ph ph-git-branch text-xs"></i>
                            v{{ $module->version }}
                        </span>
                        @if ($installed)
                            <span class="inline-flex items-center gap-1 rounded-full bg-status-success/10 px-2.5 py-0.5 text-[11px] font-semibold text-status-success">
                                <i aria-hidden="true" class="ph ph-check-circle text-xs"></i>
                                {{ __('Installed') }}
                            </span>
                        @else
                            <span class="inline-flex items-center gap-1 rounded-full bg-surface px-2.5 py-0.5 text-[11px] font-medium text-text-muted">
                                {{ __('Not installed') }}
                            </span>
                        @endif
                    </div>
                </div>
            </div>
            <div class="flex-shrink-0">
                @if ($installed)
                    <button
                        type="button"
                        wire:click="confirmToggle('uninstall')"
                        class="inline-flex items-center gap-2 rounded-lg border border-status-danger/30 bg-status-danger/5 px-5 py-2.5 text-sm font-medium text-status-danger transition hover:bg-status-danger/10"
                    >
                        <i aria-hidden="true" class="ph ph-trash"></i>
                        {{ __('Uninstall') }}
                    </button>
                @else
                    <button
                        type="button"
                        wire:click="confirmToggle('install')"
                        class="inline-flex items-center gap-2 rounded-lg bg-brand-primary px-5 py-2.5 text-sm font-medium text-white transition hover:bg-brand-primary-hover"
                    >
                        <i aria-hidden="true" class="ph ph-download-simple"></i>
                        {{ __('Install') }}
                    </button>
                @endif
            </div>
        </div>
    </div>

    {{-- Screenshot Placeholder --}}
    <div class="overflow-hidden rounded-xl border border-border bg-white shadow-sm">
        <div class="border-b border-border px-6 py-4">
            <h2 class="text-sm font-semibold text-text">{{ __('Screenshots') }}</h2>
        </div>
        <div class="grid grid-cols-1 gap-4 p-6 sm:grid-cols-2">
            <div class="flex aspect-video items-center justify-center rounded-lg border-2 border-dashed border-border bg-surface/50">
                <div class="text-center">
                    <i aria-hidden="true" class="ph ph-image text-3xl text-text-muted/40"></i>
                    <p class="mt-1 text-xs text-text-muted/60">{{ __('Screenshot preview') }}</p>
                </div>
            </div>
            <div class="flex aspect-video items-center justify-center rounded-lg border-2 border-dashed border-border bg-surface/50">
                <div class="text-center">
                    <i aria-hidden="true" class="ph ph-image text-3xl text-text-muted/40"></i>
                    <p class="mt-1 text-xs text-text-muted/60">{{ __('Screenshot preview') }}</p>
                </div>
            </div>
        </div>
    </div>

    {{-- Details --}}
    <div class="overflow-hidden rounded-xl border border-border bg-white shadow-sm">
        <div class="border-b border-border px-6 py-4">
            <h2 class="text-sm font-semibold text-text">{{ __('Details') }}</h2>
        </div>
        <div class="divide-y divide-border/60">
            <div class="flex items-center justify-between px-6 py-3.5">
                <span class="text-sm text-text-muted">{{ __('Module') }}</span>
                <span class="text-sm font-medium text-text">{{ $module->name }}</span>
            </div>
            <div class="flex items-center justify-between px-6 py-3.5">
                <span class="text-sm text-text-muted">{{ __('Category') }}</span>
                <span class="inline-flex items-center gap-1.5 text-sm font-medium text-text">
                    <i aria-hidden="true" class="ph ph-tag text-xs text-text-muted"></i>
                    {{ $module->category }}
                </span>
            </div>
            <div class="flex items-center justify-between px-6 py-3.5">
                <span class="text-sm text-text-muted">{{ __('Version') }}</span>
                <span class="text-sm font-medium text-text">v{{ $module->version }}</span>
            </div>
            <div class="flex items-center justify-between px-6 py-3.5">
                <span class="text-sm text-text-muted">{{ __('Status') }}</span>
                @if ($installed)
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-status-success/10 px-2.5 py-0.5 text-xs font-semibold text-status-success">
                        <span class="h-1.5 w-1.5 rounded-full bg-status-success"></span>
                        {{ __('Installed') }}
                    </span>
                @else
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-surface px-2.5 py-0.5 text-xs font-semibold text-text-muted">
                        <span class="h-1.5 w-1.5 rounded-full bg-text-muted/40"></span>
                        {{ __('Not installed') }}
                    </span>
                @endif
            </div>
            <div class="flex items-center justify-between px-6 py-3.5">
                <span class="text-sm text-text-muted">{{ __('Developer') }}</span>
                <span class="text-sm font-medium text-text">Fewa Technologies</span>
            </div>
        </div>
    </div>

    {{-- Description --}}
    <div class="overflow-hidden rounded-xl border border-border bg-white shadow-sm">
        <div class="border-b border-border px-6 py-4">
            <h2 class="text-sm font-semibold text-text">{{ __('About this module') }}</h2>
        </div>
        <div class="px-6 py-5">
            <p class="text-sm leading-relaxed text-text-muted">
                {{ $module->description }}
            </p>
        </div>
    </div>

    {{-- Confirm Modal --}}
    @if ($showConfirm)
        @php $isUninstall = $confirmAction === 'uninstall'; @endphp
        <div class="fixed inset-0 z-[9999] flex items-center justify-center" @keydown.escape.window="$wire.cancelToggle()">
            <div class="fixed inset-0 bg-black/50 backdrop-blur-sm" wire:click="cancelToggle"></div>
            <div class="relative z-10 w-full max-w-md rounded-xl border border-border bg-white p-6 shadow-2xl">
                <div class="flex justify-center">
                    <div class="flex h-14 w-14 items-center justify-center rounded-2xl {{ $isUninstall ? 'bg-status-danger/10' : 'bg-brand-primary/10' }}">
                        <i aria-hidden="true" class="ph {{ $isUninstall ? 'ph-trash' : 'ph-download-simple' }} text-2xl {{ $isUninstall ? 'text-status-danger' : 'text-brand-primary' }}"></i>
                    </div>
                </div>
                <div class="mt-4 text-center">
                    <h3 class="text-base font-semibold text-text">
                        {{ $isUninstall ? __('Uninstall module') : __('Install module') }}
                    </h3>
                    <p class="mt-2 text-sm text-text-muted">
                        @if ($isUninstall)
                            {{ __('Are you sure you want to uninstall') }} <span class="font-semibold text-text">{{ $module->name }}</span>?
                            {{ __('This will hide it from the sidebar, website, and mobile app.') }}
                        @else
                            {{ __('Install') }} <span class="font-semibold text-text">{{ $module->name }}</span>?
                            {{ __('This will enable it across the admin panel, website, and mobile app.') }}
                        @endif
                    </p>
                </div>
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
