<section class="space-y-6">
    <header></header>

    <form wire:submit.prevent="save" class="space-y-6">
        <div class="grid gap-6 md:grid-cols-2">
            <div class="space-y-2">
                <label class="text-sm font-medium text-text">{{ __('Full name') }}</label>
                <input type="text" wire:model.defer="name" class="w-full rounded-xl border border-border px-4 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/30">
                @error('name')
                    <p class="text-xs text-danger">{{ $message }}</p>
                @enderror
            </div>

            <div class="space-y-2">
                <label class="text-sm font-medium text-text">{{ __('Email') }}</label>
                <input type="email" value="{{ $email }}" readonly class="w-full cursor-not-allowed rounded-xl border border-border/60 bg-surface px-4 py-2 text-sm text-text-muted">
            </div>

            <div class="space-y-2">
                <label class="text-sm font-medium text-text">{{ __('Phone number') }}</label>
                <input type="text" wire:model.defer="phone" class="w-full rounded-xl border border-border px-4 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/30">
                @error('phone')
                    <p class="text-xs text-danger">{{ $message }}</p>
                @enderror
            </div>

            <div class="space-y-2">
                <label class="text-sm font-medium text-text">{{ __('Preferred locale') }}</label>
                <select wire:model.defer="preferredLocale" class="w-full rounded-xl border border-border px-4 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/30">
                    @foreach ($locales as $locale)
                        <option value="{{ $locale }}">{{ strtoupper($locale) }}</option>
                    @endforeach
                </select>
                @error('preferredLocale')
                    <p class="text-xs text-danger">{{ $message }}</p>
                @enderror
            </div>

        </div>

        {{-- The profile photo and the cover banner used to sit HERE, at the bottom
             of this form, behind the one "Save changes" button below. They are now
             the hero at the TOP of /you — <livewire:user.profile.member-hero> —
             where each has its own cropper and saves on its own. Do not bring them
             back: a member should not have to scroll past every text field to
             change their picture, nor re-submit their name to change their cover. --}}

        <div class="flex justify-end gap-3">
            <button type="submit" class="btn-primary" wire:loading.attr="disabled">
                <span wire:loading.remove>{{ __('Save changes') }}</span>
                <span wire:loading>{{ __('Saving…') }}</span>
            </button>
        </div>
    </form>

    {{-- Address editor — ADDITIVE, its own form so its validation never entangles
         with the profile save above. Schema-driven, gated on config. --}}
    @php $addressKinds = $this->addressKinds(); @endphp
    @if (! empty($addressKinds))
        <form wire:submit.prevent="saveMemberAddresses" class="mt-8 space-y-6 border-t border-border pt-6">
            @foreach ($addressKinds as $addressKind)
                @php $picker = $this->addressPickerFor($addressKind); @endphp
                <x-address.picker
                    :kind="$addressKind"
                    :fields="$picker['fields']"
                    :searchable="$picker['searchable']"
                    :countries="$picker['countries']"
                    :values="$picker['values']"
                    :required="$picker['required']" />
            @endforeach

            <div class="flex justify-end gap-3">
                <button type="submit" class="btn-primary" wire:loading.attr="disabled" wire:target="saveMemberAddresses">
                    <span wire:loading.remove wire:target="saveMemberAddresses">{{ __('Save Addresses') }}</span>
                    <span wire:loading wire:target="saveMemberAddresses">{{ __('Saving…') }}</span>
                </button>
            </div>
        </form>
    @endif
</section>
