<div class="space-y-6">
    <form wire:submit.prevent="save" class="space-y-6" enctype="multipart/form-data">
        {{-- Color palette + section layout are managed centrally by the platform operator (superadmin). --}}
        <section class="border border-border bg-surface p-6 space-y-1">
            <h2 class="text-lg font-semibold text-text">{{ __('settings.theme.sections.palette') }}</h2>
            <p class="text-sm text-text-muted">{{ __('settings.theme.help.palette_managed_centrally') }}</p>
        </section>

        {{-- Assets --}}
        <section class="border border-border bg-white p-6 shadow-sm space-y-4">
            <h2 class="text-lg font-semibold text-text">{{ __('settings.theme.sections.assets') }}</h2>
            <div class="grid gap-4 md:grid-cols-2">
                <div>
                    <x-image-cropper
                        name="logoPrimary"
                        :aspect-ratio="$logoAspect"
                        :preview="$logoPrimaryPath"
                        :label="__('settings.theme.fields.logo_primary')"
                        :help="__('settings.theme.help.logo_ratio')"
                        preview-class="h-12 object-contain"
                    />
                    @error('logoPrimary')
                        <p class="mt-1 text-xs text-status-danger">{{ $message }}</p>
                    @enderror
                </div>
                <div>
                    <x-image-cropper
                        name="favicon"
                        :aspect-ratio="1"
                        :max-width="73"
                        :max-height="73"
                        :preview="$faviconPath"
                        :label="__('settings.theme.fields.favicon')"
                        :help="__('settings.theme.help.favicon_requirements')"
                        preview-class="h-12 w-12 border border-border object-cover"
                    />
                    @error('favicon')
                        <p class="mt-1 text-xs text-status-danger">{{ $message }}</p>
                    @enderror
                </div>
            </div>
        </section>

        {{-- Preferences --}}
        <section class="border border-border bg-white p-6 shadow-sm space-y-4">
            <h2 class="text-lg font-semibold text-text">{{ __('settings.theme.sections.preferences') }}</h2>
            <div class="flex flex-wrap items-center gap-4">
                <label class="flex items-center gap-2 text-sm text-text">
                    <input type="radio" wire:model="iconStyle" value="outline" class="h-4 w-4 text-brand-primary focus:ring-brand-primary">
                    {{ __('settings.theme.fields.icon_outline') }}
                </label>
                <label class="flex items-center gap-2 text-sm text-text">
                    <input type="radio" wire:model="iconStyle" value="filled" class="h-4 w-4 text-brand-primary focus:ring-brand-primary">
                    {{ __('settings.theme.fields.icon_filled') }}
                </label>
            </div>
            @error('iconStyle')
                <p class="mt-1 text-xs text-status-danger">{{ $message }}</p>
            @enderror
        </section>

        {{-- Navigation & Marquee --}}
        <section class="border border-border bg-white p-6 shadow-sm space-y-6">
            <div>
                <h2 class="text-lg font-semibold text-text">{{ __('settings.theme.sections.navigation') }}</h2>
                <p class="text-sm text-text-muted">{{ __('settings.theme.help.navigation_hint') }}</p>
            </div>

            {{-- Navbar variant is managed centrally by the platform operator (superadmin). --}}
            <div class="border border-border bg-surface p-4 space-y-1">
                <p class="text-sm font-medium text-text">{{ __('settings.theme.fields.navbar_variant') }}</p>
                <p class="text-sm text-text-muted">{{ __('settings.theme.help.navbar_managed_centrally') }}</p>
                <p class="text-xs text-text-muted">
                    {{ __('settings.theme.variants.'.$navbarVariant) ?: ucfirst($navbarVariant) }}
                </p>
            </div>

            {{-- Marquee settings --}}
            <div class="space-y-4 border-t border-border pt-4">
                <p class="text-sm font-medium text-text">{{ __('settings.theme.fields.marquee') }}</p>

                <label class="flex items-center gap-2 text-sm text-text">
                    <input type="checkbox" wire:model.live="marqueeEnabled" value="1" class="h-4 w-4 border-border text-brand-primary focus:ring-brand-primary">
                    {{ __('settings.theme.fields.marquee_enabled') ?: 'Enable News/Notices marquee strip' }}
                </label>

                @if ($marqueeEnabled)
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label class="mb-1 block text-xs font-medium text-text-muted">
                                {{ __('settings.theme.fields.marquee_background') ?: 'Background colour' }}
                            </label>
                            <div class="flex items-center gap-2">
                                <input
                                    type="color"
                                    wire:model.lazy="marqueeBackgroundHex"
                                    class="h-8 w-10 cursor-pointer rounded border border-border bg-white p-0.5"
                                >
                                <input
                                    type="text"
                                    wire:model.lazy="marqueeBackgroundHex"
                                    placeholder="#C8102E"
                                    class="block flex-1 border border-border bg-white px-3 py-1.5 text-sm text-text focus:border-brand-primary focus:outline-none focus:ring-0"
                                >
                            </div>
                            @error('marqueeBackgroundHex')
                                <p class="mt-1 text-xs text-status-danger">{{ $message }}</p>
                            @enderror
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-medium text-text-muted">
                                {{ __('settings.theme.fields.marquee_text') ?: 'Text colour' }}
                            </label>
                            <div class="flex items-center gap-2">
                                <input
                                    type="color"
                                    wire:model.lazy="marqueeTextHex"
                                    class="h-8 w-10 cursor-pointer rounded border border-border bg-white p-0.5"
                                >
                                <input
                                    type="text"
                                    wire:model.lazy="marqueeTextHex"
                                    placeholder="#FFFFFF"
                                    class="block flex-1 border border-border bg-white px-3 py-1.5 text-sm text-text focus:border-brand-primary focus:outline-none focus:ring-0"
                                >
                            </div>
                            @error('marqueeTextHex')
                                <p class="mt-1 text-xs text-status-danger">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>
                @endif
            </div>
        </section>

        <div class="flex justify-end">
            <button type="submit" class="btn-primary" wire:loading.attr="disabled" wire:loading.class="opacity-75 cursor-wait">{{ __('settings.theme.actions.save') }}</button>
        </div>
    </form>
</div>
