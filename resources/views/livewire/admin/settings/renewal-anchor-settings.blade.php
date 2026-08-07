<div class="space-y-6">
    <form wire:submit.prevent="save" class="space-y-6">
        <section class="border border-border bg-white p-6 shadow-sm space-y-4">
            <h3 class="text-sm font-semibold uppercase tracking-wide text-text-muted">
                {{ __('settings.renewal_anchor.heading') }}
            </h3>
            <p class="text-xs text-text-muted">
                {{ __('settings.renewal_anchor.help.intro') }}
            </p>

            <div class="grid gap-4 md:grid-cols-2">
                <div class="space-y-2">
                    <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">
                        {{ __('settings.renewal_anchor.fields.policy') }}
                    </label>
                    <x-admin.select wire:model.live="policy"
                        class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        <option value="rolling">{{ __('settings.renewal_anchor.policy.rolling') }}</option>
                        <option value="ashadh_end">{{ __('settings.renewal_anchor.policy.ashadh_end') }}</option>
                        <option value="bs_new_year">{{ __('settings.renewal_anchor.policy.bs_new_year') }}</option>
                        <option value="ad_new_year">{{ __('settings.renewal_anchor.policy.ad_new_year') }}</option>
                        <option value="fixed_date">{{ __('settings.renewal_anchor.policy.fixed_date') }}</option>
                    </x-admin.select>
                    <p class="text-xs text-text-muted">
                        {{ __('settings.renewal_anchor.help.policy') }}
                    </p>
                    @error('policy')
                        <p class="text-xs text-status-danger">{{ $message }}</p>
                    @enderror
                </div>

                @if ($policy === 'fixed_date')
                    <div class="grid grid-cols-2 gap-4">
                        <div class="space-y-2">
                            <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">
                                {{ __('settings.renewal_anchor.fields.month') }}
                            </label>
                            <input type="number" min="1" max="12" wire:model="fixedMonth"
                                class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                            @error('fixedMonth')
                                <p class="text-xs text-status-danger">{{ $message }}</p>
                            @enderror
                        </div>
                        <div class="space-y-2">
                            <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">
                                {{ __('settings.renewal_anchor.fields.day') }}
                            </label>
                            <input type="number" min="1" max="31" wire:model="fixedDay"
                                class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                            @error('fixedDay')
                                <p class="text-xs text-status-danger">{{ $message }}</p>
                            @enderror
                        </div>
                        <p class="col-span-2 text-xs text-text-muted">
                            {{ __('settings.renewal_anchor.help.fixed_date') }}
                        </p>
                    </div>
                @endif
            </div>

            <p class="text-xs text-text-muted">
                {{ __('settings.renewal_anchor.help.rollout') }}
            </p>
        </section>

        <div class="flex justify-end">
            <button type="submit"
                class="inline-flex items-center gap-2 bg-brand-primary px-6 py-2.5 text-sm font-medium text-white transition hover:bg-brand-primary-hover focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                wire:loading.attr="disabled">
                <span wire:loading.remove wire:target="save">{{ __('settings.renewal_anchor.actions.save') }}</span>
                <span wire:loading wire:target="save">{{ __('common.saving') }}</span>
            </button>
        </div>
    </form>
</div>
