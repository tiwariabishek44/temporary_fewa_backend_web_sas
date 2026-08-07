<div class="space-y-4 md:max-w-3xl">
    {{-- MOBILE (md:hidden): house style --}}
    <x-admin.mobile.header :title="$mode === 'create' ? __('professionals.form_new_heading') : __('professionals.form_edit_heading')" :eyebrow="__('nav.bottom.home')" :eyebrow-href="route('admin.dashboard')" />

    <h2 class="hidden md:block text-xl font-semibold text-text">
        {{ $mode === 'create' ? __('professionals.form_new_heading') : __('professionals.form_edit_heading') }}
    </h2>

    <form wire:submit.prevent="save" class="space-y-4 border border-border p-6 bg-white">
        <label class="block">
            <span class="text-sm text-text-muted">{{ __('professionals.field_category') }} <span class="text-status-danger">*</span></span>
            <x-admin.select wire:model.live="professional_category_id" class="block w-full mt-1 border border-border p-2">
                <option value="">{{ __('professionals.select_placeholder') }}</option>
                @foreach ($categories as $cat)
                    <option value="{{ $cat->id }}">{{ $cat->name_en }}</option>
                @endforeach
            </x-admin.select>
            @error('professional_category_id') <p class="text-status-danger text-xs mt-1">{{ $message }}</p> @enderror
        </label>

        <label class="block">
            <span class="text-sm text-text-muted">{{ __('professionals.field_full_name') }} <span class="text-status-danger">*</span></span>
            <input wire:model="full_name" type="text" class="block w-full mt-1 border border-border p-2">
            @error('full_name') <p class="text-status-danger text-xs mt-1">{{ $message }}</p> @enderror
        </label>

        <div class="grid grid-cols-2 gap-4">
            <label class="block">
                <span class="text-sm text-text-muted">{{ __('professionals.field_email') }} <span class="text-status-danger">*</span></span>
                <input wire:model="email" type="email" class="block w-full mt-1 border border-border p-2">
                @error('email') <p class="text-status-danger text-xs mt-1">{{ $message }}</p> @enderror
            </label>
            <label class="block">
                <span class="text-sm text-text-muted">{{ __('professionals.field_phone') }}</span>
                <input wire:model="phone" type="tel" class="block w-full mt-1 border border-border p-2">
                @error('phone') <p class="text-status-danger text-xs mt-1">{{ $message }}</p> @enderror
            </label>
        </div>

        <label class="block">
            <span class="text-sm text-text-muted">{{ __('professionals.field_license_number') }} <span class="text-status-danger">*</span></span>
            {{-- data-skip-autosave: a PROFESSIONAL's licence number — third-party PII,
                 same reasoning as ddaLicenseNo on the member form. v2 denylists
                 `licensenumber`; production still runs v1, which does not. The
                 attribute is honoured by both. --}}
            <input wire:model="license_number" type="text" data-skip-autosave class="block w-full mt-1 border border-border p-2">
            @error('license_number') <p class="text-status-danger text-xs mt-1">{{ $message }}</p> @enderror
        </label>

        {{-- Directory images: 1:1 profile picture + 16:9 cover. Stored PUBLIC --}}
        <div class="border-t border-border pt-4 space-y-4">
            <h3 class="text-sm font-medium text-text">{{ __('professionals.images_heading') }}</h3>

            {{-- Profile picture (1:1) --}}
            <div class="grid gap-4 md:grid-cols-[160px_1fr] md:items-center">
                <div class="h-32 w-32 overflow-hidden rounded-full border border-border bg-surface">
                    @if ($currentPhotoUrl)
                        <img src="{{ $currentPhotoUrl }}" alt="{{ __('professionals.field_photo') }}" class="h-full w-full object-cover" wire:loading.class="opacity-50" wire:target="photoUpload">
                    @else
                        <div class="flex h-full w-full items-center justify-center text-center text-[10px] text-text-muted">{{ __('professionals.no_photo') }}</div>
                    @endif
                </div>
                <x-image-cropper
                    name="photoUpload"
                    :aspect-ratio="1"
                    :preview="null"
                    :label="__('professionals.field_photo')"
                    :help="__('professionals.photo_help')"
                    preview-class="h-32 w-32 object-cover"
                    :preview-rounded="true"
                />
            </div>

            {{-- Cover picture (16:9) --}}
            <div class="space-y-3">
                <label class="text-sm font-medium text-text">{{ __('professionals.field_cover') }}</label>
                <div class="aspect-[16/9] w-full overflow-hidden border border-border bg-surface">
                    @if ($currentCoverUrl)
                        <img src="{{ $currentCoverUrl }}" alt="{{ __('professionals.field_cover') }}" class="h-full w-full object-cover" wire:loading.class="opacity-50" wire:target="coverUpload">
                    @else
                        <div class="flex h-full w-full items-center justify-center text-xs text-text-muted">{{ __('professionals.no_cover') }}</div>
                    @endif
                </div>
                <x-image-cropper
                    name="coverUpload"
                    :aspect-ratio="16/9"
                    :preview="null"
                    :label="__('professionals.field_cover')"
                    :help="__('professionals.cover_help')"
                    preview-class="h-24 w-auto object-cover"
                />
            </div>
        </div>

        <div class="grid grid-cols-3 gap-4">
            <label class="block">
                <span class="text-sm text-text-muted">{{ __('professionals.field_address') }}</span>
                <input wire:model="address" type="text" class="block w-full mt-1 border border-border p-2">
                @error('address') <p class="text-status-danger text-xs mt-1">{{ $message }}</p> @enderror
            </label>
            <label class="block">
                <span class="text-sm text-text-muted">{{ __('professionals.field_city') }}</span>
                <input wire:model="city" type="text" class="block w-full mt-1 border border-border p-2">
                @error('city') <p class="text-status-danger text-xs mt-1">{{ $message }}</p> @enderror
            </label>
            <label class="block">
                <span class="text-sm text-text-muted">{{ __('professionals.field_district') }}</span>
                <input wire:model="district" type="text" class="block w-full mt-1 border border-border p-2">
                @error('district') <p class="text-status-danger text-xs mt-1">{{ $message }}</p> @enderror
            </label>
        </div>

        {{-- Real location cascade: province → district → local level (searchable, Livewire-native) --}}
        <div class="border-t border-border pt-4 space-y-3">
            <h3 class="text-sm font-medium text-text">{{ __('professionals.location_heading') }}</h3>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                {{-- Province --}}
                <div class="space-y-1">
                    <span class="text-sm text-text-muted">{{ __('professionals.field_province') }} <span class="text-status-danger">*</span></span>
                    <input wire:model.live.debounce.300ms="provinceSearch" type="text"
                        placeholder="{{ __('professionals.location_search_placeholder') }}"
                        class="block w-full border border-border p-2 text-sm">
                    <x-admin.select wire:model.live="provinceId" size="5" class="block w-full border border-border p-2 text-sm">
                        <option value="">{{ __('professionals.select_placeholder') }}</option>
                        @foreach ($provinces as $province)
                            <option value="{{ $province->id }}">{{ $province->name_en }} / {{ $province->name_ne }}</option>
                        @endforeach
                    </x-admin.select>
                    @error('provinceId') <p class="text-status-danger text-xs mt-1">{{ $message }}</p> @enderror
                </div>

                {{-- District --}}
                <div class="space-y-1">
                    <span class="text-sm text-text-muted">{{ __('professionals.field_district_real') }} <span class="text-status-danger">*</span></span>
                    <input wire:model.live.debounce.300ms="districtSearch" type="text"
                        placeholder="{{ __('professionals.location_search_placeholder') }}"
                        :disabled="! $provinceId"
                        class="block w-full border border-border p-2 text-sm disabled:cursor-not-allowed disabled:opacity-60">
                    <x-admin.select wire:model.live="districtId" size="5" :disabled="! $provinceId"
                        class="block w-full border border-border p-2 text-sm disabled:cursor-not-allowed disabled:opacity-60">
                        <option value="">{{ __('professionals.select_placeholder') }}</option>
                        @foreach ($districts as $district)
                            <option value="{{ $district->id }}">{{ $district->name_en }} / {{ $district->name_ne }}</option>
                        @endforeach
                    </x-admin.select>
                    @error('districtId') <p class="text-status-danger text-xs mt-1">{{ $message }}</p> @enderror
                </div>

                {{-- Local level --}}
                <div class="space-y-1">
                    <span class="text-sm text-text-muted">{{ __('professionals.field_local_level') }}</span>
                    <input wire:model.live.debounce.300ms="localLevelSearch" type="text"
                        placeholder="{{ __('professionals.location_search_placeholder') }}"
                        :disabled="! $districtId"
                        class="block w-full border border-border p-2 text-sm disabled:cursor-not-allowed disabled:opacity-60">
                    <x-admin.select wire:model.live="localLevelId" size="5" :disabled="! $districtId"
                        class="block w-full border border-border p-2 text-sm disabled:cursor-not-allowed disabled:opacity-60">
                        <option value="">{{ __('professionals.select_placeholder') }}</option>
                        @foreach ($localLevels as $localLevel)
                            <option value="{{ $localLevel->id }}">{{ $localLevel->name_en }} / {{ $localLevel->name_ne }}</option>
                        @endforeach
                    </x-admin.select>
                    @error('localLevelId') <p class="text-status-danger text-xs mt-1">{{ $message }}</p> @enderror
                </div>
            </div>
        </div>

        @if ($fields->isNotEmpty())
            <div class="border-t border-border pt-4 space-y-3">
                <h3 class="text-sm font-medium text-text">{{ __('professionals.category_specific_fields') }}</h3>
                @foreach ($fields as $field)
                    <label class="block">
                        <span class="text-sm text-text-muted">{{ $field->label_en }} @if($field->required)<span class="text-status-danger">*</span>@endif</span>
                        @switch($field->type)
                            @case('textarea')
                                <textarea wire:model="custom_fields.{{ $field->key }}" class="block w-full mt-1 border border-border p-2" rows="3"></textarea>
                                @break
                            @case('select')
                                <x-admin.select wire:model="custom_fields.{{ $field->key }}" class="block w-full mt-1 border border-border p-2">
                                    <option value="">{{ __('professionals.select_option_placeholder') }}</option>
                                    @foreach ($field->options ?? [] as $opt)
                                        <option value="{{ $opt['value'] }}">{{ $opt['label'] }}</option>
                                    @endforeach
                                </x-admin.select>
                                @break
                            @case('date')
                                @php $allowed = \App\Support\Forms\CalendarSystem::normalize($field->allowed_calendars, $calendarConfig->defaultCalendar); @endphp
                                <x-forms.composite-date
                                    :wire-model="'custom_fields.'.$field->key"
                                    :allowed="$allowed"
                                    :mode="$calendarConfig->bothRenderMode"
                                    :default="$calendarConfig->defaultCalendar"
                                    :required="$field->required"
                                    :locale="app()->getLocale()" />
                                @break
                            @case('number')
                                <input wire:model="custom_fields.{{ $field->key }}" type="number" class="block w-full mt-1 border border-border p-2">
                                @break
                            @default
                                <input wire:model="custom_fields.{{ $field->key }}" type="text" class="block w-full mt-1 border border-border p-2">
                        @endswitch
                        @error('custom_fields.' . $field->key) <p class="text-status-danger text-xs mt-1">{{ $message }}</p> @enderror
                    </label>
                @endforeach
            </div>
        @endif

        <div class="pt-2">
            <button type="submit" wire:loading.attr="disabled" wire:target="save" class="inline-flex items-center gap-2 bg-brand-primary text-white px-5 py-2 disabled:cursor-wait disabled:opacity-75"><x-loading.button-spinner target="save" />{{ __('professionals.save') }}</button>
            <a href="{{ route('admin.professionals.index') }}" class="ml-2 text-text-muted">{{ __('professionals.cancel') }}</a>
        </div>
    </form>
</div>
