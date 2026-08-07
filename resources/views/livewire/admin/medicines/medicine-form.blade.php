<form wire:submit="save" class="space-y-4 text-text">
    {{-- MOBILE (md:hidden): house style --}}
    <x-admin.mobile.header :title="$medicineId ? __('medicines.edit_medicine') : __('medicines.new_medicine_heading')" :eyebrow="__('nav.bottom.home')" :eyebrow-href="route('admin.dashboard')" />

    <div class="grid grid-cols-1 lg:grid-cols-[1fr_320px] gap-6">

        <div class="space-y-3">
            <h1 class="hidden md:block font-display text-2xl font-semibold text-text">
                {{ $medicineId ? __('medicines.edit_medicine') : __('medicines.new_medicine_heading') }}
            </h1>

            <div>
                <x-forms.label required>{{ __('medicines.name') }}</x-forms.label>
                <input wire:model="name"
                       class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                @error('name') <p class="text-status-danger text-xs mt-1">{{ $message }}</p> @enderror
            </div>

            <div>
                <x-forms.label required>{{ __('medicines.strength') }}</x-forms.label>
                <input wire:model="strength" placeholder="{{ __('medicines.strength_placeholder') }}"
                       class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                @error('strength') <p class="text-status-danger text-xs mt-1">{{ $message }}</p> @enderror
            </div>

            <div>
                <label class="block text-text-muted text-xs uppercase mb-1">{{ __('medicines.description') }}</label>
                <textarea wire:model="description" rows="3"
                          class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
            </div>

            <div>
                <x-forms.label required>{{ __('medicines.company') }}</x-forms.label>
                <x-admin.select wire:model="company_id"
                        class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    <option value="">{{ __('medicines.choose') }}</option>
                    @foreach($companies as $c)
                        <option value="{{ $c->id }}">{{ $c->name }}</option>
                    @endforeach
                </x-admin.select>
                @error('company_id') <p class="text-status-danger text-xs mt-1">{{ $message }}</p> @enderror
            </div>

            <div>
                <x-forms.label required>{{ __('medicines.generic') }}</x-forms.label>
                <x-admin.select wire:model="generic_id"
                        class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    <option value="">{{ __('medicines.choose') }}</option>
                    @foreach($generics as $g)
                        <option value="{{ $g->id }}">{{ $g->name }}</option>
                    @endforeach
                </x-admin.select>
                @error('generic_id') <p class="text-status-danger text-xs mt-1">{{ $message }}</p> @enderror
            </div>

            {{--
                The Form and Pack Size selects retired here. A brand's unit and
                pack quantity are now per-tier facts, held in `medicine_prices`
                (unit_id + qty) — a Box is 100 tablets of one brand and 60 of
                another, so they were never properties of the brand itself. The
                tier-price editor lands in Wave 2 on the Brands → Units & Tiers
                sub-tab.
            --}}
        </div>

        <div class="space-y-3">
            <label class="inline-flex items-center text-sm text-text">
                <input type="checkbox" wire:model="is_active" class="mr-2"> {{ __('medicines.active') }}
            </label>

            <button type="submit"
                    wire:loading.attr="disabled" wire:target="save"
                    class="mt-4 inline-flex w-full items-center justify-center gap-2 bg-brand-primary px-4 py-2 text-sm font-semibold text-white hover:bg-brand-primary-600 disabled:cursor-wait disabled:opacity-75">
                <x-loading.button-spinner target="save" />
                {{ __('medicines.save') }}
            </button>

            <a href="{{ route('admin.medicines.medicines.index') }}"
               class="mt-2 inline-flex w-full items-center justify-center gap-2 border border-border bg-white px-4 py-2 text-sm text-text hover:bg-surface-alt">
                {{ __('medicines.back_to_list') }}
            </a>
        </div>
    </div>
</form>
