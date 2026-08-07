<div>
    <form wire:submit="save" class="md:max-w-3xl space-y-4">
        <div>
            <label class="block text-sm text-text-muted">{{ __('saving_schemes.fields.category') }}</label>
            <x-admin.select wire:model="saving_scheme_category_id" class="w-full border border-border px-3 py-2 text-sm">
                <option value="">—</option>
                @foreach ($categories as $c)
                    <option value="{{ $c->id }}">{{ $c->name_en }} / {{ $c->name_ne }}</option>
                @endforeach
            </x-admin.select>
            @error('saving_scheme_category_id') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
        </div>

        <div class="grid grid-cols-2 gap-4">
            <div>
                <label class="block text-sm text-text-muted">{{ __('saving_schemes.fields.name_en') }}</label>
                <input type="text" wire:model="name_en" class="w-full border border-border px-3 py-2 text-sm">
                @error('name_en') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
            </div>
            <div>
                <label class="block text-sm text-text-muted">{{ __('saving_schemes.fields.name_ne') }}</label>
                <input type="text" wire:model="name_ne" class="w-full border border-border px-3 py-2 text-sm">
                @error('name_ne') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
            </div>
            @if ($koActive)
            <div>
                <label class="block text-sm text-text-muted">{{ __('saving_schemes.fields.name_ko') }}</label>
                <input type="text" wire:model="name_ko" class="w-full border border-border px-3 py-2 text-sm">
                @error('name_ko') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
            </div>
            @endif
        </div>

        <div>
            <label class="block text-sm text-text-muted">{{ __('saving_schemes.fields.interest_rate') }}</label>
            <input type="number" step="0.01" min="0" max="100" wire:model="interest_rate" class="w-40 border border-border px-3 py-2 text-sm">
            @error('interest_rate') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
        </div>

        <div class="grid grid-cols-2 gap-4">
            <div>
                <label class="block text-sm text-text-muted">{{ __('saving_schemes.fields.deposit_terms_en') }}</label>
                <textarea wire:model="deposit_terms_en" rows="2" class="w-full border border-border px-3 py-2 text-sm"></textarea>
                @error('deposit_terms_en') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
            </div>
            <div>
                <label class="block text-sm text-text-muted">{{ __('saving_schemes.fields.deposit_terms_ne') }}</label>
                <textarea wire:model="deposit_terms_ne" rows="2" class="w-full border border-border px-3 py-2 text-sm"></textarea>
                @error('deposit_terms_ne') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
            </div>
            @if ($koActive)
            <div class="col-span-2">
                <label class="block text-sm text-text-muted">{{ __('saving_schemes.fields.deposit_terms_ko') }}</label>
                <textarea wire:model="deposit_terms_ko" rows="2" class="w-full border border-border px-3 py-2 text-sm"></textarea>
                @error('deposit_terms_ko') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
            </div>
            @endif
        </div>

        <div class="grid grid-cols-2 gap-4">
            <div>
                <label class="block text-sm text-text-muted">{{ __('saving_schemes.fields.description_en') }}</label>
                <textarea wire:model="description_en" rows="4" class="w-full border border-border px-3 py-2 text-sm"></textarea>
                @error('description_en') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
            </div>
            <div>
                <label class="block text-sm text-text-muted">{{ __('saving_schemes.fields.description_ne') }}</label>
                <textarea wire:model="description_ne" rows="4" class="w-full border border-border px-3 py-2 text-sm"></textarea>
                @error('description_ne') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
            </div>
            @if ($koActive)
            <div class="col-span-2">
                <label class="block text-sm text-text-muted">{{ __('saving_schemes.fields.description_ko') }}</label>
                <textarea wire:model="description_ko" rows="4" class="w-full border border-border px-3 py-2 text-sm"></textarea>
                @error('description_ko') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
            </div>
            @endif
        </div>

        <div class="flex items-center gap-4">
            <div>
                <label class="block text-sm text-text-muted">{{ __('saving_schemes.fields.status') }}</label>
                <x-admin.select wire:model="status" class="border border-border px-3 py-2 text-sm">
                    <option value="draft">{{ __('saving_schemes.status.draft') }}</option>
                    <option value="active">{{ __('saving_schemes.status.active') }}</option>
                    <option value="closed">{{ __('saving_schemes.status.closed') }}</option>
                </x-admin.select>
            </div>
            <label class="mt-5 flex items-center gap-2 text-sm text-text">
                <input type="checkbox" wire:model="is_published"> {{ __('saving_schemes.fields.is_published') }}
            </label>
            <div>
                <label class="block text-sm text-text-muted">{{ __('saving_schemes.fields.sort_order') }}</label>
                <input type="number" min="0" wire:model="sort_order" class="w-24 border border-border px-3 py-2 text-sm">
            </div>
        </div>

        <div class="flex gap-2">
            <button type="submit" class="bg-brand-primary px-4 py-2 text-sm font-semibold text-white transition hover:bg-brand-primary/90">{{ __('Save') }}</button>
            <a href="{{ route('admin.saving-schemes.index') }}" class="px-4 py-2 text-sm text-text-muted">{{ __('Cancel') }}</a>
        </div>
    </form>
</div>
