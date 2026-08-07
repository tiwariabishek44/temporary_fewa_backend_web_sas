<div class="space-y-4">
    <div>
        <h3 class="text-lg font-semibold text-text">{{ __('membership.admin.members.pharmacy_dda.heading') }}</h3>
        <p class="mt-1 text-sm text-text-muted">
            {{ __('membership.admin.members.pharmacy_dda.hint') }}
        </p>
    </div>

    <div class="grid gap-4 sm:grid-cols-2">
        <label class="block">
            <span class="text-sm font-medium text-text">{{ __('membership.admin.members.pharmacy_dda.license_label') }} <span class="text-status-danger">*</span></span>
            {{-- data-skip-autosave: a MEMBER's DDA pharmacy licence number — third-party
                 PII the association holds on someone who never agreed to it being
                 cached on a staff workstation. v2 of admin-autosave.js classifies this
                 as confidential (`licenseno` is on CONFIDENTIAL_SUBSTRINGS), but
                 production still runs v1, which has no denylist at all. This attribute
                 is honoured by BOTH versions, so it is the only thing that protects the
                 field before the v2 deploy lands. --}}
            <input type="text"
                   wire:model.defer="ddaLicenseNo"
                   data-skip-autosave
                   maxlength="64"
                   class="mt-1 block w-full rounded-none border border-border bg-white px-3 py-2 text-text shadow-none focus:border-brand-primary focus:outline-none">
            @error('ddaLicenseNo')
                <p class="mt-1 text-xs text-status-danger">{{ $message }}</p>
            @enderror
        </label>

        <label class="block">
            <span class="text-sm font-medium text-text">{{ __('membership.admin.members.pharmacy_dda.pharmacist_label') }}</span>
            <input type="text"
                   wire:model.defer="pharmacistInChargeName"
                   maxlength="255"
                   class="mt-1 block w-full rounded-none border border-border bg-white px-3 py-2 text-text shadow-none focus:border-brand-primary focus:outline-none">
            @error('pharmacistInChargeName')
                <p class="mt-1 text-xs text-status-danger">{{ $message }}</p>
            @enderror
        </label>

        <label class="block">
            <span class="text-sm font-medium text-text">{{ __('membership.admin.members.pharmacy_dda.next_renewal_label') }} <span class="text-text-muted">({{ __('membership.admin.members.pharmacy_dda.optional_label') }})</span></span>
            <input type="date"
                   wire:model.defer="nextRenewalDate"
                   class="mt-1 block w-full rounded-none border border-border bg-white px-3 py-2 text-text shadow-none focus:border-brand-primary focus:outline-none">
            <p class="mt-1 text-xs text-text-muted">{{ __('membership.admin.members.pharmacy_dda.next_renewal_hint') }}</p>
            @error('nextRenewalDate')
                <p class="mt-1 text-xs text-status-danger">{{ $message }}</p>
            @enderror
        </label>
    </div>

    <div class="flex justify-end">
        <button type="button"
                wire:click="savePharmacyDda"
                wire:loading.attr="disabled"
                class="inline-flex items-center bg-brand-primary px-4 py-2 text-sm font-semibold text-white hover:bg-brand-primary-dark disabled:opacity-60">
            <span wire:loading.remove wire:target="savePharmacyDda">{{ __('membership.admin.members.pharmacy_dda.save_button') }}</span>
            <span wire:loading wire:target="savePharmacyDda">{{ __('membership.admin.members.pharmacy_dda.saving') }}</span>
        </button>
    </div>
</div>
