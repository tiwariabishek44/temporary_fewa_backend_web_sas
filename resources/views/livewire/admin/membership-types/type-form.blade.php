<div class="mx-auto md:max-w-3xl space-y-6">
    <form wire:submit.prevent="save" class="space-y-6 border border-border bg-white p-6 shadow-sm">
        <div class="grid gap-4 md:grid-cols-2">
            <div class="space-y-2">
                <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Code (two digits)') }} <span class="text-status-danger">*</span></label>
                <input type="text" maxlength="2" wire:model="codeNumeric" class="w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                @error('codeNumeric')
                    <p class="text-xs text-status-danger">{{ $message }}</p>
                @enderror
            </div>
            <div class="space-y-2">
                <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Name (English)') }} <span class="text-status-danger">*</span></label>
                <input type="text" wire:model="nameEn" class="w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                @error('nameEn')
                    <p class="text-xs text-status-danger">{{ $message }}</p>
                @enderror
            </div>
            <div class="space-y-2">
                <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Name (Nepali)') }}</label>
                <input type="text" wire:model="nameNe" class="w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                @error('nameNe')
                    <p class="text-xs text-status-danger">{{ $message }}</p>
                @enderror
            </div>
            @if ($koActive)
                <div class="space-y-2">
                    <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Name (Korean)') }}</label>
                    <input type="text" wire:model="nameKo" class="w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    @error('nameKo')
                        <p class="text-xs text-status-danger">{{ $message }}</p>
                    @enderror
                </div>
            @endif
        </div>

        @if ($paymentsModuleEnabled)
            <div class="space-y-2">
                <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Payment Mode') }} <span class="text-status-danger">*</span></label>
                <x-admin.select wire:model.live="paymentMode" class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    <option value="paid">{{ __('Paid') }}</option>
                    <option value="free">{{ __('Free') }}</option>
                    <option value="mixed">{{ __('Mixed (depends on plan)') }}</option>
                </x-admin.select>
                @error('paymentMode')
                    <p class="text-xs text-status-danger">{{ $message }}</p>
                @enderror
                @if ($paymentMode === 'free')
                    <p class="text-xs text-text-muted">{{ __('No payment will be required for any plan under this type.') }}</p>
                @elseif ($paymentMode === 'mixed')
                    <p class="text-xs text-text-muted">{{ __('Payment requirement depends on the selected pricing plan amount (0 = free).') }}</p>
                @endif
            </div>

            <div class="space-y-2">
                <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Registration fee (NPR)') }}</label>
                <input type="number" step="0.01" min="0" wire:model="registrationFee" @disabled($isLifetime || $paymentMode === 'free') placeholder="{{ __('Same as renewal charge') }}" class="w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40 disabled:cursor-not-allowed disabled:bg-surface">
                @error('registrationFee')
                    <p class="text-xs text-status-danger">{{ $message }}</p>
                @enderror
                <p class="text-xs text-text-muted">{{ __('One-time amount a brand-new member pays for their first term. It replaces (does not add to) the first renewal fee. Leave blank to charge the renewal amount.') }}</p>
            </div>

            <div class="space-y-2">
                <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Default renewal charge (NPR)') }}</label>
                <input type="number" step="0.01" min="0" wire:model="defaultRenewalCharge" @disabled($isLifetime || $paymentMode === 'free') class="w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40 disabled:cursor-not-allowed disabled:bg-surface">
                @error('defaultRenewalCharge')
                    <p class="text-xs text-status-danger">{{ $message }}</p>
                @enderror
                <p class="text-xs text-text-muted">{{ __('Charged on every renewal term after the first.') }}</p>
                @if ($isLifetime)
                    <p class="text-xs text-text-muted">{{ __('membership.admin.types.lifetime_charge_hint') }}</p>
                @endif
            </div>
        @endif

        <div class="space-y-2">
            <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Description (English)') }}</label>
            <textarea rows="3" wire:model="descriptionEn" class="w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
            @error('descriptionEn')
                <p class="text-xs text-status-danger">{{ $message }}</p>
            @enderror
        </div>
        <div class="space-y-2">
            <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Description (Nepali)') }}</label>
            <textarea rows="3" wire:model="descriptionNe" class="w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
            @error('descriptionNe')
                <p class="text-xs text-status-danger">{{ $message }}</p>
            @enderror
        </div>
        @if ($koActive)
            <div class="space-y-2">
                <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Description (Korean)') }}</label>
                <textarea rows="3" wire:model="descriptionKo" class="w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
                @error('descriptionKo')
                    <p class="text-xs text-status-danger">{{ $message }}</p>
                @enderror
            </div>
        @endif

        <div class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
            <label class="inline-flex items-center gap-2 text-sm text-text">
                <input type="checkbox" wire:model="isActive" class="h-4 w-4 border-border text-brand-primary focus:ring-brand-primary">
                {{ __('Active') }}
            </label>

            <label class="inline-flex items-start gap-2 text-sm text-text">
                <input type="checkbox" wire:model="isLifetime" class="mt-1 h-4 w-4 border-border text-brand-primary focus:ring-brand-primary">
                <span>
                    <span class="block font-semibold">{{ __('membership.admin.types.lifetime_label') }}</span>
                    <span class="block text-xs text-text-muted">{{ __('membership.admin.types.lifetime_hint') }}</span>
                </span>
            </label>
        </div>

        <div class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
            <label class="inline-flex items-start gap-2 text-sm text-text">
                <input type="checkbox" wire:model="autoApprove" class="mt-1 h-4 w-4 border-border text-brand-primary focus:ring-brand-primary">
                <span>
                    <span class="block font-semibold">{{ __('Auto-approve applications') }}</span>
                    <span class="block text-xs text-text-muted">{{ __('New applications will be approved automatically without admin review.') }}</span>
                </span>
            </label>

            @if ($paymentsModuleEnabled && in_array($paymentMode, ['free', 'mixed']))
                <label class="inline-flex items-start gap-2 text-sm text-text">
                    <input type="checkbox" wire:model="autoRenewFree" class="mt-1 h-4 w-4 border-border text-brand-primary focus:ring-brand-primary">
                    <span>
                        <span class="block font-semibold">{{ __('Auto-renew free memberships') }}</span>
                        <span class="block text-xs text-text-muted">{{ __('Free memberships will renew automatically via cron without user action.') }}</span>
                    </span>
                </label>
            @endif
        </div>

        <div class="flex justify-end">
            <button type="submit" class="btn-primary" wire:loading.attr="disabled" wire:loading.class="opacity-75 cursor-wait">{{ __('Save') }}</button>
        </div>
    </form>
</div>
