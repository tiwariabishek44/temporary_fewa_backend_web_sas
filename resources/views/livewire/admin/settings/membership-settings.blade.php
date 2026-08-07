<div class="space-y-6">
    <form wire:submit.prevent="save" class="space-y-6">
        {{-- Workflow Settings --}}
        <section class="border border-border bg-white p-6 shadow-sm space-y-4">
            <h3 class="text-sm font-semibold uppercase tracking-wide text-text-muted">{{ __('settings.membership.sections.workflow') }}</h3>

            <label class="flex items-center gap-3 cursor-pointer">
                <input type="checkbox" wire:model="decoupledRegistration"
                    class="h-4 w-4 border-border text-brand-primary focus:ring-brand-primary/40">
                <div>
                    <span class="text-sm font-medium text-text">{{ __('settings.membership.fields.decoupled_registration') }}</span>
                    <p class="text-xs text-text-muted">{{ __('settings.membership.help.decoupled_registration') }}</p>
                </div>
            </label>

            <label class="flex items-center gap-3 cursor-pointer">
                <input type="checkbox" wire:model="profileCompletionRequired"
                    class="h-4 w-4 border-border text-brand-primary focus:ring-brand-primary/40">
                <div>
                    <span class="text-sm font-medium text-text">{{ __('settings.membership.fields.profile_completion_required') }}</span>
                    <p class="text-xs text-text-muted">{{ __('settings.membership.help.profile_completion_required') }}</p>
                </div>
            </label>

            <label class="flex items-center gap-3 cursor-pointer">
                <input type="checkbox" wire:model="allowReapply"
                    class="h-4 w-4 border-border text-brand-primary focus:ring-brand-primary/40">
                <div>
                    <span class="text-sm font-medium text-text">{{ __('settings.membership.fields.allow_reapply') }}</span>
                    <p class="text-xs text-text-muted">{{ __('settings.membership.help.allow_reapply') }}</p>
                </div>
            </label>

            <label class="flex items-center gap-3 cursor-pointer">
                <input type="checkbox" wire:model="requireDocuments"
                    class="h-4 w-4 border-border text-brand-primary focus:ring-brand-primary/40">
                <div>
                    <span class="text-sm font-medium text-text">{{ __('settings.membership.fields.require_documents') }}</span>
                    <p class="text-xs text-text-muted">{{ __('settings.membership.help.require_documents') }}</p>
                </div>
            </label>

            <label class="flex items-center gap-3 cursor-pointer">
                <input type="checkbox" wire:model="requireLocation"
                    class="h-4 w-4 border-border text-brand-primary focus:ring-brand-primary/40">
                <div>
                    <span class="text-sm font-medium text-text">{{ __('settings.membership.fields.require_location') }}</span>
                    <p class="text-xs text-text-muted">{{ __('settings.membership.help.require_location') }}</p>
                </div>
            </label>

            <label class="flex items-center gap-3 cursor-pointer">
                <input type="checkbox" wire:model="autoApprove"
                    class="h-4 w-4 border-border text-brand-primary focus:ring-brand-primary/40">
                <div>
                    <span class="text-sm font-medium text-text">{{ __('settings.membership.fields.auto_approve') }}</span>
                    <p class="text-xs text-text-muted">{{ __('settings.membership.help.auto_approve') }}</p>
                </div>
            </label>
        </section>

        {{-- Addresses (country-driven permanent + temporary capture) --}}
        <section class="border border-border bg-white p-6 shadow-sm space-y-4">
            <h3 class="text-sm font-semibold uppercase tracking-wide text-text-muted">{{ __('settings.membership.sections.addresses') }}</h3>
            <p class="text-xs text-text-muted">{{ __('settings.membership.help.addresses') }}</p>

            <label class="flex items-center gap-3 cursor-pointer">
                <input type="checkbox" wire:model.live="addressEnabled"
                    class="h-4 w-4 border-border text-brand-primary focus:ring-brand-primary/40">
                <div>
                    <span class="text-sm font-medium text-text">{{ __('settings.membership.fields.address_enabled') }}</span>
                    <p class="text-xs text-text-muted">{{ __('settings.membership.help.address_enabled') }}</p>
                </div>
            </label>

            @if ($addressEnabled)
                <div class="border-l-2 border-brand-primary bg-brand-primary/5 px-4 py-3 space-y-1">
                    <p class="text-xs text-text">{{ __('settings.membership.help.address_require_location_off') }}</p>
                    <p class="text-xs text-text-muted">{{ __('settings.membership.help.address_mobile_warning') }}</p>
                </div>

                <div class="grid gap-6 md:grid-cols-2">
                    @foreach ([
                        'permanent' => ['addressPermanentEnabled', 'addressPermanentRequired', 'addressPermanentDefaultCountry', 'addressPermanentTypeIds'],
                        'temporary' => ['addressTemporaryEnabled', 'addressTemporaryRequired', 'addressTemporaryDefaultCountry', 'addressTemporaryTypeIds'],
                    ] as $kind => [$enabledProp, $requiredProp, $countryProp, $typesProp])
                        <div class="border border-border p-4 space-y-3">
                            <h4 class="text-sm font-semibold text-text">{{ __('settings.membership.fields.address_'.$kind) }}</h4>

                            <label class="flex items-center gap-3 cursor-pointer">
                                <input type="checkbox" wire:model="{{ $enabledProp }}"
                                    class="h-4 w-4 border-border text-brand-primary focus:ring-brand-primary/40">
                                <span class="text-sm text-text">{{ __('settings.membership.fields.address_kind_enabled') }}</span>
                            </label>

                            <label class="flex items-center gap-3 cursor-pointer">
                                <input type="checkbox" wire:model="{{ $requiredProp }}"
                                    class="h-4 w-4 border-border text-brand-primary focus:ring-brand-primary/40">
                                <span class="text-sm text-text">{{ __('settings.membership.fields.address_kind_required') }}</span>
                            </label>

                            <div class="space-y-1">
                                <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('settings.membership.fields.address_default_country') }}</label>
                                <select wire:model="{{ $countryProp }}"
                                    class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                    <option value="">{{ __('settings.membership.placeholders.address_default_country') }}</option>
                                    @foreach ($countryOptions as $country)
                                        <option value="{{ $country['value'] }}">{{ $country['label'] }}</option>
                                    @endforeach
                                </select>
                                @error($countryProp)
                                    <p class="text-xs text-status-danger">{{ $message }}</p>
                                @enderror
                            </div>

                            <div class="space-y-1">
                                <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('settings.membership.fields.address_membership_types') }}</label>
                                <p class="text-xs text-text-muted">{{ __('settings.membership.help.address_membership_types') }}</p>
                                <div class="max-h-40 space-y-1 overflow-y-auto border border-border p-2">
                                    @forelse ($membershipTypes as $type)
                                        <label class="flex items-center gap-2 cursor-pointer">
                                            <input type="checkbox" value="{{ $type->id }}" wire:model="{{ $typesProp }}"
                                                class="h-4 w-4 border-border text-brand-primary focus:ring-brand-primary/40">
                                            <span class="text-sm text-text">{{ app()->getLocale() === 'ne' ? ($type->name_ne ?: $type->name_en) : $type->name_en }}</span>
                                        </label>
                                    @empty
                                        <p class="text-xs text-text-muted">{{ __('settings.membership.help.address_no_membership_types') }}</p>
                                    @endforelse
                                </div>
                                @error($typesProp.'.*')
                                    <p class="text-xs text-status-danger">{{ $message }}</p>
                                @enderror
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </section>

        {{-- Application Terms --}}
        <section class="border border-border bg-white p-6 shadow-sm space-y-4">
            <h3 class="text-sm font-semibold uppercase tracking-wide text-text-muted">{{ __('settings.membership.sections.terms') }}</h3>
            <p class="text-xs text-text-muted">{{ __('settings.membership.help.terms') }}</p>

            <div class="grid gap-4 md:grid-cols-2">
                <div class="space-y-2">
                    <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('settings.membership.fields.terms_text_en') }}</label>
                    <textarea wire:model="applicationTermsTextEn" rows="5"
                        class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                        placeholder="{{ __('settings.membership.placeholders.terms_text') }}"></textarea>
                    @error('applicationTermsTextEn')
                        <p class="text-xs text-status-danger">{{ $message }}</p>
                    @enderror
                </div>
                <div class="space-y-2">
                    <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('settings.membership.fields.terms_text_ne') }}</label>
                    <textarea wire:model="applicationTermsTextNe" rows="5"
                        class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                        placeholder="{{ __('settings.membership.placeholders.terms_text') }}"></textarea>
                    @error('applicationTermsTextNe')
                        <p class="text-xs text-status-danger">{{ $message }}</p>
                    @enderror
                </div>
            </div>
        </section>

        <div class="flex justify-end">
            <button type="submit"
                class="inline-flex items-center gap-2 bg-brand-primary px-6 py-2.5 text-sm font-medium text-white transition hover:bg-brand-primary-hover focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                wire:loading.attr="disabled">
                <span wire:loading.remove wire:target="save">{{ __('settings.membership.actions.save') }}</span>
                <span wire:loading wire:target="save">{{ __('common.saving') }}…</span>
            </button>
        </div>
    </form>
</div>
