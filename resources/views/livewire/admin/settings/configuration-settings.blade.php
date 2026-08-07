<div class="space-y-6">
    <form wire:submit.prevent="save" class="space-y-6">
        <section class="border border-border bg-white p-6 shadow-sm space-y-4">
            <h3 class="text-sm font-semibold uppercase tracking-wide text-text-muted">
                {{ __('settings.configuration.sections.language') }}
            </h3>
            <p class="text-xs text-text-muted">
                {{ __('settings.configuration.help.language_hint') }}
            </p>

            <div class="grid gap-4 md:grid-cols-2">
                <div class="space-y-2">
                    <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">
                        {{ __('settings.configuration.fields.default_locale_web') }}
                    </label>
                    <x-admin.select wire:model="defaultLocaleWeb"
                        class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        @foreach(\App\Support\Settings\Settings::supportedLocales() as $locale)
                            <option value="{{ $locale }}">
                                {{ $locale === 'en' ? 'English' : ($locale === 'ne' ? 'नेपाली (Nepali)' : strtoupper($locale)) }}
                            </option>
                        @endforeach
                    </x-admin.select>
                    <p class="text-xs text-text-muted">
                        {{ __('settings.configuration.help.default_locale_web') }}
                    </p>
                    @error('defaultLocaleWeb')
                        <p class="text-xs text-status-danger">{{ $message }}</p>
                    @enderror
                </div>

                <div class="space-y-2">
                    <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">
                        {{ __('settings.configuration.fields.default_locale_app') }}
                    </label>
                    <x-admin.select wire:model="defaultLocaleApp"
                        class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        @foreach(\App\Support\Settings\Settings::supportedLocales() as $locale)
                            <option value="{{ $locale }}">
                                {{ $locale === 'en' ? 'English' : ($locale === 'ne' ? 'नेपाली (Nepali)' : strtoupper($locale)) }}
                            </option>
                        @endforeach
                    </x-admin.select>
                    <p class="text-xs text-text-muted">
                        {{ __('settings.configuration.help.default_locale_app') }}
                    </p>
                    @error('defaultLocaleApp')
                        <p class="text-xs text-status-danger">{{ $message }}</p>
                    @enderror
                </div>
            </div>
        </section>

        <section class="border border-border bg-white p-6 shadow-sm space-y-4">
            <h3 class="text-sm font-semibold uppercase tracking-wide text-text-muted">
                {{ __('settings.configuration.sections.login_mode') }}
            </h3>
            <p class="text-xs text-text-muted">
                {{ __('settings.configuration.help.login_mode_hint') }}
            </p>

            <div class="space-y-2">
                @foreach(['email_password', 'phone_password', 'phone_otp'] as $mode)
                    <label class="flex items-start gap-3">
                        <input type="radio" wire:model="authLoginMode" value="{{ $mode }}"
                            class="mt-0.5 h-4 w-4 border-border text-brand-primary focus:ring-brand-primary/40">
                        <span class="text-sm text-text">{{ __('settings.configuration.login_mode.'.$mode) }}</span>
                    </label>
                @endforeach
                @error('authLoginMode')
                    <p class="text-xs text-status-danger">{{ $message }}</p>
                @enderror
                @if($this->authLoginMode === 'phone_otp' && ! $this->phoneOtpReady)
                    <p class="text-xs text-status-warning">{{ __('settings.configuration.validation.phone_otp_requires_sms') }}</p>
                @endif
            </div>
        </section>

        <section class="border border-border bg-white p-6 shadow-sm space-y-4">
            <h3 class="text-sm font-semibold uppercase tracking-wide text-text-muted">
                {{ __('settings.configuration.sections.removal') }}
            </h3>
            <p class="text-xs text-text-muted">
                {{ __('settings.configuration.help.removal_hint') }}
            </p>

            <label class="flex items-start gap-3">
                <input type="checkbox" wire:model="removalRequestsEnabled"
                    class="mt-0.5 h-4 w-4 border-border text-brand-primary focus:ring-brand-primary/40">
                <span class="text-sm text-text">{{ __('settings.configuration.fields.removal_requests_enabled') }}</span>
            </label>
            <label class="flex items-start gap-3">
                <input type="checkbox" wire:model="removalAccountEnabled"
                    class="mt-0.5 h-4 w-4 border-border text-brand-primary focus:ring-brand-primary/40">
                <span class="text-sm text-text">{{ __('settings.configuration.fields.removal_account_enabled') }}</span>
            </label>
            <label class="flex items-start gap-3">
                <input type="checkbox" wire:model="removalDataEnabled"
                    class="mt-0.5 h-4 w-4 border-border text-brand-primary focus:ring-brand-primary/40">
                <span class="text-sm text-text">{{ __('settings.configuration.fields.removal_data_enabled') }}</span>
            </label>

            <div class="space-y-2">
                <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">
                    {{ __('settings.configuration.fields.removal_notify_email') }}
                </label>
                <input type="email" wire:model="removalNotifyEmail"
                    class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                <p class="text-xs text-text-muted">{{ __('settings.configuration.help.removal_notify_email') }}</p>
                @error('removalNotifyEmail')
                    <p class="text-xs text-status-danger">{{ $message }}</p>
                @enderror
            </div>
        </section>

        <section class="border border-border bg-white p-6 shadow-sm space-y-4">
            <h3 class="text-sm font-semibold uppercase tracking-wide text-text-muted">
                {{ __('settings.configuration.sections.home_guest_cta') }}
            </h3>
            <p class="text-xs text-text-muted">
                {{ __('settings.configuration.help.home_guest_cta_hint') }}
            </p>

            <label class="flex items-start gap-3">
                <input type="checkbox" wire:model="homeGuestCtaEnabled"
                    class="mt-0.5 h-4 w-4 border-border text-brand-primary focus:ring-brand-primary/40">
                <span class="text-sm text-text">{{ __('settings.configuration.fields.home_guest_cta_enabled') }}</span>
            </label>
        </section>

        <div class="flex justify-end">
            <button type="submit"
                class="inline-flex items-center gap-2 bg-brand-primary px-6 py-2.5 text-sm font-medium text-white transition hover:bg-brand-primary-hover focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                wire:loading.attr="disabled">
                <span wire:loading.remove wire:target="save">{{ __('settings.configuration.actions.save') }}</span>
                <span wire:loading wire:target="save">{{ __('common.saving') }}...</span>
            </button>
        </div>
    </form>
</div>
