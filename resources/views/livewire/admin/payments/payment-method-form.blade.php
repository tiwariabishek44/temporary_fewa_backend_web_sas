<div class="space-y-6">
    <form wire:submit.prevent="save" class=" border border-border bg-white p-6 shadow-sm">
        <div class="grid gap-6 md:grid-cols-2">
            <div class="space-y-2">
                <label class="text-sm font-medium text-text">{{ __('payments.admin.form.code') }} <span class="text-status-danger">*</span></label>
                <input type="text" wire:model.defer="code"
                    @if ($paymentMethod) readonly class="w-full cursor-not-allowed border border-border bg-surface px-4 py-2 text-sm text-text-muted"
                    @else class="w-full border border-border px-4 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40" @endif>
                @error('code')
                    <p class="text-xs text-status-danger">{{ $message }}</p>
                @enderror
            </div>
            <div class="space-y-2">
                <label class="text-sm font-medium text-text">{{ __('payments.admin.form.driver') }} <span class="text-status-danger">*</span></label>
                @php
                    $driverLocked = $paymentMethod && $paymentMethod->driver === \App\Models\PaymentMethod::DRIVER_MANUAL_SLIP;
                    $driverClass = 'w-full border border-border px-4 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40'
                        . ($driverLocked ? ' cursor-not-allowed bg-surface text-text-muted' : '');
                @endphp
                <x-admin.select wire:model.defer="driver" :disabled="$driverLocked" :class="$driverClass">
                    @foreach ($drivers as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </x-admin.select>
                @error('driver')
                    <p class="text-xs text-status-danger">{{ $message }}</p>
                @enderror
            </div>

            <div class="space-y-2">
                <label class="text-sm font-medium text-text">{{ __('payments.admin.form.name_en') }} <span class="text-status-danger">*</span></label>
                <input type="text" wire:model.defer="nameEn"
                    class="w-full border border-border px-4 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                @error('nameEn')
                    <p class="text-xs text-status-danger">{{ $message }}</p>
                @enderror
            </div>
            <div class="space-y-2">
                <label class="text-sm font-medium text-text">{{ __('payments.admin.form.name_ne') }}</label>
                <input type="text" wire:model.defer="nameNe"
                    class="w-full border border-border px-4 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                @error('nameNe')
                    <p class="text-xs text-status-danger">{{ $message }}</p>
                @enderror
            </div>
            @if ($koActive)
            <div class="space-y-2">
                <label class="text-sm font-medium text-text">{{ __('payments.admin.form.name_ko') }}</label>
                <input type="text" wire:model.defer="nameKo"
                    class="w-full border border-border px-4 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                @error('nameKo')
                    <p class="text-xs text-status-danger">{{ $message }}</p>
                @enderror
            </div>
            @endif

            <div class="space-y-2 md:col-span-2">
                <label class="text-sm font-medium text-text">{{ __('payments.admin.form.instructions_en') }}</label>
                <textarea rows="3" wire:model.defer="instructionsEn"
                    class="w-full border border-border px-4 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
                @error('instructionsEn')
                    <p class="text-xs text-status-danger">{{ $message }}</p>
                @enderror
            </div>

            <div class="space-y-2 md:col-span-2">
                <label class="text-sm font-medium text-text">{{ __('payments.admin.form.instructions_ne') }}</label>
                <textarea rows="3" wire:model.defer="instructionsNe"
                    class="w-full border border-border px-4 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
                @error('instructionsNe')
                    <p class="text-xs text-status-danger">{{ $message }}</p>
                @enderror
            </div>
            @if ($koActive)
            <div class="space-y-2 md:col-span-2">
                <label class="text-sm font-medium text-text">{{ __('payments.admin.form.instructions_ko') }}</label>
                <textarea rows="3" wire:model.defer="instructionsKo"
                    class="w-full border border-border px-4 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
                @error('instructionsKo')
                    <p class="text-xs text-status-danger">{{ $message }}</p>
                @enderror
            </div>
            @endif

            <div class="space-y-4">
                <label class="text-sm font-medium text-text">{{ __('payments.admin.form.flags') }}</label>
                <div class="space-y-2 text-sm text-text">
                    <label class="inline-flex items-center gap-2">
                        <input type="checkbox" wire:model.defer="isActive" class="h-4 w-4 border-border text-brand-primary focus:ring-brand-primary">
                        <span>{{ __('payments.admin.form.is_active') }}</span>
                    </label>
                    <label class="inline-flex items-center gap-2">
                        <input type="checkbox" wire:model.defer="isDefault" class="h-4 w-4 border-border text-brand-primary focus:ring-brand-primary">
                        <span>{{ __('payments.admin.form.is_default') }}</span>
                    </label>
                </div>
            </div>

            <div class="space-y-2 md:col-span-2">
                <label class="text-sm font-medium text-text">{{ __('payments.admin.form.config') }}</label>
                {{-- data-skip-autosave: this JSON blob is the gateway credential store —
                     EsewaGatewayService::resolveConfig() reads `secret_key` (the HMAC
                     signing key) and `merchant_code` straight out of it. It is also
                     PRE-POPULATED from the database on mount, so without this attribute
                     merely editing the method's name would write the live eSewa secret
                     into localStorage. The key `config` matches nothing in
                     admin-autosave.js's CONFIDENTIAL_* denylists, so the attribute is
                     the only thing keeping it out. --}}
                <textarea rows="4" wire:model.defer="config" data-skip-autosave placeholder="{{ __('payments.admin.form.config_placeholder') }}"
                    class="font-mono w-full border border-border px-4 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
                @error('config')
                    <p class="text-xs text-status-danger">{{ $message }}</p>
                @enderror
                <p class="text-xs text-text-muted">{{ __('payments.admin.form.config_hint') }}</p>
            </div>
        </div>

        <div class="mt-8 space-y-4">
            <div class="flex items-center justify-between">
                <h3 class="text-sm font-semibold text-text">{{ __('payments.admin.form.bank_accounts') }}</h3>
                <button type="button" wire:click="addAccount" class="btn-secondary text-xs">{{ __('payments.admin.form.add_account') }}</button>
            </div>

            @forelse ($accounts as $index => $account)
                <div class="space-y-3 border border-border bg-surface p-4" wire:key="account-{{ $index }}">
                    <div class="flex items-center justify-between">
                        <p class="text-sm font-semibold text-text">{{ __('Account') }} #{{ $index + 1 }}</p>
                        <button type="button" wire:confirm="Are you sure you want to remove this account?" wire:click="removeAccount({{ $index }})" class="text-xs font-semibold text-danger hover:underline">{{ __('Remove') }}</button>
                    </div>
                    <div class="grid gap-4 md:grid-cols-2">
                        <div>
                            <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Label') }} <span class="text-status-danger">*</span></label>
                            <input type="text" wire:model.defer="accounts.{{ $index }}.label" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/30">
                            @error('accounts.' . $index . '.label')
                                <p class="text-xs text-danger">{{ $message }}</p>
                            @enderror
                        </div>
                        <div>
                            <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('payments.admin.form.account_name') }}</label>
                            <input type="text" wire:model.defer="accounts.{{ $index }}.account_name_en" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/30">
                        </div>
                        <div>
                            <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('payments.admin.form.account_number') }}</label>
                            <input type="text" wire:model.defer="accounts.{{ $index }}.account_number" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/30">
                        </div>
                        <div>
                            <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('payments.admin.form.bank_name') }}</label>
                            <input type="text" wire:model.defer="accounts.{{ $index }}.bank_name_en" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/30">
                        </div>
                        <div>
                            <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('payments.admin.form.branch') }}</label>
                            <input type="text" wire:model.defer="accounts.{{ $index }}.branch_en" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/30">
                        </div>
                        <div class="md:col-span-2">
                            <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('payments.admin.form.instructions_label') }}</label>
                            <textarea rows="2" wire:model.defer="accounts.{{ $index }}.instructions_en" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/30"></textarea>
                        </div>
                        <div class="md:col-span-2">
                            <label class="inline-flex items-center gap-2 text-xs text-text">
                                <input type="checkbox" wire:model.defer="accounts.{{ $index }}.is_active" class="h-4 w-4 border-border text-brand-primary focus:ring-brand-primary">
                                <span>{{ __('payments.admin.form.active_label') }}</span>
                            </label>
                        </div>
                    </div>
                </div>
            @empty
                <p class=" border border-dashed border-border bg-surface px-4 py-6 text-sm text-text-muted">{{ __('payments.admin.form.no_accounts') }}</p>
            @endforelse
        </div>

        <div class="mt-6 flex justify-end">
            <button type="submit" class="btn-primary" wire:loading.attr="disabled" wire:loading.class="opacity-75 cursor-wait">{{ __('payments.admin.form.save_button') }}</button>
        </div>
    </form>

    <div class=" border border-warning/30 bg-warning/10 p-4 text-sm text-warning shadow-sm">
        <p>{{ __('payments.admin.manual_slip_hint') }}</p>
    </div>
</div>
