<div class="space-y-4 border border-border p-6 bg-white">
    <h2 class="text-lg text-text">{{ __('professionals.category_fields') }}</h2>

    <table class="w-full text-sm text-text">
        <thead class="border-b border-border"><tr class="text-left">
            <th class="py-2">{{ __('professionals.col_key') }}</th><th>{{ __('professionals.col_label') }}</th><th>{{ __('professionals.col_type') }}</th><th>{{ __('professionals.col_required') }}</th><th>{{ __('professionals.col_public') }}</th><th></th>
        </tr></thead>
        <tbody>
            @forelse ($fields as $f)
                <tr class="border-b border-border">
                    <td class="py-2">{{ $f->key }}</td>
                    <td>{{ $f->label_en }}</td>
                    <td>{{ $f->type }}</td>
                    <td>{{ $f->required ? __('professionals.yes') : __('professionals.no') }}</td>
                    <td>{{ $f->public_visible ? __('professionals.yes') : __('professionals.no') }}</td>
                    <td><button wire:click="confirmDelete({{ $f->id }})" class="text-status-danger text-xs">{{ __('professionals.delete') }}</button></td>
                </tr>
            @empty
                <tr><td colspan="6" class="py-3 text-text-muted text-center">{{ __('professionals.no_custom_fields') }}</td></tr>
            @endforelse
        </tbody>
    </table>

    @if ($pendingDeleteId)
        <div class="border border-status-danger/30 bg-status-danger/10 p-4 text-sm">
            {!! __('professionals.delete_warning', ['count' => '<strong>' . $deleteAffectedCount . '</strong>']) !!}
            <div class="mt-2 flex gap-2">
                <button wire:click="deleteField" class="bg-status-danger text-white px-4 py-1.5">{{ __('professionals.yes_delete') }}</button>
                <button wire:click="$set('pendingDeleteId', null)" class="text-text-muted">{{ __('professionals.cancel') }}</button>
            </div>
        </div>
    @endif

    <div class="border-t border-border pt-4 space-y-2">
        <h3 class="text-sm font-medium text-text">{{ __('professionals.add_a_field') }}</h3>
        <div class="grid grid-cols-3 gap-3">
            <input wire:model="newKey" placeholder="{{ __('professionals.placeholder_key') }}" class="border border-border p-2">
            <input wire:model="newLabelEn" placeholder="{{ __('professionals.placeholder_label_en') }}" class="border border-border p-2">
            @if ($koActive)
                <div>
                    <input wire:model="newLabelKo" placeholder="{{ __('professionals.placeholder_label_ko') }}" class="border border-border p-2 w-full">
                    @error('newLabelKo') <span class="text-status-danger text-xs">{{ $message }}</span> @enderror
                </div>
            @endif
            <x-admin.select wire:model.live="newType" class="border border-border p-2">
                <option value="text">{{ __('professionals.type_text') }}</option>
                <option value="textarea">{{ __('professionals.type_textarea') }}</option>
                <option value="number">{{ __('professionals.type_number') }}</option>
                <option value="date">{{ __('professionals.type_date') }}</option>
                <option value="select">{{ __('professionals.type_select') }}</option>
                <option value="multiselect">{{ __('professionals.type_multiselect') }}</option>
                <option value="file">{{ __('professionals.type_file') }}</option>
                <option value="image">{{ __('professionals.type_image') }}</option>
            </x-admin.select>
        </div>
        @if ($newType === 'date')
            <div class="flex gap-4 items-center text-sm">
                <span class="text-text-muted">{{ __('professionals.allowed_calendars') }}</span>
                <label class="inline-flex items-center gap-1.5">
                    <input type="checkbox" wire:model="newAllowedCalendars" value="ad" class="border border-border"> {{ __('professionals.calendar_ad') }}
                </label>
                <label class="inline-flex items-center gap-1.5">
                    <input type="checkbox" wire:model="newAllowedCalendars" value="bs" class="border border-border"> {{ __('professionals.calendar_bs') }}
                </label>
                @error('newAllowedCalendars') <span class="text-status-danger text-xs">{{ $message }}</span> @enderror
                @error('newAllowedCalendars.*') <span class="text-status-danger text-xs">{{ $message }}</span> @enderror
            </div>
        @endif
        <div class="flex gap-4 items-center">
            <label class="inline-flex items-center gap-2 text-sm"><input type="checkbox" wire:model="newRequired"> {{ __('professionals.required') }}</label>
            <label class="inline-flex items-center gap-2 text-sm"><input type="checkbox" wire:model="newPublicVisible"> {{ __('professionals.public_visible') }}</label>
            <button wire:click="addField" class="bg-brand-primary text-white px-4 py-1.5">{{ __('professionals.add') }}</button>
        </div>
    </div>
</div>
