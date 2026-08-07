<div class="space-y-6">
    <section class=" border border-border bg-white p-6 shadow-sm">
        <form wire:submit.prevent="updateOtpChannel" class="space-y-4">
            <h2 class="text-lg font-semibold text-text">{{ __('settings.integrations.sections.otp_channel') }}</h2>
            <p class="text-sm text-text-muted">{{ __('settings.integrations.help.otp_channel_notice') }}</p>
            <div class="mt-4 space-y-3">
                <label class="flex items-center gap-3 text-sm text-text">
                    <input type="radio" wire:model="otpChannel" value="email" class="h-4 w-4 border-border text-brand-primary focus:ring-brand-primary">
                    <span>{{ __('settings.integrations.options.email') }}</span>
                </label>
                <label class="flex items-center gap-3 text-sm text-text">
                    <input type="radio" wire:model="otpChannel" value="sms" class="h-4 w-4 border-border text-brand-primary focus:ring-brand-primary">
                    <span>{{ __('settings.integrations.options.sms') }}</span>
                </label>
                @error('otpChannel')
                    <p class="text-xs text-status-danger">{{ $message }}</p>
                @enderror
            </div>
            <div class="flex justify-end">
                <button type="submit" class="btn-primary" wire:loading.attr="disabled">
                    {{ __('settings.integrations.actions.save_otp_channel') }}
                </button>
            </div>
        </form>
    </section>

    <section class=" border border-border bg-white p-6 shadow-sm">
        <form wire:submit.prevent="updatePhoneLogin" class="space-y-4">
            <h2 class="text-lg font-semibold text-text">{{ __('settings.integrations.sections.phone_login') }}</h2>
            <p class="text-sm text-text-muted">{{ __('settings.integrations.help.phone_login_notice') }}</p>
            <label class="mt-4 flex items-center gap-3 text-sm text-text">
                <input type="checkbox" wire:model="allowPhoneLogin" class="h-4 w-4 rounded border-border text-brand-primary focus:ring-brand-primary">
                <span>{{ __('settings.integrations.options.allow_phone_login') }}</span>
            </label>
            <div class="flex justify-end">
                <button type="submit" class="btn-primary" wire:loading.attr="disabled">
                    {{ __('settings.integrations.actions.save_phone_login') }}
                </button>
            </div>
        </form>
    </section>

    <section class=" border border-border bg-white p-6 shadow-sm space-y-6">
        <div>
            <h2 class="text-lg font-semibold text-text">{{ __('settings.integrations.sections.sms') }}</h2>
            <p class="text-sm text-text-muted">{{ __('settings.integrations.help.sms_paths') }}</p>
        </div>

        <form wire:submit.prevent="saveSmsSettings" class="space-y-4">
            <div class="grid gap-4 md:grid-cols-2">
                <div class="space-y-2">
                    <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('settings.integrations.fields.sms_base_url') }}</label>
                    <input type="text" wire:model="smsBaseUrl" class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    @error('smsBaseUrl')
                        <p class="text-xs text-status-danger">{{ $message }}</p>
                    @enderror
                </div>
                <div class="space-y-2">
                    <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('settings.integrations.fields.sms_low_balance_threshold') }}</label>
                    <input type="number" min="0" wire:model="smsLowBalanceThreshold" class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    <p class="text-xs text-text-muted">{{ __('settings.integrations.help.sms_low_balance_threshold') }}</p>
                    @error('smsLowBalanceThreshold')
                        <p class="text-xs text-status-danger">{{ $message }}</p>
                    @enderror
                </div>
                <div class="space-y-2 md:col-span-2">
                    <div class="flex items-center justify-between">
                        <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('settings.integrations.fields.sms_token') }}</label>
                        <span class="inline-flex items-center px-2 py-0.5 text-xs font-medium {{ $smsTokenConfigured ? 'bg-status-success/10 text-status-success' : 'bg-status-danger/10 text-status-danger' }}">
                            {{ $smsTokenConfigured ? __('settings.integrations.badges.token_configured') : __('settings.integrations.badges.token_missing') }}
                        </span>
                    </div>
                    {{-- data-skip-autosave: the Fewatech Teams `tsk_live_` bearer token.
                         Already excluded by type="password" and by the `token` key
                         token; marked explicitly so the guard survives a later
                         input-type change. --}}
                    <input type="password" wire:model="smsTokenInput" data-skip-autosave placeholder="********" class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    <p class="text-xs text-text-muted">{{ __('settings.integrations.help.sms_token') }}</p>
                    @if ($smsTokenDisplay)
                        <p class="text-xs font-semibold text-status-success">{{ __('settings.integrations.help.sms_token_saved', ['token' => $smsTokenDisplay]) }}</p>
                    @endif
                    @error('smsTokenInput')
                        <p class="text-xs text-status-danger">{{ $message }}</p>
                    @enderror
                </div>
            </div>
            <div class="flex flex-wrap items-center gap-3">
                <button type="submit" class="btn-primary" wire:loading.attr="disabled">
                    {{ __('settings.integrations.actions.save_sms') }}
                </button>
                <button type="button" class="btn-outline" wire:click="fetchSmsBalance" wire:loading.attr="disabled">
                    {{ __('settings.integrations.actions.refresh_credit') }}
                </button>
                <a href="{{ route('admin.messaging.sms.topup') }}" class="btn-outline">
                    {{ __('settings.integrations.actions.request_topup') }}
                </a>
            </div>
            @error('smsBalance')
                <p class="text-xs text-status-danger">{{ $message }}</p>
            @enderror

            @php($balance = $this->smsBalance)
            @if ($balance)
                <div @class([
                    'border border-dashed p-4 text-sm',
                    'border-status-warning/50 bg-status-warning/10 text-text' => $balance->isLow(),
                    'border-border bg-surface-2 text-text' => ! $balance->isLow(),
                ])>
                    <p><strong>{{ __('settings.integrations.credit.available') }}:</strong> {{ number_format($balance->balancePoints) }} {{ __('settings.integrations.credit.points') }}</p>
                    @if ($balance->lowBalanceThreshold !== null)
                        <p><strong>{{ __('settings.integrations.credit.threshold') }}:</strong> {{ number_format($balance->lowBalanceThreshold) }} {{ __('settings.integrations.credit.points') }}</p>
                    @endif
                    @if ($balance->lastTopupAt)
                        <p><strong>{{ __('settings.integrations.credit.last_topup') }}:</strong> {{ $balance->lastTopupAt }}</p>
                    @endif
                    @if ($balance->isLow())
                        <p class="mt-2 font-semibold text-status-warning">{{ __('settings.integrations.credit.low_warning') }}</p>
                    @endif
                </div>
            @endif
        </form>

        <form wire:submit.prevent="sendTestSms" class="space-y-4 border-t border-border pt-6">
            <h3 class="text-base font-semibold text-text">{{ __('settings.integrations.sections.sms_test') }}</h3>
            <div class="grid gap-4 md:grid-cols-2">
                <div class="space-y-2">
                    <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('settings.integrations.fields.sms_test_number') }}</label>
                    <input type="text" wire:model="smsTestNumber" class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    @error('smsTestNumber')
                        <p class="text-xs text-status-danger">{{ $message }}</p>
                    @enderror
                </div>
                <div class="space-y-2">
                    <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('settings.integrations.fields.sms_test_message') }}</label>
                    <input type="text" wire:model="smsTestMessage" class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    @error('smsTestMessage')
                        <p class="text-xs text-status-danger">{{ $message }}</p>
                    @enderror
                </div>
            </div>
            <div class="flex justify-end">
                <button type="submit" class="btn-outline" wire:loading.attr="disabled">
                    {{ __('settings.integrations.actions.send_test_sms') }}
                </button>
            </div>
        </form>
    </section>
</div>
