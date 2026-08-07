<div class="space-y-4">
    <div class="flex items-center justify-between">
        <h2 class="text-xl font-semibold">{{ __('emergency_contacts.admin.title') }}</h2>
        <button type="button" wire:click="startCreate" class="btn btn-primary">
            {{ __('emergency_contacts.admin.new') }}
        </button>
    </div>

    @if ($showForm)
        <form wire:submit.prevent="save" class="border rounded p-4 space-y-3 bg-white">
            <div>
                <label class="block text-sm font-medium">{{ __('emergency_contacts.admin.fields.title_en') }} <span class="text-status-danger">*</span></label>
                <input type="text" wire:model.defer="title_en" class="form-input w-full" />
                @error('title_en') <p class="text-status-danger text-sm">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="block text-sm font-medium">{{ __('emergency_contacts.admin.fields.title_ne') }} <span class="text-status-danger">*</span></label>
                <input type="text" wire:model.defer="title_ne" class="form-input w-full" />
                @error('title_ne') <p class="text-status-danger text-sm">{{ $message }}</p> @enderror
            </div>
            @if ($koActive)
            <div>
                <label class="block text-sm font-medium">{{ __('emergency_contacts.admin.fields.title_ko') }}</label>
                <input type="text" wire:model.defer="title_ko" class="form-input w-full" />
                @error('title_ko') <p class="text-status-danger text-sm">{{ $message }}</p> @enderror
            </div>
            @endif
            <div>
                <label class="block text-sm font-medium">{{ __('emergency_contacts.admin.fields.phone') }} <span class="text-status-danger">*</span></label>
                <input type="tel" wire:model.defer="phone" class="form-input w-full" />
                @error('phone') <p class="text-status-danger text-sm">{{ $message }}</p> @enderror
            </div>
            <label class="flex items-center gap-2">
                <input type="checkbox" wire:model.defer="is_active" />
                <span>{{ __('emergency_contacts.admin.fields.is_active') }}</span>
            </label>
            <div class="flex gap-2">
                <button type="submit" class="btn btn-primary">{{ __('emergency_contacts.admin.save') }}</button>
                <button type="button" wire:click="$set('showForm', false)" class="btn btn-ghost">
                    {{ __('emergency_contacts.admin.cancel') }}
                </button>
            </div>
        </form>
    @endif

    {{-- MOBILE (md:hidden): house style --}}
    <div class="md:hidden">
        @if (count($rows))
            <x-admin.mobile.list>
                @foreach ($rows as $row)
                    <x-admin.mobile.list-row
                        wire:key="m-ec-{{ $row->id }}"
                        :title="$row->title_en"
                        :subtitle="$row->phone"
                        :status="$row->is_active ? 'success' : 'muted'"
                        :status-label="$row->is_active ? __('emergency_contacts.admin.active') : __('emergency_contacts.admin.inactive')"
                        :chevron="false">
                        <button type="button" wire:click="startEdit({{ $row->id }})" class="shrink-0 text-xs font-semibold text-brand-primary">
                            {{ __('emergency_contacts.admin.edit') }}
                        </button>
                    </x-admin.mobile.list-row>
                @endforeach
            </x-admin.mobile.list>
        @else
            <x-admin.mobile.list>
                <div class="am-empty">
                    <i aria-hidden="true" class="ph ph-phone text-3xl"></i>
                    <p class="text-sm">{{ __('emergency_contacts.admin.empty') }}</p>
                </div>
            </x-admin.mobile.list>
        @endif
    </div>

    <table class="hidden md:table w-full border-collapse">
        <thead>
            <tr class="border-b text-left">
                <th class="py-2">{{ __('emergency_contacts.admin.fields.title_en') }}</th>
                <th>{{ __('emergency_contacts.admin.fields.phone') }}</th>
                <th>{{ __('emergency_contacts.admin.fields.is_active') }}</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                <tr class="border-b" wire:key="ec-{{ $row->id }}">
                    <td class="py-2">{{ $row->title_en }}</td>
                    <td>{{ $row->phone }}</td>
                    <td>
                        <button type="button" wire:click="toggleActive({{ $row->id }})">
                            {{ $row->is_active ? __('emergency_contacts.admin.active') : __('emergency_contacts.admin.inactive') }}
                        </button>
                    </td>
                    <td class="text-right">
                        <button type="button" wire:click="startEdit({{ $row->id }})" class="text-brand-primary">
                            {{ __('emergency_contacts.admin.edit') }}
                        </button>
                        <button type="button"
                                wire:click="delete({{ $row->id }})"
                                wire:confirm="{{ __('emergency_contacts.admin.confirm_delete') }}"
                                class="text-status-danger ml-2">
                            {{ __('emergency_contacts.admin.delete') }}
                        </button>
                    </td>
                </tr>
            @empty
                <tr><td colspan="4" class="py-4 text-center text-text-muted">{{ __('emergency_contacts.admin.empty') }}</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
